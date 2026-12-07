# BAGIAN A  |  Fundamental Laravel & PHP

## A1. Optimasi Kueri dan Eloquent
Tinjau potongan kode berikut:

```php
$orders = Order::all();
foreach ($orders as $order) {
    echo $order->customer->name;
    echo $order->items->count();
}
```
- Masalah performa atau ketepatan (correctness) apa saja yang dapat ditimbulkan oleh kode di atas (termasuk jika data customer terhapus atau jumlah order mencapai puluhan ribu)?
    - `Order::all()` akan memuat semua data `order` sekaligus, dan ini bisa memicu masalah memori pada sistem.
    - Pada baris ke 3, jika `customer` dihapus (termasuk soft delete, karena relasinya return `null`), akan muncul error `Attempt to read property "name" on null`.
    - Pada baris ke 3 dan 4, setiap iterasi memicu lazy loading untuk `customer` dan `items`, sehingga terjadi masalah N+1, dengan 20.000 order, total query menjadi 1 + 20.000 + 20.000 = 40.001. Selain itu `$order->items->count()` me-load semua baris item ke memori hanya untuk `count()`.

- Bagaimana Anda akan memperbaikinya agar efisien secara memori maupun jumlah kueri? Berikan contoh kode perbaikannya.
    ```php
    Order::query()
        ->with('customer')
        ->withCount('items')
        ->lazyById(1000)
        ->each(function (Order $order) {
            echo $order->customer?->name ?? '-';
            echo $order->items_count;
        });
    ```
    - `with('customer')` memuat customer dalam satu query, sehingga N+1 hilang.
    - `withCount('items')` menghitung lewat subquery `COUNT(*)`, tanpa memuat row item ke memori.
    - `lazyById()` memuat data per batch agar memori stabil. Berbeda dengan `lazy()` yang memakai `OFFSET`, `lazyById()` memakai `WHERE id > ?`, sehingga tetap cepat di tabel besar dan lebih aman jika data berubah saat diproses. `cursor()` tidak dipakai karena tidak mendukung eager loading.
    - Untuk 20.000 order dengan batch 1.000, jumlah query turun dari 40.001 menjadi sekitar 41.
    - `?->` dan `?? '-'` mencegah error saat customer sudah dihapus.

- Jelaskan perbedaan praktis antara with(), load(), dan loadMissing().
    - `with()` dipakai di query builder, sebelum data diambil, relasi akan di-load bersamaan dengan pengambilan data utama.
    - `load()` dipanggil setelah model atau collection diambil, relasi selalu di-query ulang, meski sudah pernah dipanggil.
    - `loadMissing()` sama seperti `load()`, tapi hanya memuat relasi yang belum dimuat, berguna di `service` atau `resource` yang menerima model dari tempat lain, untuk menghindari query ganda.

- Bagaimana cara Anda mendeteksi dan memverifikasi masalah kueri N+1 secara otomatis di lingkungan development?
    - `Model::preventLazyLoading(! app()->isProduction())` di `AppServiceProvider::boot()`. Jadi lazy loading pada model yang diambil sebagai collection (lebih dari satu model) di dev langsung throw exception, sehingga N+1 ketahuan saat itu juga. Atau bisa juga dengan `Model::shouldBeStrict()`, yang mengaktifkan beberapa pengecekan sekaligus.
    - Cara ini tidak mendeteksi query lewat method relasi di dalam loop, misalnya `$order->items()->count()`.
    - Karena itu pada automated test, hitung jumlah query dengan `DB::enableQueryLog()` lalu assert jumlahnya, supaya N+1 ketahuan di CI.

## A2. Struktur Aplikasi & Keputusan Anti Over-Engineering
Anda sedang membangun aplikasi dengan modul Manajemen Pesanan (Order), Manajemen Pelanggan (Customer), Manajemen Pembayaran (Payment), dan Manajemen Faktur (Invoice) yang dikerjakan oleh tim kecil (2–3 developer) dengan target rilis cepat namun harus aman dan mudah dikembangkan.
- Jelaskan struktur folder dan pola desain (Controllers, Form Requests, Actions/Services, Events/Listeners, Jobs/Queues) yang Anda pilih khusus untuk skala proyek ini.
    - Tetap menggunakan struktur default Laravel, ditambah folder `Actions` yang dikelompokkan per modul:
        ```
        app/
        ├── Actions/
        │   ├── Customer/
        │   ├── Order/
        │   ├── Payment/
        │   └── Invoice/
        ├── Enums/
        ├── Events/
        ├── Exceptions/
        ├── Http/
        │   ├── Controllers/
        │   └── Requests/
        ├── Jobs/
        ├── Listeners/
        ├── Models/
        └── Policies/
        ```
        Alasannya, tim 2–3 developer sudah familiar dengan struktur default, dan developer baru bisa langsung produktif tanpa mempelajari struktur custom.
    - Controller ramping: hanya menerima request, memanggil Action, dan mengembalikan response. CRUD sederhana tanpa aturan bisnis boleh langsung memakai Eloquent, agar tidak ada Action yang hanya menjadi pembungkus.
    - Form Request: validasi dan otorisasi (`authorize()`) di satu tempat, sehingga controller tetap bersih.
    - Action (1 class 1 tugas): misal `CreateOrder`, berisi logika bisnis dalam `DB::transaction()`. Bisa dipakai ulang dalam controller, command, atau job, dan mudah dites.
    - Enum + State Machine: status pesanan didefinisikan sebagai enum `OrderStatus` dengan method `canTransitionTo()`. Perubahan status hanya lewat satu Action (`ChangeOrderStatus`) yang mengunci baris order sebelum memvalidasi transisi.
    - Integritas penghapusan: Action `DeleteCustomer` mengunci baris customer, menolak penghapusan jika masih ada order `pending` atau `processing`, baru kemudian menghapus. `CreateOrder` mengunci baris customer yang sama, sehingga order baru tidak bisa masuk di sela pengecekan dan penghapusan.
    - Event/Listener: untuk komunikasi antar modul, contoh: event `OrderPaid` memicu listener pembuat invoice, sehingga modul Payment tidak perlu tahu detail `Invoice`. Event dikirim setelah transaksi commit (`ShouldDispatchAfterCommit`).
    - Job/Queue: untuk proses yang memakan waktu atau bergantung pihak luar, contoh: generate PDF invoice, kirim email, dan proses webhook payment. Menggunakan `retry`, dan pastikan webhook idempotent agar tidak tercatat pembayaran ganda.

