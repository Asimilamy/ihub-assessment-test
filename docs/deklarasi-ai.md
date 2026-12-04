# BAGIAN 4  |  Deklarasi Penggunaan AI

| Aktivitas | Menggunakan AI? (Ya/Tidak) | Alat & Cara Penggunaan Spesifik |
|---|---|---|
| Memahami persyaratan / perencanaan | Ya | Claude Code: merangkum dokumen soal, daftar deliverable, dan mengecek kelengkapan sebelum pengumpulan. |
| Menulis kode aplikasi (Bagian C) | Ya | Claude Code: membuat draf migration, model, Form Request, Action, controller, Resource, dan seeder. |
| Menulis kueri SQL / desain skema | Ya | Claude Code: membuat draf kueri B1 dan B2, index, serta skema tabel aplikasi. |
| Debugging & code review (Bagian D) | Ya | Claude Code: membantu mengidentifikasi masalah pada kode D1 dan menyusun kode perbaikan D2. |
| Menulis automated tests | Ya | Claude Code: membuat draf feature test dan uji konkurensi, serta menjalankan test suite. |
| Menyusun catatan teknis / esai | Ya | Claude Code: membuat draf dan merapikan jawaban Bagian A, B, D, E, catatan teknis, README, dan deklarasi ini. |

## Verifikasi Hasil AI

**File/komponen yang dibuat atau diubah secara signifikan oleh AI:**

- Aturan bisnis: `app/Actions/Order/CreateOrder.php`, `app/Actions/Order/ChangeOrderStatus.php`, `app/Actions/Customer/DeleteCustomer.php`, `app/Enums/OrderStatus.php`, `app/Models/Customer.php`
- Lapisan HTTP: `app/Http/Controllers/Api/`, `app/Http/Requests/`, `app/Http/Resources/`, `app/Exceptions/`, `routes/api.php`
- Database: `database/migrations/`, `database/factories/`, `database/seeders/DatabaseSeeder.php`
- Pengujian: `tests/Feature/`
- Dokumen: `README.md`, `docs/`
- Koleksi Postman: `postman/order-management.postman_collection.json`

**Cara verifikasi**

- `php artisan test` dijalankan melalui Claude Code di MySQL: 41 test lulus (130 assertion), mencakup:
  - total dihitung ulang di server dan nilai dari client diabaikan (`OrderCreationTest`);
  - seluruh 16 kombinasi transisi status (`OrderStatusTransitionTest`);
  - pelanggan dengan pesanan aktif tidak bisa dihapus, termasuk force delete (`CustomerDeletionTest`);
  - row lock dengan dua koneksi database (`ConcurrencyTest`).
- Gaya kode diperiksa dengan Laravel Pint melalui Claude Code: lulus.
- Instalasi dari clone baru (`composer install`, `migrate --seed` pada database kosong) dijalankan melalui Claude Code: berhasil.
- Koleksi Postman dijalankan dengan Postman CLI melalui Claude Code terhadap instalasi tersebut: 24 request dan 39 assertion lulus.
- Kueri B2 diperiksa dengan `EXPLAIN` dan `EXPLAIN ANALYZE` melalui Claude Code pada sekitar 1 juta baris data sintetis (hasil dicantumkan di jawaban B2).

# BAGIAN 5  |  Konfirmasi Kandidat

Saya menyatakan bahwa seluruh hasil kerja yang dikumpulkan adalah tanggung jawab saya sendiri, penggunaan AI telah diungkapkan secara jujur, dan saya siap menjelaskan serta memodifikasi kode saya secara langsung dalam sesi Wawancara Teknis (45–60 menit).

**Nama Kandidat:** ______________________

**Tanda Tangan:** ______________________

**Tanggal:** ______________________
