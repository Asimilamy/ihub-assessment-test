# Mini Order Management System

REST API untuk mengelola pelanggan dan pesanan (Bagian C).

## Environment

| Komponen | Versi |
|---|---|
| Laravel | 13.45.0 |
| PHP | 8.3.16 |
| Database | MySQL 8.0.46 |

## Instalasi

1. Install dependency dan siapkan environment:
   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```
2. Buat dua database (aplikasi dan testing):
   ```sql
   CREATE DATABASE order_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE order_management_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. Sesuaikan `DB_USERNAME` dan `DB_PASSWORD` di `.env`.
4. Migrasi, seed, dan jalankan:
   ```bash
   php artisan migrate --seed
   php artisan serve
   ```

## Testing

```bash
php artisan test
```

Test berjalan di MySQL (`order_management_testing`) agar sama dengan database aplikasi. Isi database testing akan dihapus setiap kali test dijalankan, karena itu dipisahkan dari database aplikasi.

`tests/Feature/ConcurrencyTest.php` membuktikan row lock dengan dua koneksi database: saat satu operasi berhenti di tengah transaksi, operasi pesaing di koneksi kedua harus tertahan.

Untuk pengecekan cepat tanpa database testing, suite juga bisa dijalankan di SQLite (Bash). Tiga test konkurensi akan di-skip, karena SQLite tidak mendukung row lock:

```bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test
```

## Koleksi Postman

[postman/order-management.postman_collection.json](postman/order-management.postman_collection.json) bisa di-import ke Postman. Jalankan seluruh koleksi dari atas ke bawah saat `php artisan serve` aktif. Sesuaikan variabel `baseUrl` jika perlu. Lewat Postman CLI:

```bash
postman collection run postman/order-management.postman_collection.json
```

## Endpoint

| Method | URL | Keterangan |
|---|---|---|
| GET | `/api/customers` | Daftar pelanggan (paginated) |
| POST | `/api/customers` | Buat pelanggan |
| GET | `/api/customers/{id}` | Detail pelanggan |
| PUT/PATCH | `/api/customers/{id}` | Ubah pelanggan |
| DELETE | `/api/customers/{id}` | Soft delete pelanggan |
| GET | `/api/orders?status=&customer_id=` | Daftar pesanan (paginated) |
| POST | `/api/orders` | Buat pesanan |
| GET | `/api/orders/{id}` | Detail pesanan |
| PATCH | `/api/orders/{id}/status` | Ubah status pesanan |

### Contoh

```bash
curl -X POST http://127.0.0.1:8000/api/customers \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"name":"Budi","email":"budi@example.com","phone":"081234567890"}'

curl -X POST http://127.0.0.1:8000/api/orders \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"customer_id":1,"items":[{"product_name":"Keyboard","quantity":2,"price":350000}]}'

curl -X PATCH http://127.0.0.1:8000/api/orders/1/status \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"status":"processing"}'
```

### Kode respons

| Status | Kondisi |
|---|---|
| 201 / 200 / 204 | Berhasil dibuat / berhasil / berhasil dihapus |
| 404 | Data tidak ditemukan |
| 409 | Transisi status tidak diizinkan, atau pelanggan masih punya pesanan aktif |
| 422 | Validasi gagal |

## Asumsi

- Tidak ada autentikasi, karena di luar lingkup soal.
- Tidak ada katalog produk, sehingga harga satuan dikirim client dan divalidasi (> 0). Total selalu dihitung server, dan `total_amount` dari client diabaikan.
- Harga maksimal 2 angka desimal, maksimal 100 item per pesanan.
- Pelanggan dihapus secara soft delete. Email pelanggan yang sudah dihapus tetap tidak bisa dipakai ulang.
- Item pesanan tidak bisa diubah setelah pesanan dibuat.

## Dokumen

- [Jawaban Bagian A, B, D, E](docs/jawaban-assessment.md)
- [Catatan teknis](docs/catatan-teknis.md)