- Wajib Dijawab: Sebutkan secara eksplisit minimal 2 pola desain (misalnya Repository Pattern, CQRS, DTO berlapis, atau Service Locator) yang SENGAJA TIDAK Anda gunakan pada proyek skala ini, beserta alasan teknisnya.
    - Repository Pattern: Eloquent sudah merupakan abstraksi data. Repository di atasnya hanya membungkus `find()` dan `where()` tanpa nilai tambah.
    - CQRS: memisahkan model baca dan tulis menambah kompleksitas (dua model, sinkronisasi data) yang hanya sepadan kalau beban baca dan tulis sangat timpang. Untuk aplikasi ini, satu database dengan query yang dioptimasi sudah cukup.
    - DTO Berlapis: mapping dari Request ke DTO ke Domain lalu ke Model menambah boilerplate tanpa manfaat nyata. `$request->validated()` sudah memberi data yang tervalidasi. DTO tunggal cukup dipakai di tempat yang memang butuh tipe ketat, misalnya payload webhook payment.
    - Service Locator: menyembunyikan dependensi kelas sehingga sulit dibaca, dan mudah terlewat saat menyiapkan mock di testing. Constructor injection lewat service container Laravel lebih eksplisit.
    - Pola-pola di atas bisa ditambahkan nanti kalau kebutuhan nyata muncul

## A3. Konsep Inti PHP
Jelaskan perbedaan mendasar serta berikan satu contoh skenario bug nyata di aplikasi Laravel/PHP untuk masing-masing pasangan berikut:
- == versus === (contoh risiko saat membandingkan status/ID atau hasil strpos/array_search)
    - Konsep: `==` membandingkan nilai dengan konversi tipe otomatis. `===` membandingkan nilai dan tipe tanpa konversi.
    - Bug: `strpos('admin-panel', 'admin')` mengembalikan `0` (posisi pertama), dan `0 == false` bernilai `true`. Akibatnya kode berikut salah mengira "admin" tidak ditemukan, sehingga halaman admin dianggap halaman publik:
        ```php
        if (strpos($path, 'admin') == false) {
            return $next($request); // 'admin-panel' lolos tanpa cek akses
        }
        ```
        Kasus yang sama terjadi pada `array_search()` yang mengembalikan index `0`.
    - Solusi: gunakan `=== false`, atau `str_contains()` di PHP 8. Untuk ID dari request yang berupa string, lakukan casting dulu (`(int) $request->id`) baru bandingkan dengan `===`.

- isset() versus empty() (contoh risiko pada input angka 0 atau string '0' dari form)
    - Konsep: `isset()` bernilai `true` jika variabel ada dan bukan `null`, sedangkan `empty()` bernilai `true` jika nilainya falsy (`0`, `'0'`, `''`, `null`, `false`, `[]`).
    - Bug `empty()`: form diskon atau stok diisi `0`, lalu `if (empty($request->discount))` menganggapnya tidak diisi dan memakai nilai default, akibatnya stok atau diskon `0` tidak tersimpan.
    - Bug `isset()`: pada update data, user mengosongkan nomor telepon. Laravel mengubah string kosong menjadi `null`, lalu `if (isset($data['phone']))` bernilai `false`, sehingga nomor lama tidak pernah terhapus. Gunakan `array_key_exists('phone', $data)`.
    - Solusi di Laravel: `$request->filled('discount')` tetap menganggap `'0'` sebagai terisi, ditambah validasi `'discount' => 'nullable|integer|min:0'`.

