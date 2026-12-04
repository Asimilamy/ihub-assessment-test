# Catatan Teknis: Mini Order Management System

## 1. Ringkasan Arsitektur

Struktur default Laravel ditambah folder `Actions`, sesuai jawaban A2.

| Komponen | Tanggung jawab |
|---|---|
| Form Request | Validasi input |
| Controller | Menerima request, memanggil Action atau Eloquent, mengembalikan Resource |
| Action (`CreateOrder`, `ChangeOrderStatus`, `DeleteCustomer`) | Operasi dengan aturan bisnis, transaksi, dan lock |
| Enum `OrderStatus` | Satu-satunya definisi aturan transisi status |
| Exception domain | Pelanggaran aturan bisnis, dirender sebagai HTTP 409 |
| API Resource | Bentuk respons JSON |

CRUD pelanggan tanpa aturan bisnis (buat, ubah, lihat) memakai Eloquent langsung di controller, karena Action untuk itu hanya menjadi pembungkus.

Events, Listeners, Jobs, dan Policies yang disebut di A2 belum dipakai, karena lingkup Bagian C belum mencakup Payment, Invoice, proses asinkron, maupun autentikasi. Repository, CQRS, DTO berlapis, dan Service Locator tidak digunakan.

## 2. State Machine Status Pesanan

| Dari | Boleh ke |
|---|---|
| pending | processing, cancelled |
| processing | completed, cancelled |
| completed | (final) |
| cancelled | (final) |

- Aturan ada di `OrderStatus::allowedTransitions()`.
- Status hanya diubah lewat `ChangeOrderStatus`. Action ini membuka transaksi, mengunci baris pesanan (`lockForUpdate`), lalu memvalidasi transisi terhadap data terbaru. Dua request bersamaan tidak bisa sama-sama lolos dari status lama.
- Pesanan baru selalu `pending`. `status` dari client saat membuat pesanan diabaikan.
- Semua 16 kombinasi transisi diuji.

## 3. Integritas Data

**Penghapusan pelanggan**
- Aturan ditegakkan pada event `deleting` di model `Customer`, sehingga berlaku untuk soft delete maupun force delete lewat model.
- `DeleteCustomer` mengambil exclusive lock pada baris pelanggan, sedangkan `CreateOrder` mengambil shared lock pada baris yang sama. Pesanan baru tidak bisa masuk di antara pengecekan dan penghapusan, dan pembuatan pesanan untuk pelanggan yang sama tetap bisa berjalan paralel.
- Perubahan status tidak perlu mengunci pelanggan, karena tidak ada transisi dari status final kembali ke status aktif.
- Email unik dijaga validasi dan unique index. Jika dua request bersamaan sama-sama lolos validasi, pelanggaran index diubah menjadi respons 422.
- Foreign key `orders.customer_id` memakai `restrictOnDelete` sebagai pengaman di level database.
- Lock pada pembuatan pesanan, penghapusan pelanggan, dan perubahan status diuji otomatis di `ConcurrencyTest` dengan dua koneksi MySQL: operasi pesaing harus tertahan sampai terkena lock wait timeout.

**Pembuatan pesanan**
- Pesanan dan item disimpan dalam satu transaksi. Jika satu item gagal, tidak ada yang tersimpan.
- Total dihitung server dalam satuan sen (integer) untuk menghindari galat floating point, lalu disimpan sebagai `DECIMAL`.

## 4. Kompromi (Trade-off)

| Keputusan | Keuntungan | Konsekuensi |
|---|---|---|
| Pessimistic locking | Sederhana dan konsisten | Request pada baris yang sama harus antre |
| Aturan hapus di model event | Berlaku dari mana pun `delete()` dipanggil | Mass delete lewat query builder tidak memicu event |
| `total_amount` disimpan | Daftar dan laporan cepat | Harus dihitung ulang jika kelak item bisa diubah |
| Soft delete pelanggan | Riwayat pesanan tetap utuh | Email lama tetap terpakai |

## 5. Keterbatasan Saat Ini

- Belum ada autentikasi, otorisasi, dan rate limiting.
- Belum ada idempotency key, sehingga klik ganda dapat membuat dua pesanan.
- Belum ada riwayat perubahan status (audit trail).
- Belum ada katalog produk, stok, atau endpoint untuk memulihkan pelanggan.
- Uji konkurensi hanya membuktikan row lock saling menahan, belum berupa load test dengan banyak request paralel. Uji ini di-skip di SQLite.

## 6. Langkah Menuju Skala Produksi Tinggi

1. Autentikasi (Sanctum), Policies, dan rate limiting.
2. Idempotency key pada `POST /api/orders`, disimpan dengan unique index.
3. Tabel riwayat status berisi pelaku dan waktu perubahan.
4. Structured logging, error tracking, dan pemantauan slow query serta deadlock.
5. Cursor pagination untuk daftar besar, dan index disesuaikan dengan hasil `EXPLAIN`.
6. Queue (Redis) untuk pekerjaan asinkron, dipicu event setelah commit.
7. Summary table atau read replica untuk dashboard dan laporan.
8. CI yang menjalankan test di MySQL dan Pint pada setiap pull request.
