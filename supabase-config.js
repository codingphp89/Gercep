
/**
 * =====================================================
 * GERCEP DELIVERY
 * SUPABASE CONFIGURATION
 * File: supabase-config.js
 * =====================================================
 *
 * Publishable key aman digunakan di frontend.
 * Jangan pernah memasukkan service_role / secret key.
 */

(function () {
  'use strict';

  // Mencegah konfigurasi ganda
  if (window.GERCEP_SUPABASE_CONFIG) {
    console.warn('Supabase config sudah tersedia.');
    return;
  }

  // ==========================================
  // KONFIGURASI SUPABASE
  // ==========================================

  const CONFIG = {
    url: 'https://xyqvcaosdozqfmbepprw.supabase.co',

    publishableKey:
      'sb_publishable_aCbOGQ-jhHlB1Ga4RPx5Rw_PxpwelXq',

    functionsUrl:
      'https://xyqvcaosdozqfmbepprw.supabase.co/functions/v1/manage-users',

    functionName: 'manage-users',

    auth: {
      persistSession: true,
      autoRefreshToken: true,
      detectSessionInUrl: true
    }
  };

  // ==========================================
  // SIMPAN KONFIGURASI GLOBAL
  // ==========================================

  window.GERCEP_SUPABASE_CONFIG = Object.freeze(CONFIG);

  // ==========================================
  // INISIALISASI SUPABASE CLIENT
  // ==========================================

  function initializeSupabase() {

    if (!window.supabase || !window.supabase.createClient) {
      console.error(
        'Supabase SDK belum dimuat. Periksa CDN Supabase.'
      );
      return null;
    }

    if (window.GERCEP_SUPABASE) {
      return window.GERCEP_SUPABASE;
    }

    try {
      const client = window.supabase.createClient(
        CONFIG.url,
        CONFIG.publishableKey,
        {
          auth: CONFIG.auth
        }
      );

      window.GERCEP_SUPABASE = client;

      console.info(
        'GERCEP DELIVERY: Supabase berhasil diinisialisasi.'
      );

      return client;

    } catch (error) {
      console.error(
        'Gagal menginisialisasi Supabase:',
        error
      );

      return null;
    }
  }

  // ==========================================
  // FUNGSI CEK KONEKSI DATABASE
  // ==========================================

  async function checkConnection(tableName) {
    const client = initializeSupabase();

    if (!client) {
      return {
        success: false,
        message: 'Supabase client tidak tersedia.'
      };
    }

    if (!tableName) {
      return {
        success: false,
        message: 'Nama tabel belum diberikan.'
      };
    }

    try {
      const { error } = await client
        .from(tableName)
        .select('*')
        .limit(1);

      if (error) throw error;

      return {
        success: true,
        message: 'Database berhasil terhubung.'
      };

    } catch (error) {
      console.error('Database connection error:', error);

      return {
        success: false,
        message: error.message
      };
    }
  }

  // ==========================================
  // FUNGSI CEK STATUS LOGIN
  // ==========================================

  async function getCurrentUser() {
    const client = initializeSupabase();

    if (!client) return null;

    const { data, error } = await client.auth.getUser();

    if (error) {
      console.warn('Belum ada user login:', error.message);
      return null;
    }

    return data.user;
  }

  // ==========================================
  // FUNGSI LOGOUT
  // ==========================================

  async function logout() {
    const client = initializeSupabase();

    if (!client) return false;

    const { error } = await client.auth.signOut();

    if (error) {
      console.error('Logout gagal:', error);
      return false;
    }

    return true;
  }

  // ==========================================
  // EKSPOR FUNGSI GLOBAL
  // ==========================================

  window.GERCEP_SUPABASE_INIT = initializeSupabase;
  window.GERCEP_CHECK_CONNECTION = checkConnection;
  window.GERCEP_GET_CURRENT_USER = getCurrentUser;
  window.GERCEP_LOGOUT = logout;

  // ==========================================
  // AUTO INITIALIZATION
  // ==========================================

  if (document.readyState === 'loading') {
    document.addEventListener(
      'DOMContentLoaded',
      initializeSupabase,
      { once: true }
    );
  } else {
    initializeSupabase();
  }

})();