- Interface versus Abstract Class
    - Interface: kontrak berisi signature method tanpa implementasi dan tidak menyimpan state (boleh punya konstanta, dan sejak PHP 8.4 deklarasi property hook). Satu class bisa implement banyak interface.
    - Abstract: bisa memiliki property, method yang sudah diimplementasi, dan method abstract. Tidak bisa diinstansiasi, dan satu class hanya bisa extend satu abstract class.
    - Bug/Skenario: `PaymentGateway` dibuat sebagai abstract class, lalu class gateway baru yang sudah meng-extend class SDK pihak ketiga tidak bisa ikut memakainya karena PHP hanya mendukung single inheritance. Dengan interface, masalah ini tidak terjadi.

- Trait versus Inheritance (Pewarisan)
    - Trait: kodenya "disalin" ke class yang memakainya, dan satu class bisa memakai banyak trait. Contoh: model `Item` dan `Order` bisa sama-sama menggunakan trait `HasMedia` tanpa harus punya parent yang sama.
    - Inheritance: hubungan "is-a", satu class hanya bisa punya satu parent, dan child bisa override method parent.
    - Bug: dua trait punya method dengan nama yang sama sehingga terjadi fatal error, dan perlu diselesaikan dengan `insteadof`. Untuk inheritance, perubahan method di parent class ikut berdampak ke semua child class, sehingga fitur lain bisa rusak tanpa disadari.

- Dependency Injection versus Service Locator
    - Dependency Injection: dependensi diberikan dari luar lewat constructor atau parameter method. Dependensi terlihat jelas dan container Laravel me-resolve-nya otomatis.
    - Service Locator: class mengambil sendiri dependensinya dari registry global, misalnya `app(PaymentGateway::class)` di dalam method. Dependensinya tersembunyi.
    - Bug: sebuah Action memanggil `app(PaymentGateway::class)` di dalam method. Saat testing, developer tidak tahu class itu butuh PaymentGateway, lupa membuat mock-nya, dan test akhirnya memanggil API payment sungguhan. Dengan DI di constructor, dependensi itu langsung terlihat dan mudah di-mock.


# BAGIAN B  |  Pemecahan Masalah Database & SQL
Gunakan skema tabel sederhana berikut sebagai acuan untuk menjawab soal B1 hingga B3:

```sql
customers (id, name, email, balance, deleted_at)
orders    (id, customer_id, total_amount, status, created_at)
order_items (id, order_id, product_name, quantity, price)
```

## B1. Agregasi SQL
Tulis kueri SQL untuk menampilkan nama pelanggan, total nilai seluruh pesanan yang valid (kecualikan pesanan berstatus 'cancelled'), dan jumlah pesanannya. Hanya tampilkan pelanggan yang memiliki minimal 3 pesanan valid. Urutkan dari total nilai pesanan tertinggi ke terendah. Tuliskan asumsi Anda.

```sql
SELECT
    customers.id,
    customers.name,
    COUNT(orders.id) AS order_count,
    SUM(orders.total_amount) AS total_order_value
FROM customers
JOIN orders ON orders.customer_id = customers.id
WHERE
    orders.status <> 'cancelled'
    AND customers.deleted_at IS NULL
GROUP BY
    customers.id, customers.name
HAVING COUNT(orders.id) >= 3
ORDER BY total_order_value DESC;
```
**Asumsi**
- Pesanan valid = semua status selain 'cancelled' (termasuk 'pending').
- Pelanggan yang sudah soft delete tidak ditampilkan.
- Tabel `orders` tidak memakai soft delete, dan `status` tidak pernah `NULL`.
- `total_amount` dianggap akurat karena dihitung di server.
- `GROUP BY customers.id` karena nama pelanggan bisa sama.

## B2. Performa Kueri & Indexing
Kueri berikut melambat drastis setelah tabel orders mencapai 1 juta baris:

```sql
SELECT *
FROM orders
WHERE DATE(created_at) = '2026-12-01'
  AND status = 'completed';
```

- Mengapa penggunaan fungsi DATE(created_at) dan SELECT * merusak performa pada tabel besar?
    - `DATE(created_at)`: karena kolom dibungkus fungsi, MySQL tidak bisa memakai index B-Tree pada `created_at` (meski index-nya ada), sebab index menyimpan nilai asli `created_at`, bukan hasil `DATE()`. Akibatnya MySQL harus menghitung `DATE()` di setiap baris kandidat, dan jika tidak ada index lain yang membantu, terjadi full table scan atas 1 juta baris.
    - `SELECT *`: mengambil semua kolom, termasuk yang tidak dibutuhkan, sehingga I/O, memori, dan transfer data membesar.

- Tulis ulang kueri tersebut agar bersifat sargable (dapat memanfaatkan B-Tree index secara optimal).
    ```sql
    SELECT id, customer_id, total_amount, status, created_at
    FROM orders
    WHERE
        status = 'completed'
        AND created_at >= '2026-12-01 00:00:00'
        AND created_at < '2026-12-02 00:00:00';
    ```
    - Kolom `created_at` dibiarkan tanpa fungsi dan dibandingkan dengan rentang waktu, sehingga index bisa dipakai.
    - Memakai simbol `>=` dan `<` hari berikutnya, bukan `BETWEEN ... '23:59:59'`, agar data dengan pecahan detik (misalnya `23:59:59.500`) tidak terlewat.

