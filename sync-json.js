/*
 * GERCEP DELIVERY - JSON multi-device sync adapter
 * ------------------------------------------------
 * Browser-side adapter for a shared JSON API (no Supabase / no PHP client code).
 *
 * REQUIRED SERVER CONTRACT:
 *   GET  <API_URL>  -> returns the complete db.json object as application/json
 *   PUT  <API_URL>  -> accepts the complete db.json object as application/json
 *
 * IMPORTANT:
 * A static HTML host cannot be written by browser JavaScript directly. This file
 * does NOT magically create a writable db.json endpoint. Your hosting/API provider
 * must expose the GET + PUT endpoint above and permit CORS from your app domain.
 * If it only exposes a read-only JSON URL, cross-device order sending will not work.
 *
 * Configure BEFORE loading this script:
 *   window.GERCEP_JSON_SYNC = {
 *     apiUrl: "https://YOUR-HOST-API-ENDPOINT/db.json",
 *     pollMs: 3000,
 *     localStorageKey: "Gercep_json_db_v1"
 *   };
 * Then include: <script src="sync-json.js"></script>
 *
 * Existing app integration:
 *   await GercepJsonSync.pull();             // after local DB initialization/login
 *   await GercepJsonSync.push(localDbObject); // after an app data change
 *   GercepJsonSync.start({ onRemoteUpdate: async (db) => { ... } });
 *
 * The adapter dispatches "gercep:remote-db" when fresh remote data arrives.
 */
(function (global) {
  'use strict';

  const cfg = Object.assign({
    apiUrl: '',
    pollMs: 3000,
    localStorageKey: 'Gercep_json_db_v1',
    credentials: 'omit',
    headers: {}
  }, global.GERCEP_JSON_SYNC || {});

  let timer = null;
  let busy = false;
  let lastRemoteStamp = 0;
  let lastLocalStamp = 0;
  let lastRemoteJson = '';
  let onRemoteUpdate = null;

  function endpoint() {
    if (!cfg.apiUrl || typeof cfg.apiUrl !== 'string') {
      throw new Error('GERCEP_JSON_SYNC.apiUrl belum diatur.');
    }
    return cfg.apiUrl;
  }

  function parseDb(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
      throw new Error('Format db.json tidak valid.');
    }
    return value;
  }

  function stampOf(db) {
    return Number(db && (db.updatedAt || db.timestamp || db.ts)) || 0;
  }

  function readLocal() {
    try {
      const raw = global.localStorage.getItem(cfg.localStorageKey);
      return raw ? parseDb(JSON.parse(raw)) : null;
    } catch (_) {
      return null;
    }
  }

  function writeLocal(db) {
    const payload = Object.assign({}, parseDb(db), { updatedAt: Date.now() });
    global.localStorage.setItem(cfg.localStorageKey, JSON.stringify(payload));
    lastLocalStamp = stampOf(payload);
    return payload;
  }

  async function request(method, body) {
    const options = {
      method,
      mode: 'cors',
      cache: 'no-store',
      credentials: cfg.credentials,
      headers: Object.assign({ 'Accept': 'application/json' }, cfg.headers)
    };
    if (body !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }
    const response = await global.fetch(endpoint(), options);
    if (!response.ok) {
      const detail = await response.text().catch(() => '');
      throw new Error('API ' + method + ' gagal (' + response.status + ')' + (detail ? ': ' + detail.slice(0, 180) : ''));
    }
    if (method === 'GET') return parseDb(await response.json());
    return true;
  }

  async function pull(options) {
    const opts = options || {};
    const remote = await request('GET');
    const remoteStamp = stampOf(remote);
    const remoteRaw = JSON.stringify(remote);
    if (opts.force || remoteRaw !== lastRemoteJson) {
      lastRemoteJson = remoteRaw;
      lastRemoteStamp = remoteStamp;
      writeLocal(remote);
      const event = new CustomEvent('gercep:remote-db', { detail: remote });
      global.dispatchEvent(event);
      if (typeof onRemoteUpdate === 'function') await onRemoteUpdate(remote);
      return remote;
    }
    return remote;
  }

  async function push(db) {
    const payload = writeLocal(parseDb(db));
    await request('PUT', payload);
    lastRemoteStamp = stampOf(payload);
    lastRemoteJson = JSON.stringify(payload);
    return payload;
  }

  async function syncOnce() {
    if (busy || global.document.hidden) return;
    busy = true;
    try {
      const remote = await request('GET');
      const remoteRaw = JSON.stringify(remote);
      const remoteStamp = stampOf(remote);
      const local = readLocal();
      const localStamp = stampOf(local);

      // Pull when remote differs from the last seen remote snapshot.
      if (remoteRaw !== lastRemoteJson && remoteStamp >= localStamp) {
        lastRemoteJson = remoteRaw;
        lastRemoteStamp = remoteStamp;
        writeLocal(remote);
        const event = new CustomEvent('gercep:remote-db', { detail: remote });
        global.dispatchEvent(event);
        if (typeof onRemoteUpdate === 'function') await onRemoteUpdate(remote);
      }
    } catch (error) {
      console.warn('[GERCEP JSON SYNC]', error.message || error);
      global.dispatchEvent(new CustomEvent('gercep:sync-error', { detail: error }));
    } finally {
      busy = false;
    }
  }

  function start(options) {
    const opts = options || {};
    if (typeof opts.onRemoteUpdate === 'function') onRemoteUpdate = opts.onRemoteUpdate;
    stop();
    const interval = Math.max(1500, Number(opts.pollMs || cfg.pollMs) || 3000);
    syncOnce();
    timer = global.setInterval(syncOnce, interval);
    global.addEventListener('online', syncOnce);
    global.addEventListener('focus', syncOnce);
  }

  function stop() {
    if (timer) global.clearInterval(timer);
    timer = null;
    global.removeEventListener('online', syncOnce);
    global.removeEventListener('focus', syncOnce);
  }

  global.GercepJsonSync = Object.freeze({
    pull,
    push,
    start,
    stop,
    syncOnce,
    readLocal,
    writeLocal,
    getConfig: () => Object.assign({}, cfg)
  });
})(window);
