/*
 * GERCEP DELIVERY - Browser JSON API helper
 * Place api.js beside index.html.
 *
 * Configure API_URL to the URL of api.php.
 * This helper cannot write a hosted db.json by itself; it needs a server API.
 */
(() => {
  'use strict';

  const CONFIG = {
    API_URL: './api.php',
    // Must match API_TOKEN in api.php. Browser tokens are visible to users;
    // use only for testing, and enforce real user authorization server-side.
    API_TOKEN: 'CHANGE_THIS_WITH_A_LONG_RANDOM_SECRET',
    POLL_INTERVAL: 3000
  };

  async function request(path = '', options = {}) {
    const response = await fetch(CONFIG.API_URL + path, {
      cache: 'no-store',
      ...options,
      headers: {
        ...(options.headers || {}),
        ...(options.method === 'POST' ? { 'Content-Type': 'application/json', 'X-GERCEP-TOKEN': CONFIG.API_TOKEN } : {})
      }
    });

    const result = await response.json().catch(() => ({}));
    if (!response.ok || result.ok === false) {
      throw new Error(result.error || `API error ${response.status}`);
    }
    return result;
  }

  const GercepJSON = {
    async get() {
      const result = await request();
      return result.data;
    },

    async save(data) {
      if (!data || typeof data !== 'object' || Array.isArray(data)) {
        throw new TypeError('Data db.json harus berupa objek JSON.');
      }
      return request('', { method: 'POST', body: JSON.stringify(data) });
    },

    watch(callback, interval = CONFIG.POLL_INTERVAL) {
      if (typeof callback !== 'function') throw new TypeError('callback harus berupa fungsi.');
      let stopped = false;
      let lastSignature = '';
      let busy = false;

      const poll = async () => {
        if (stopped || busy) return;
        busy = true;
        try {
          const data = await GercepJSON.get();
          const signature = JSON.stringify(data);
          if (signature !== lastSignature) {
            lastSignature = signature;
            callback(data);
          }
        } catch (error) {
          console.error('[GERCEP JSON]', error);
        } finally {
          busy = false;
        }
      };

      poll();
      const timer = setInterval(poll, Math.max(1500, interval));
      return () => {
        stopped = true;
        clearInterval(timer);
      };
    }
  };

  window.GercepJSON = GercepJSON;
})();