- Composite index apa yang paling tepat Anda buat, dan mengapa urutan kolom pada index tersebut penting?
    ```sql
    CREATE INDEX idx_orders_status_created_at ON orders (status, created_at);
    ```
    - B-Tree diurutkan dari kolom paling kiri, dengan `status` di depan, semua baris `completed` berada berdampingan dan sudah terurut berdasarkan `created_at`.
    - Aturan umumnya: kolom dengan kondisi kesamaan (`=`) seperti `status` diletakkan di depan, kolom dengan kondisi rentang (`>=`, `<`) seperti `created_at` di belakang.
    - Jika urutannya dibalik `(created_at, status)`, MySQL harus memindai semua status dalam rentang tanggal tersebut lalu menyaring `completed` satu per satu.

- Bagaimana Anda memverifikasi peningkatan performa kueri tersebut di MySQL/MariaDB?
    - Jalankan `EXPLAIN` sebelum dan setelah perbaikan
        - `type`: dari `ALL` (full table scan) menjadi `range`.
        - `key`: menampilkan `idx_orders_status_created_at`.
        - `rows`: estimasi baris yang dibaca turun drastis.
    - Jalankan `EXPLAIN ANALYZE` (MySQL) atau `ANALYZE SELECT ...` (MariaDB) untuk melihat waktu eksekusi dan jumlah baris yang sebenarnya.
    - Contoh hasil pada MySQL lokal dengan sekitar 1 juta baris data sintetis (status merata, tanggal acak sepanjang 2026, 687 baris cocok). Angka waktu bergantung pada mesin:

        | Kueri | `type` | Estimasi `rows` | Waktu `EXPLAIN ANALYZE` |
        |---|---|---|---|
        | `DATE(created_at)`, index diabaikan (`IGNORE INDEX`) | `ALL` | 996.057 | ±314 ms |
        | `DATE(created_at)`, dengan index `(status, created_at)` | `ref` (hanya `status` yang dipakai untuk mencari) | 479.180 | ±64 ms |
        | Rentang tanggal (sargable), dengan index | `range` | 687 | ±3 ms |

## B3. Transaksi dan Konsistensi Data
Seorang pelanggan melakukan pembayaran sebesar Rp500.000. Sistem wajib menjalankan 3 langkah: (1) mencatat data pembayaran, (2) mengubah status pesanan menjadi 'paid', dan (3) memotong saldo (balance) pelanggan sebesar Rp500.000. Jika langkah ketiga gagal atau saldo tidak mencukupi, dua langkah pertama harus dibatalkan.

- Jelaskan mekanisme untuk memastikan konsistensi data sekaligus mencegah saldo menjadi minus jika terjadi 2 pembayaran bersamaan (concurrency).
    - 3 langkah tersebut dijalankan di dalam `DB::transaction()` sehingga ketika ada kesalahan, semua perubahan data di-`rollback`.
    - Menggunakan `lockForUpdate()` (`SELECT ... FOR UPDATE`) sehingga transaksi lain yang ingin mengunci atau mengubah baris yang sama harus menunggu sampai transaksi ini selesai. `SELECT` biasa tetap bisa membaca (MVCC), karena itu pengecekan status dan saldo harus dilakukan pada baris yang dibaca dengan lock.
    - Pengecekan status order sebelum pembayaran lewat state machine yang sama dengan Bagian C (`OrderStatus::canTransitionTo()`): hanya order `pending` yang bisa dibayar, sehingga order yang sudah `paid` atau `cancelled` ditolak.
    - Untuk mencegah saldo menjadi minus, saldo dicek setelah baris customer dikunci: `if ($customer->balance < $order->total_amount)`. Sebagai pengaman tambahan di level database: `CHECK (balance >= 0)`.
    - Asumsi: nominal pembayaran sama dengan `total_amount` (Rp500.000 pada contoh), dan tersedia tabel `payments` dengan unique index pada `order_id` untuk mencegah pembayaran ganda.
    - Status `paid` belum ada di aplikasi Bagian C. Jika modul Payment ditambahkan, enum `OrderStatus` mendapat case `Paid`, dan `allowedTransitions()` diubah menjadi `Pending -> Paid/Cancelled` serta `Paid -> Processing`, sehingga aturan transisi tetap berada di satu tempat.

- Tuliskan implementasi kode Laravel menggunakan DB::transaction() beserta row-level locking yang sesuai.
    ```php
    public function pay(int $orderId): Payment
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            $customer = Customer::whereKey($order->customer_id)->lockForUpdate()->firstOrFail();

            if (! $order->status->canTransitionTo(OrderStatus::Paid)) {
                throw new OrderNotPayableException();
            }

            if ($customer->balance < $order->total_amount) {
                throw new InsufficientBalanceException();
            }

            $payment = Payment::create([
                'order_id' => $order->id,
                'customer_id' => $customer->id,
                'amount' => $order->total_amount,
            ]);
            $order->update(['status' => OrderStatus::Paid]);
            $customer->decrement('balance', $order->total_amount);

            return $payment;
        }, attempts: 3);
    }
    ```

