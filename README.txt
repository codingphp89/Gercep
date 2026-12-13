GERCEP DELIVERY — Paket PHP + db.json

ISI FOLDER
- index.html : aplikasi GERCEP DELIVERY yang sudah ada, diarahkan ke ./api.php
- api.php    : API untuk membaca/menyimpan database pusat
- db.json    : database awal beserta akun bawaan aplikasi
- .htaccess  : mencegah akses langsung ke db.json dan folder backup
- backups/   : dibuat otomatis oleh api.php saat database diperbarui

CARA PASANG
1. Pastikan hosting mendukung PHP 7.4+ (disarankan PHP 8.1+) dan Apache/.htaccess.
2. Upload SEMUA isi folder ini ke satu folder yang sama di hosting, misalnya public_html/gercep/.
3. Pastikan PHP memiliki izin tulis pada folder tersebut agar dapat memperbarui db.json dan membuat backups/.
4. Buka https://domain-anda/gercep/ (gunakan HTTPS).
5. Uji endpoint: buka https://domain-anda/gercep/api.php?action=load.
   Endpoint harus menampilkan JSON dengan properti users.
6. Login ke aplikasi dari perangkat pertama, lalu ubah data. Buka aplikasi dari HP/komputer lain untuk melihat sinkronisasi.

CATATAN PENTING
- Aplikasi saat ini melakukan polling/sinkronisasi server melalui api.php dan menyimpan perubahan lewat action=save.
- Backup db.json dibuat otomatis sebelum setiap penulisan dan dibatasi hingga 30 backup terbaru.
- File db.json dilindungi .htaccess. Jika hosting menggunakan Nginx, aturan .htaccess tidak berlaku; minta penyedia hosting memblokir akses langsung ke db.json dan /backups/ pada konfigurasi Nginx.
- Login pada HTML lama masih berbasis sisi browser. API ini kompatibel dan dapat dipakai untuk sinkronisasi, tetapi belum memberikan autentikasi server-side yang kuat. Jangan gunakan sebagai sistem publik berisiko tinggi sebelum autentikasi admin/driver dipindahkan ke server dan password disimpan dengan hash.
- Jangan membuka folder backups atau db.json untuk umum. Gunakan HTTPS dan backup hosting berkala.
- Jangan membuka aplikasi dengan file://; harus melalui domain hosting yang menjalankan PHP.

Logo halaman login: gercep-logo.png harus tetap satu folder dengan index.html. Upload file logo bersama semua file aplikasi.