- Informasi apa yang harus dicatat ke dalam log dan respons HTTP apa yang dikembalikan jika transaksi gagal?
    **Log**
    - Informasi yang dicatat: request ID, customer (id, balance), order (id, total_amount, status), nominal pembayaran, alasan kegagalan, dan class exception. Data sensitif (password, token, data kartu) tidak dicatat.
    - Level log: `warning` untuk penolakan bisnis (saldo tidak cukup, order tidak bisa dibayar), dan `error` untuk kegagalan sistem (database mati, atau deadlock yang tetap gagal setelah retry).

    **Respons HTTP**

    | Kondisi | Status |
    |---|---|
    | Saldo tidak cukup | 422 |
    | Order tidak bisa dibayar (sudah `paid` atau `cancelled`) | 409 |
    | Order tidak ditemukan | 404 |
    | Error tak terduga | 500 |

    Contoh penanganan di controller (log ditulis di luar transaksi, dan method `context()` pada exception berisi data customer dan order):
    ```php
    public function store(Request $request, int $orderId, PayOrder $payOrder): JsonResponse
    {
        try {
            $payment = $payOrder->pay($orderId);
        } catch (InsufficientBalanceException | OrderNotPayableException $e) {
            Log::warning('Pembayaran ditolak', [
                'request_id' => $request->header('X-Request-ID'),
                'order_id' => $orderId,
                'exception' => $e::class,
                ...$e->context(),
            ]);

            return response()->json(
                ['message' => $e->getMessage()],
                $e instanceof InsufficientBalanceException ? 422 : 409,
            );
        } catch (ModelNotFoundException $e) {
            throw $e; // ditangani Laravel menjadi 404
        } catch (Throwable $e) {
            Log::error('Pembayaran gagal', [
                'request_id' => $request->header('X-Request-ID'),
                'order_id' => $orderId,
                'exception' => $e,
            ]);

            // detail internal tidak dikirim ke client
            return response()->json(['message' => 'Pembayaran gagal diproses. Silakan coba lagi.'], 500);
        }

        return response()->json(['data' => $payment], 201);
    }
    ```


# BAGIAN D  |  Debugging, Code Review & Testing

Metode controller yang ditinjau:

```php
public function store(Request $request)
{
    $order = Order::create([
        'customer_id'  => $request->customer_id,
        'total_amount' => $request->total_amount,
        'status'       => 'pending',
    ]);

    foreach ($request->items as $item) {
        OrderItem::create([
            'order_id'     => $order->id,
            'product_name' => $item['name'],
            'quantity'     => $item['quantity'],
            'price'        => $item['price'],
        ]);
    }

    return response()->json([
        'success' => true,
        'data'    => $order
    ]);
}
```

## D1. Identifikasi Masalah

| Kelemahan / Bug yang Ditemukan | Dampak Bisnis / Risiko Teknis |
|---|---|
| 1. `total_amount` diambil langsung dari client | Manipulasi harga: user bisa membeli barang Rp5.000.000 dengan total Rp1. Kerugian finansial langsung dan laporan penjualan tidak akurat. |
| 2. Tidak ada database transaction | Jika item ke-3 gagal disimpan, order dan 2 item pertama tetap tersimpan (partial write). Data yatim, total tidak cocok dengan item. |
| 3. Tidak ada validasi input | `quantity` atau `price` bisa negatif, nol, atau bukan angka. `items` yang kosong menghasilkan order tanpa item, dan `items` yang tidak dikirim memicu error 500 setelah order terlanjur dibuat. |
| 4. `customer_id` tidak divalidasi dan tidak ada otorisasi | Order bisa dibuat atas nama pelanggan lain (IDOR) atau pelanggan yang sudah di-soft delete. ID yang tidak ada memicu error database (500) jika ada foreign key, atau data yatim jika tidak ada. |
| 5. Tidak ada perlindungan terhadap request ganda | Klik ganda atau retry jaringan membuat order duplikat, sehingga pelanggan bisa ditagih dua kali. |
| 6. Insert item satu per satu tanpa batas jumlah item | Request berisi ribuan item menghasilkan ribuan query, memperlambat server dan bisa dipakai untuk membebani sistem. |
| 7. Respons selalu `200` dan mengirim model mentah | Status seharusnya `201`. Item tidak ikut dikembalikan, dan kolom internal yang ditambahkan kelak bisa ikut terekspos. |

## D2. Kode Perbaikan & Pengujian Otomatis

Kode berikut sama dengan yang dipakai pada aplikasi Bagian C. Nama field item diseragamkan menjadi `product_name`.

**Form Request** (`app/Http/Requests/StoreOrderRequest.php`)

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authentication is outside the scope of this assessment.
    }

    /**
     * total_amount is deliberately not listed: it never reaches validated() and is computed on the server.
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->withoutTrashed()],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array'],
            'items.*.product_name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999.99'],
        ];
    }
}
```

**Action** (`app/Actions/Order/CreateOrder.php`)

```php
<?php

namespace App\Actions\Order;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrder
{
    /**
     * @param  list<array{product_name: string, quantity: int|string, price: int|float|string}>  $items
     */
    public function handle(int $customerId, array $items): Order
    {
        return DB::transaction(function () use ($customerId, $items): Order {
            // Re-checked under a shared lock: the customer may have been deleted after validation.
            $customer = Customer::query()->whereKey($customerId)->sharedLock()->first();

            if ($customer === null) {
                throw ValidationException::withMessages(['customer_id' => 'The selected customer does not exist.']);
            }

            $totalInCents = 0;
            $rows = [];

            foreach ($items as $item) {
                // Money is summed in integer cents to avoid floating point drift.
                $priceInCents = (int) round((float) $item['price'] * 100);
                $quantity = (int) $item['quantity'];
                $totalInCents += $priceInCents * $quantity;

                $rows[] = [
                    'product_name' => $item['product_name'],
                    'quantity' => $quantity,
                    'price' => $this->toDecimal($priceInCents),
                ];
            }

            $order = $customer->orders()->create([
                'status' => OrderStatus::Pending,
                'total_amount' => $this->toDecimal($totalInCents),
            ]);

            $order->items()->createMany($rows);

            return $order->load(['customer', 'items']);
        }, attempts: 3);
    }

    private function toDecimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
```

**Controller** (`app/Http/Controllers/Api/OrderController.php`)

```php
public function store(StoreOrderRequest $request, CreateOrder $createOrder): JsonResponse
{
    $order = $createOrder->handle(
        $request->integer('customer_id'),
        $request->validated('items'),
    );

    return (new OrderResource($order))->response()->setStatusCode(201);
}
```

**Perbaikan terhadap D1**

| No | Perbaikan |
|---|---|
| 1 | `total_amount` tidak ada di rules, sehingga tidak pernah dipakai. Total dihitung server dalam satuan sen (integer). |
| 2 | Order dan item disimpan dalam satu `DB::transaction()` dengan retry jika terjadi deadlock. |
| 3 | Form Request memvalidasi struktur, tipe, dan batas nilai. |
| 4 | Pelanggan harus ada dan belum dihapus, dicek ulang di dalam transaksi dengan `sharedLock()`. Otorisasi kepemilikan membutuhkan autentikasi, yang berada di luar lingkup Bagian C. Pada sistem nyata, `authorize()` harus memeriksanya lewat Policy. |
| 5 | Belum diterapkan pada kode ini. Rancangan Idempotency Key dibahas pada E2. |
| 6 | Maksimal 100 item. Item disimpan lewat relasi `createMany()`, yang tetap menjalankan satu `INSERT` per item agar timestamp dan model event berjalan. Jika batas item diperbesar, ganti dengan `insert()` (batch). |
| 7 | Respons `201` melalui API Resource yang menentukan field secara eksplisit. |

**Keterbatasan:** karena tidak ada katalog produk, harga satuan masih dikirim client. Pada sistem nyata, client hanya mengirim `product_id` dan `quantity`, lalu server mengambil harga dari tabel `products`.

**Feature Test** (`tests/Feature/OrderCreationTest.php`)

```php
public function test_total_is_calculated_on_the_server_and_client_values_are_ignored(): void
{
    $customer = Customer::factory()->create();

    $response = $this->postJson('/api/orders', [
        'customer_id' => $customer->id,
        'total_amount' => 1,
        'status' => 'completed',
        'items' => [
            ['product_name' => 'Keyboard', 'quantity' => 2, 'price' => '350000.10', 'subtotal' => 1],
            ['product_name' => 'Cable', 'quantity' => 3, 'price' => 0.2],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.total_amount', '700000.80')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonCount(2, 'data.items');

    $this->assertDatabaseHas('orders', ['total_amount' => '700000.80', 'status' => 'pending']);
}
```

File test yang sama juga menguji input tidak valid, pelanggan yang sudah dihapus, rollback saat satu item gagal disimpan, dan jumlah query pada daftar pesanan.

## D3. Konkurensi dan Keandalan

| Risiko saat 100 order masuk bersamaan | Mitigasi di Laravel & MySQL |
|---|---|
| **Overselling stok:** banyak request membaca stok yang sama lalu semuanya lolos | Kurangi stok secara atomik dengan syarat `WHERE stock >= qty`, lalu periksa jumlah baris yang berubah. Tambahkan kolom `UNSIGNED` atau `CHECK (stock >= 0)`. |
| **Kuota promo terlampaui** atau dipakai berulang | Increment atomik dengan syarat `used < quota`, ditambah unique index `(promo_id, customer_id)` pada tabel pemakaian promo. |
| **Deadlock** karena urutan lock berbeda antar transaksi | Kunci produk selalu dengan urutan yang sama (urut `product_id`), buat transaksi sesingkat mungkin, dan gunakan `DB::transaction(..., attempts: 3)`. |
| **Antrean lock** pada produk populer sehingga request timeout | Tidak ada panggilan API eksternal atau kirim email di dalam transaksi. Proses tersebut dipindah ke queue setelah commit (`afterCommit`). Untuk flash sale, order diantrekan lewat queue. |
| **Order ganda** akibat retry atau klik ganda | Idempotency Key dengan unique index (lihat E2). |
| **Koneksi database dan worker habis** | Rate limiting (`throttle`), atur jumlah PHP-FPM worker sesuai `max_connections`, dan pantau slow query. |

Contoh pengurangan stok dan kuota promo (rancangan, karena Bagian C tidak memiliki stok maupun promo):

```php
DB::transaction(function () use ($items, $promoId) {
    foreach (collect($items)->sortBy('product_id') as $item) {
        $updated = Product::whereKey($item['product_id'])
            ->where('stock', '>=', $item['quantity'])
            ->decrement('stock', $item['quantity']);

        if ($updated === 0) {
            throw new OutOfStockException($item['product_id']);
        }
    }

    $claimed = Promo::whereKey($promoId)
        ->whereColumn('used', '<', 'quota')
        ->increment('used');

    if ($claimed === 0) {
        throw new PromoQuotaExceededException($promoId);
    }

    // simpan order dan item di sini
}, attempts: 3);
```

Update atomik dipilih dibanding `lockForUpdate()` lalu update, karena pengecekan dan perubahan terjadi dalam satu query sehingga lock dipegang lebih singkat. `lockForUpdate()` tetap dipakai jika keputusan membutuhkan logika di PHP, seperti pada B3.

Verifikasi sebelum produksi: load test (misalnya k6) dengan request paralel ke produk yang sama, lalu pastikan stok tidak negatif dan jumlah order sesuai dengan stok yang berkurang.


# BAGIAN E  |  Arsitektur & Pemikiran Produk

## E1. Investigasi & Penskalaan (10 Ribu ke 5 Juta Data)

### Langkah investigasi

| Urutan | Langkah | Alasan didahulukan |
|---|---|---|
| 1 | Reproduksi dan ukur: pecah 15 detik menjadi waktu database, PHP, jaringan, dan render (APM, Telescope atau Debugbar di staging dengan data setara) | Tanpa angka awal, optimasi hanya tebakan dan hasilnya tidak bisa dibuktikan. |
| 2 | Cari query bermasalah lewat slow query log, hitung jumlah query per halaman (N+1) | Menentukan target. Biasanya sebagian kecil query menyumbang sebagian besar waktu. |
| 3 | Jalankan `EXPLAIN ANALYZE` pada query terlambat | Menunjukkan penyebabnya: full scan, index tidak terpakai, temporary table, atau filesort. |
| 4 | Perbaiki di level query dan index: eager loading, query sargable, composite index, pagination | Murah, risiko kecil, dan memperbaiki akar masalah. |
| 5 | Jika agregasi masih berat, tambahkan cache atau summary table | Menambah kompleksitas dan data bisa tertinggal, jadi dilakukan setelah query benar. |
| 6 | Jika beban baca masih tinggi, pertimbangkan read replica, partisi, atau arsip data lama | Biaya infrastruktur dan operasional paling besar. |
| 7 | Ukur ulang, tetapkan target (misalnya p95 di bawah 1 detik), pasang monitoring | Memastikan perbaikan nyata dan regresi cepat ketahuan. |

### Teknik optimasi dan trade-off

| Teknik | Penerapan | Trade-off |
|---|---|---|
| Composite / covering index | `(status, created_at, total_amount)` agar agregasi per status dan tanggal cukup membaca index | Index memakan storage dan memperlambat `INSERT`/`UPDATE`. Membuat index pada tabel besar harus direncanakan. |
| Perbaikan query Eloquent | `with()`, `withCount()`, `select()` kolom yang perlu, agregasi di database, rentang tanggal tanpa `DATE()` | Kode query lebih spesifik, dan kolom yang tidak di-`select` tidak tersedia. |
| Cursor (keyset) pagination | `cursorPaginate()` untuk daftar order | Tidak bisa lompat ke halaman tertentu dan tidak ada total halaman. |
| Cache | `Cache::flexible()` dengan Redis untuk angka dashboard | Data bisa tertinggal, dan perlu strategi invalidasi. |
| Summary table | Tabel `daily_order_summaries` (tanggal, status, jumlah, total) yang diperbarui oleh job | Ada jeda data, perubahan status harus ikut dihitung, dan perlu proses rekonsiliasi. |
| Read replica | Query laporan diarahkan ke replica | Replication lag, serta tambahan biaya dan operasional. |
| Partisi atau arsip | Pisahkan order lama berdasarkan periode | Di MySQL, tabel berpartisi tidak mendukung foreign key, dan setiap unique key harus memuat kolom partisi. |

Sejalan dengan A2, summary table dan replica di atas tidak berarti menerapkan CQRS penuh. Model tulis tetap satu, dan pemisahan baca hanya dilakukan pada halaman yang terbukti lambat.

## E2. Reliabilitas Transaksi & Idempotency

### Mencegah partial write
Order dan 10 item disimpan dalam satu `DB::transaction()`, seperti pada `CreateOrder` di Bagian C. Jika koneksi database putus atau satu item gagal sebelum commit, semua perubahan di-rollback. Putusnya koneksi client tidak membuat data tersimpan sebagian: server menyelesaikan transaksi (commit semua) atau gagal (rollback semua).

### Rancangan Idempotency Key
Bagian C belum menerapkannya (tercatat sebagai keterbatasan). Rancangannya:

1. Client membuat UUID saat form dibuka, lalu mengirimnya pada header `Idempotency-Key`. Retry memakai key yang sama.
2. Tombol Submit dinonaktifkan selama request berjalan. Ini hanya bantuan di UI, jaminannya tetap di server.
3. Server menyimpan key dengan unique index, dalam transaksi yang sama dengan pembuatan order.

```php
Schema::create('idempotency_keys', function (Blueprint $table) {
    $table->id();
    $table->foreignId('customer_id')->constrained();
    $table->uuid('key');
    $table->char('request_hash', 64);
    $table->foreignId('order_id')->nullable()->constrained();
    $table->timestamps();

    $table->unique(['customer_id', 'key']);
});
```

```php
class CreateOrderOnce
{
    public function __construct(private CreateOrder $createOrder) {}

    public function handle(string $key, int $customerId, array $items): Order
    {
        $hash = hash('sha256', json_encode($items));

        try {
            return DB::transaction(function () use ($key, $customerId, $items, $hash) {
                $record = IdempotencyKey::create([
                    'customer_id' => $customerId,
                    'key' => $key,
                    'request_hash' => $hash,
                ]);

                $order = $this->createOrder->handle($customerId, $items);
                $record->update(['order_id' => $order->id]);

                return $order;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $record = IdempotencyKey::where('customer_id', $customerId)->where('key', $key)->firstOrFail();

            abort_if($record->request_hash !== $hash, 422, 'Idempotency-Key sudah dipakai untuk data yang berbeda.');

            return $record->order;
        }
    }
}
```

| Skenario | Hasil |
|---|---|
| Request pertama | Key dan order tersimpan, respons `201`. |
| Klik kedua saat request pertama masih berjalan | `INSERT` key kedua menunggu di unique index. Setelah yang pertama commit, yang kedua mendapat pelanggaran unique dan menerima order yang sama. |
| Request pertama gagal (rollback) | Key ikut terhapus, sehingga retry diproses normal. |
| Key sama, isi berbeda | `422`. |
| Key lama | Dihapus terjadwal, misalnya setelah 48 jam. |

### Client timeout padahal server berhasil
- Client mengulang request dengan key yang sama. Server tidak membuat order baru, hanya mengembalikan order yang sudah ada, sehingga retry aman.
- Client memakai retry dengan jeda bertahap (exponential backoff), dan tidak membuat key baru sampai mendapat jawaban pasti.
- Email dan proses lanjutan dikirim lewat queue setelah commit, sehingga tidak memperlambat respons dan tidak terkirim ganda akibat retry.

## E3. Prioritas Pengembangan Produk

| Prioritas | Peningkatan | (a) Masalah bisnis yang diselesaikan | (b) Alasan peringkat | (c) Risiko teknis / kompromi |
|---|---|---|---|---|
| #1 | Autentikasi, otorisasi per peran, dan rate limiting | Siapa pun yang bisa mengakses API dapat melihat, mengubah, dan menghapus data pelanggan serta order. | Di atas #2 karena risiko kebocoran dan manipulasi data berlaku untuk setiap request, bukan hanya saat retry. Peringkat berikutnya juga butuh identitas pelaku. | Semua client harus disesuaikan. Aturan akses yang salah bisa memblokir pekerjaan operasional. |
| #2 | State machine status order dan Idempotency Key; Delete diganti pembatalan | Order ganda, tagihan ganda, status yang melompat, dan order yang hilang karena dihapus. | Di atas #3 karena mencegah data salah terbentuk, sedangkan audit trail hanya merekamnya. | Perlu membersihkan data lama yang statusnya tidak sesuai. Client harus mengirim key. Edit order harus dibatasi pada status tertentu. |
| #3 | Audit trail: riwayat perubahan order dan status | Sengketa dengan pelanggan dan kesalahan internal tidak bisa ditelusuri. | Di atas #4 karena riwayat yang tidak dicatat hari ini tidak bisa dibuat ulang, dan menjadi dasar rekonsiliasi pembayaran. | Tabel cepat membesar sehingga perlu kebijakan retensi. Data pribadi di log harus dibatasi. |
| #4 | Pencarian, filter, pagination, dan index pada daftar order | Tim operasional lambat menemukan order, dan halaman melambat seiring data bertambah. | Di atas #5 karena dipakai setiap hari, dan pembayaran akan menambah volume data serta kebutuhan mencari order. | Terlalu banyak index memperlambat penulisan. Kombinasi filter bebas sulit dioptimasi semuanya. |
| #5 | Pembayaran dan faktur (payment gateway, webhook, PDF lewat queue) | Pencocokan pembayaran manual lambat dan rawan salah. | Dampaknya besar, tetapi paling aman dibangun setelah akses, integritas status, dan audit tersedia. | Webhook bisa terkirim ganda atau tidak berurutan, bergantung pada pihak ketiga, dan perlu queue worker serta rekonsiliasi. |

Catatan: sebagian #2 (state machine, perhitungan total di server) dan #4 (pagination, filter status) sudah ada pada aplikasi Bagian C. Peringkat di atas mengacu pada sistem di soal, yang hanya memiliki Create, Edit, Delete, dan View Order. Urutan #5 dapat naik jika bisnis sudah menerima pembayaran online dalam waktu dekat.
