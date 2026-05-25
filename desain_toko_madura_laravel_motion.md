# Stoko · Panduan Desain & Implementasi

> Kasir dan stok untuk toko Madura, kelontong, dan warung kecil. Dari HP, tanpa belajar lama.
>
> **Status dokumen:** diperbarui dari implementasi web/app per 25 Mei 2026. Dokumen ini adalah gabungan product/design spec dan catatan kondisi implementasi saat ini.

---

## Status Implementasi Saat Ini

Stoko saat ini sudah berjalan sebagai aplikasi Laravel + Livewire mobile-first dengan fitur inti POS dan stok. Test suite terakhir: **168 tests passed, 469 assertions**.

### Sudah ada di app

- Landing page publik, register, login, dan onboarding buat toko.
- Dashboard toko dengan penjualan hari ini, estimasi untung, stok perlu perhatian, barang hampir expired, barang laris, dan transaksi terakhir.
- Manajemen barang: tambah/ubah, barcode, kategori, harga beli/jual, stok minimum, expired, filter, tambah stok cepat, dan import CSV.
- POS penjualan: cari barang, scan barcode via Enter, tambah cepat, keranjang, diskon sesuai paket, pelanggan, hutang, pembayaran tunai, simpan transaksi, dan stock movement otomatis.
- Pelanggan dan hutang: daftar pelanggan, detail saldo hutang, catat pembayaran, alokasi ke transaksi lama.
- Supplier, pembelian/restok, draft/posting, update stok, update harga beli, dan audit stok.
- Stok opname: draft/posting, input stok fisik, selisih otomatis, dan adjustment stock movement.
- Laporan: ringkasan penjualan, transaksi, estimasi untung, dan riwayat stok.
- Struk thermal dan pesan bawah struk dari pengaturan toko.
- Billing: paket habis, checkout demo, riwayat pembayaran, plan gate, trial countdown, dan command harian `subscriptions:process`.
- Multi-toko dasar: tenant switcher dan tambah outlet untuk Premium.
- Panel super-admin internal: dashboard, daftar toko, detail toko, suspend/activate, dan extend trial.
- Role access: owner, admin, kasir, dan super-admin internal.

### Belum / roadmap

- QRIS otomatis dan integrasi gateway produksi masih placeholder. `PaymentService` sekarang mode demo/Midtrans-ready.
- Multi-payment penuh (tunai + QRIS + transfer dalam satu transaksi) belum menjadi flow utama. App sekarang praktis menangani tunai dan hutang.
- Logo struk dan upload gambar QRIS belum menjadi pengaturan aktif.
- Laporan per kasir dan margin per produk masih kandidat fitur lanjutan, bukan baseline saat ini.
- README project belum diubah dari README bawaan Laravel.

---

## Apa itu Stoko

Bayangkan Pak Madun. Jam 6 pagi tokonya buka. Ibu-ibu antri beli telur, indomie, gula. Pak Madun catat di buku. Setengah halaman, kelewat satu. Sore harinya stok kopi tinggal sedikit, lupa dicatat. Besok pagi habis sebelum buka.

**Stoko menggantikan buku itu.** Bukan dengan software berat yang harus dipelajari, tapi dengan aplikasi yang langsung bisa dipakai—di HP yang itu-itu juga.

Lebih spesifik, Stoko adalah:

- **Platform SaaS multi-toko.** Satu aplikasi, banyak toko, data terpisah otomatis.
- **Mobile-first.** Dirancang dari layar 5 inci, bukan dari laptop yang baru "dimobile-kan".
- **Untuk gaptek.** Pemilik 50 tahun yang baru bisa WhatsApp pun bisa pakai.
- **Cepat.** 1 transaksi selesai dalam 3 ketukan. Onboarding toko baru di bawah 1 menit.

---

## Untuk Siapa

| Persona | Yang dia butuhkan | Yang dia tolak |
|---|---|---|
| **Pemilik toko (owner)** | Tahu hari ini jual berapa, stok mana yang habis, untung kira-kira berapa | Software yang minta pelatihan |
| **Kasir** | Layar besar, tombol besar, transaksi 3 ketuk | Banyak menu, banyak istilah asing |
| **Admin** (anak/sodara owner) | Bisa bantu tambah barang & cek stok | Akses penuh yang bikin owner cemas |

Mayoritas user buka dari **HP Android entry-level**. Sebagian besar baru lulus dari catatan buku tulis. Kalau aplikasi terasa "kerennya keterlaluan", justru menakutkan—mereka tutup, balik ke buku.

---

## Apa Stoko Bukan

Sama pentingnya dengan tahu Stoko itu apa.

- **Bukan ERP.** Tidak ada akuntansi penuh, jurnal, neraca, faktur pajak.
- **Bukan supermarket POS.** Tidak ada multi-warehouse, return management rumit, EDI ke distributor.
- **Bukan inventory enterprise.** Tidak ada FIFO/LIFO compliance, batch tracking detail untuk regulasi.
- **Bukan marketplace integrator.** Tidak sync ke Tokopedia/Shopee.

Kalau toko butuh hal-hal di atas, mereka sudah bukan target Stoko. **Stoko cukup untuk 90% toko kecil yang masih pakai buku tulis.** Itu cukup.

---

## 3 Mantra

Pegang ini saat ragu mengambil keputusan desain:

> **Sederhana dulu, canggih nanti.**
> Kalau dua opsi sama bagusnya, pilih yang lebih simpel.

> **Mudah dipahami > terlihat keren.**
> UI yang cantik tapi bikin user bingung adalah desain yang gagal.

> **Kompleksitas SaaS adalah urusan kami, bukan urusan user.**
> Kata "tenant", "workspace", "scope" tidak boleh muncul di mata user toko.

---

## Standar Sukses Konkret

Bukan opini, ini angka yang harus dicapai:

| Metrik | Target |
|---|---|
| Onboarding toko baru | ≤ 60 detik dari klik "Daftar" ke dashboard |
| 1 transaksi tunai | ≤ 3 ketukan (tambah, lihat total, simpan) |
| Scan barcode → masuk keranjang | 1 scan, tanpa konfirmasi |
| Cari barang | ≤ 200ms terlihat hasil |
| Owner baru pertama kali login | Paham dashboard tanpa tutorial |
| Body text di HP | Minimal 16px |
| Tombol utama | Minimal 44px tinggi (target tap iOS) |
| Halaman muat di 4G | < 1 detik feel-time |

Kalau salah satu meleset, ada yang perlu diperbaiki.

---

## 7 Prinsip Inti

### 1. Mudah dipahami > terlihat canggih
Tampilan yang modern tapi membingungkan = gagal. Tidak ada negosiasi.

### 2. Satu layar, satu fokus
Setiap halaman harus jelas: ini halaman apa, aksi utamanya apa, tombolnya yang mana. Kalau user harus berpikir 2 detik untuk tahu, layar itu terlalu ramai.

### 3. Mobile-first—bukan basa-basi
Mulai dari 360px. Kalau di HP tidak nyaman, dianggap belum selesai. Desktop datang belakangan, bukan duluan.

### 4. Tombol besar, teks jelas, flow singkat
Pemilik toko sering buru-buru sambil pegang barang. Asumsi: jari tebal, layar kotor, tangan tidak fokus. Desain untuk kondisi itu.

### 5. Data penting di muka
Stok habis, stok menipis, hampir expired, penjualan hari ini, estimasi untung. Owner buka aplikasi—5 detik—dia harus sudah tahu kondisi tokonya.

### 6. SaaS-nya tidak kelihatan
Owner buka aplikasi, dia merasa: "ini aplikasi toko saya". Bukan "saya sedang mengelola tenant dengan subscription Pro". Kata-kata teknis backend tidak boleh bocor ke UI.

### 7. Motion membantu, bukan pamer
Motion dipakai untuk memperjelas state, bukan dekorasi. Kalau animasi memperlambat kasir, copot. Animasi 800ms = no.

---

## Arah Produk

Stoko membantu toko kecil mengelola:

- **Barang** — data, harga beli, harga jual, kategori, barcode, expired
- **Stok** — masuk (PO), keluar (jual), penyesuaian (opname)
- **Transaksi** — kasir POS dengan keranjang, barcode, diskon, tunai, dan hutang pelanggan
- **Pelanggan & hutang** — daftar pelanggan, catat bon, bayar nyicil
- **Laporan** — penjualan harian/mingguan/bulanan, estimasi untung, riwayat stok
- **Pengingat** — stok menipis, barang hampir expired, trial mau habis
- **User toko** — owner, admin, kasir, masing-masing dengan akses yang pas
- **Paket langganan** — trial 14 hari → basic / pro / premium

Sistem terasa seperti **alat bantu usaha**, bukan software yang bikin takut.

---

## SaaS Multi-Toko

Satu aplikasi, banyak toko. Setiap toko adalah **tenant** terpisah—tapi kata itu tidak pernah muncul di UI.

**Yang user lihat:**
- Owner masuk → langsung di "Toko Berkah" miliknya
- Owner punya 3 toko (paket Premium) → muncul switcher kecil di header
- Kasir masuk → cuma lihat toko tempat dia kerja

**Yang user TIDAK lihat:**
- Kata "tenant", "workspace", "scope"
- Bahwa ribuan toko lain pakai aplikasi yang sama
- Setting yang relevan untuk SaaS, bukan untuk toko (admin URL, tenant ID, dll)

**Di belakang layar:**
- Shared database, semua tabel operasional pakai `tenant_id`
- Middleware resolve tenant aktif setiap request
- Global scope di Eloquent—mustahil bocor antar toko
- 3 role: **Owner** (akses penuh), **Admin** (kelola barang/stok), **Kasir** (fokus transaksi)
- Super-admin internal Stoko dipisahkan dari role toko. Ia mengakses `/admin`, bukan outlet/toko seperti user biasa.

---

## Stack Teknologi

**Pilihan implementasi saat ini:** Laravel 13 + PHP 8.3 + Livewire 4 + Tailwind + Alpine.js + Blade.

Bukan karena tren—karena cocok dengan ambisinya.

| Komponen | Kenapa |
|---|---|
| **Laravel** | Cepat bangun CRUD, autentikasi, migration. Ekosistem matang. Cocok untuk operasional bisnis. |
| **MySQL** | Target production: single database, shared tables + `tenant_id`. Paling realistis untuk MVP multi-tenant. |
| **SQLite** | Dipakai lokal/test lewat `database/database.sqlite` bila environment mengarah ke SQLite. |
| **Livewire** | Interaktif tanpa SPA. Search live, keranjang dinamis, total real-time—tanpa nulis API + React terpisah. |
| **Tailwind CSS** | Utility-first. Cepat iterate. Konsisten. |
| **Alpine.js** | Micro-interaction ringan (toggle, modal, dropdown). Sudah dibundel Livewire. |
| **Blade** | Layout dasar. Pisahkan dari Livewire saat tidak perlu reactivity. |

**Prinsip:** Teknologi mengikuti UX, bukan sebaliknya. Jangan tambah stack rumit hanya karena ingin.

### Pendekatan multi-tenant

Single database, shared tables, `tenant_id` di tiap tabel operasional. Sederhana, scalable sampai ribuan tenant, mudah backup/restore. Sharding/per-DB tenancy ditunda sampai benar-benar perlu.

---

## Struktur Data

### Prinsip
- Setiap data operasional milik 1 tenant—`tenant_id` wajib, dijaga lewat trait `BelongsToTenant` + global scope
- Histori transaksi tidak boleh hilang/berubah—write-only style
- Skema bisa dikembangkan tanpa breaking change
- Boleh duplikasi data (mis. `product_name` di `sale_items`) demi histori yang akurat

### Tabel inti

| Tabel | Fungsi |
|---|---|
| `users` | Akun login global, bisa ikut banyak toko |
| `tenants` | Data toko: nama, slug, kontak, paket, status langganan |
| `tenant_users` | Pivot user↔toko dengan role (owner/admin/kasir) |
| `categories` | Kategori barang per toko |
| `products` | Master barang: nama, barcode, harga beli/jual, stok, min stok, expired |
| `sales` | Header transaksi: invoice, total, diskon, bayar, kembalian, metode |
| `sale_items` | Detail barang per transaksi (dengan snapshot harga) |
| `stock_movements` | Audit trail stok: masuk/keluar/adjust, alasan, referensi |
| `product_expiries` | Batch expired per barang (opsional) |
| `customers` + `customer_payments` | Pelanggan langganan & cicilan hutang |
| `suppliers` + `purchases` + `purchase_items` | Restok dari supplier |
| `stock_opnames` + `stock_opname_items` | Audit fisik vs sistem |
| `subscriptions` + `payments` | Riwayat langganan & pembayaran |

Tambahan implementasi saat ini: `tenants.receipt_footer` menyimpan pesan bawah struk; `products.barcode` dipakai oleh POS, pembelian, dan opname untuk pencarian/scan.

**Rule keras:** semua tabel operasional punya `tenant_id`. Tidak ada pengecualian.

---

## Prinsip Implementasi Laravel

Struktur folder mengikuti domain, bukan tipe file. Saat ini domain utama hidup di `app/Models`, `app/Services/PaymentService.php`, `app/Support`, `app/Http/Middleware`, dan Livewire single-file components di `resources/views/components`.

**Yang wajib:**
- Semua query lewat tenant scope—lupa = bocor data, otomatis dianggap bug critical
- Transaksi penjualan dibungkus `DB::transaction` + `lockForUpdate` pada produk
- Stok ter-update bersama sale di transaction yang sama (atomic)
- Validasi pakai Form Request atau inline `validate()` di Livewire—jangan tersebar
- Error message berbahasa Indonesia ramah ("Email wajib diisi", bukan "validation.required")
- Logic bisnis besar pindah ke `Services/`—jangan menumpuk di Livewire

**Untuk halaman transaksi**, Livewire single-file component (`.blade.php` dengan `<?php` di atas) adalah default. Reactive properties + actions. Alpine cuma untuk visual toggle.

---

## Bahasa UI

Stoko bicara seperti tetangga yang ngerti komputer, bukan engineer.

### Pakai
- **Tambah Barang** · **Simpan** · **Toko Saya** · **Penjualan Hari Ini** · **Stok Menipis** · **Barang Habis** · **Paket Langganan** · **Tambah Kasir** · **Cari Barang** · **Bayar Nanti (Hutang)** · **Sudah Masuk** · **Cetak Struk**

### Hindari mati-matian
- ~~Tenant Settings~~ → **Pengaturan Toko**
- ~~Inventory Reconciliation~~ → **Stok Opname**
- ~~Workspace Management~~ → **Toko Saya**
- ~~Subscription Object~~ → **Paket Langganan**
- ~~Reorder Point~~ → **Stok Minimum**

**Rule:** kalau istilahnya bocor dari backend ke UI, anggap bug. Perbaiki.

---

## Identitas Visual

**Karakter yang dibangun:** modern · bersih · rapi · ramah · praktis · terpercaya · ringan · tidak mengintimidasi.

**Karakter yang ditolak:** enterprise berat · mewah berlebihan · ramai warna · padat informasi · dingin/korporat.

### Warna

Netral sebagai dasar. Satu primary (hijau toko). Status berwarna seperlunya saja.

```css
/* Surface */
--bg:             #f8fafc;
--surface:        #ffffff;
--surface-soft:   #f1f5f9;
--text:           #0f172a;
--text-muted:     #64748b;
--line:           rgba(15, 23, 42, 0.08);

/* Brand & status */
--primary:        #16a34a;  /* aksi utama, total, "lunas" */
--primary-hover:  #15803d;
--warning:        #f59e0b;  /* stok menipis, hampir expired, trial mau habis */
--danger:         #ef4444;  /* stok habis, expired, error */
--info:           #2563eb;  /* tip, laporan, panduan */
--success:        #16a34a;
```

| Warna | Dipakai di |
|---|---|
| Primary hijau | Tombol utama, total, "Simpan", "Lunas", paket aktif |
| Warning | Badge "Menipis", trial countdown ≤3 hari, "Hutang" |
| Danger | "Habis", "Expired", "Suspend Toko", error |
| Info | Notice ringan, link bantuan, link upgrade |

### Tipografi

**Inter** sebagai default (fallback: Manrope, Plus Jakarta Sans, system-ui).

| Tingkat | Ukuran |
|---|---|
| Judul utama (hero, dashboard) | 28–36px |
| Judul section | 22–28px |
| Judul card | 18–20px |
| Body | **16px minimum** (non-negotiable di HP) |
| Label kecil | 14px |
| Caption | 12–13px |

### Spacing

Skala konsisten: **4 · 8 · 12 · 16 · 20 · 24 · 32 · 40 · 48 · 64**.

Lebih banyak ruang kosong = lebih ramah untuk awam. Ruang kosong itu fitur, bukan pemborosan.

### Radius & Shadow

Lengkung halus, bayangan tipis. Tidak boxy, tidak melayang dramatis.

```css
--radius-sm: 10px;   /* badge, tombol kecil */
--radius-md: 14px;   /* input, tombol besar */
--radius-lg: 16px;   /* card, modal panel */
--radius-xl: 20px;   /* hero card, success modal */
--shadow-soft: 0 10px 30px rgba(15, 23, 42, 0.06);
```

---

## Motion

Motion adalah garam—sedikit bikin gurih, banyak bikin tidak enak.

### Yang boleh

- Feedback tombol (scale 0.97, 140ms)
- Toast notification (fade + slide 1cm)
- Modal smooth (200–280ms)
- Dropdown / accordion (180–220ms)
- Card hover ringan
- Loading state sederhana (skeleton tipis, dot pulsing)
- Item keranjang masuk halus
- Total berubah dengan transisi singkat

### Yang dilarang

- Bounce berlebihan
- Animasi >400ms untuk feedback aksi
- Parallax
- Motion dekoratif yang tidak punya fungsi
- Transisi yang memperlambat transaksi
- Multiple elements moving sekaligus

### Durasi

| Interaksi | Durasi |
|---|---|
| Hover / tap feedback | 120–180ms |
| Dropdown / accordion | 180–220ms |
| Modal / panel | 200–280ms |
| Toast in/out | 220–300ms |

**Rule keras:** transaksi harus lebih cepat dari animasinya. Kalau motion menghambat kasir, copot.

---

## Navigasi

### Bottom navigation (mobile)

5 menu utama, fixed di bawah:

```
[ Beranda ] [ Barang ] [ ●Jual ] [ Laporan ] [ Lainnya ]
```

Tombol **Jual** menonjol (mengambang sedikit, hijau, ikon putih)—karena ini aksi paling sering. Toko buka, kasir butuh sekali tap.

### "Lainnya"

Bukan tempat sampah—ini layer kedua yang sengaja disembunyikan agar layar utama bersih. Isinya:

**Untuk owner:**
- Pengaturan Toko
- Kasir & Admin
- Paket Langganan
- Riwayat Pembayaran
- Pelanggan · Supplier · Pembelian · Stok Opname · Riwayat Stok
- Tambah Outlet (premium)

**Untuk kasir/admin:** hanya yang relevan untuk role.

**Rule:** fitur SaaS (billing, paket) **tidak boleh** memenuhi layar utama transaksi.

---

## Halaman Demi Halaman

### 1. Landing Page (publik)

Hero punchy: "Catat jualan & stok, dari HP saja." CTA: **Coba Gratis 14 Hari**. Section: masalah toko → solusi → fitur → preview HP → harga → daftar. Total scroll: 4–5 layar HP, tidak lebih.

Status saat ini: landing sudah ada dan mengarah ke register/login. Pastikan klaim fitur di landing tidak menjanjikan QRIS otomatis sebelum gateway produksi aktif.

### 2. Onboarding (≤60 detik)

3 langkah:
1. Daftar (nama, email, HP, sandi)
2. Buat toko (nama toko, paket)
3. Masuk dashboard

Tidak ada wizard panjang. Tidak ada survey "industri toko Anda apa?". Begitu klik "Buat Toko", masuk.

Status saat ini: register dan onboarding toko sudah tersedia. Toko baru masuk trial sesuai `config/plans.php`.

### 3. Dashboard Toko (Beranda)

Owner buka—dalam 5 detik harus tahu:

- **Penjualan hari ini** (angka besar, hijau)
- **Estimasi untung hari ini**
- **Stok yang perlu perhatian** (habis + menipis)
- **Hampir expired**
- **Barang laris 7 hari**

Hindari: chart rumit, terlalu banyak kartu, KPI tanpa konteks.

Status saat ini: dashboard sudah menampilkan angka utama, sparkline 7 hari, stok menipis/habis, hampir expired, barang laris, dan transaksi terakhir.

### 4. Barang

Card list (bukan tabel). Per card: nama, harga jual, stok, status (Aman/Menipis/Habis), tanggal expired kalau ada. Search live + filter chips.

Tombol **+ Tambah** kanan atas. **Import CSV** untuk owner yang sudah punya catatan barang. **+ Stok** dan **Ubah** di tiap card.

Status saat ini: fitur barang sudah mencakup kategori, barcode, harga beli/jual, stok, stok minimum, expired, import CSV dengan preview, limit produk per paket, dan stock movement untuk penyesuaian stok cepat.

### 5. Transaksi (Jual) — Halaman Paling Penting

Inilah halaman yang dipakai paling sering, saat toko paling ramai, oleh user paling burnout.

**Atas:** judul + search bar besar (juga untuk scan barcode—Enter di akhir = auto-tambah).

**Tengah:** hasil cari ATAU "Tambah Cepat" (6 barang sering dijual). Card besar, 2 kolom, tap = masuk keranjang.

**Bawah (sticky):** total belanja besar. Tap untuk expand → input bayar, kembalian, tombol **Simpan Transaksi** lebar penuh.

**Aturan transaksi:**
- Total selalu terlihat tanpa scroll
- Tombol utama dalam jangkauan ibu jari (bawah layar)
- Jangan ada popup yang menutup keranjang
- Jangan pindah halaman selama transaksi
- Feedback < 200ms

**Untuk paket Pro+:**
- Diskon (Rp atau %)
- Pelanggan + bayar nanti (hutang)
- Roadmap: multi-payment penuh (Tunai, QRIS, Transfer, Hutang)

Status saat ini:
- POS sudah mendukung barcode, keranjang, diskon nominal, pembayaran tunai, hutang pelanggan, stock movement, dan struk.
- Diskon dan hutang digate via `PlanLimits::can()`.
- Multi-payment penuh dan QRIS otomatis masih roadmap. Jangan tampilkan sebagai fitur final di UI publik sebelum selesai.

### 6. Laporan

Tab: Hari Ini · Minggu Ini · Bulan Ini.
Cards: total penjualan, jumlah transaksi, estimasi untung.
Bar chart sederhana untuk trend.
Daftar transaksi—tap untuk detail.

Tambahan untuk Pro+: laporan per kasir, laporan margin per produk, riwayat stok (in/out/adjust).

Status saat ini: ringkasan laporan dan riwayat stok sudah ada. Laporan per kasir dan margin per produk masih kandidat lanjutan.

### 7. Detail Transaksi

Per transaksi: nomor invoice, tanggal, kasir, daftar barang (qty × harga = subtotal), subtotal, diskon, total, bayar, kembalian. Untuk owner/admin: tampilkan **estimasi untung** transaksi itu. Tombol **Cetak Struk** untuk paket Basic+.

Status saat ini: detail transaksi dan struk thermal sudah ada. Footer struk bisa diatur dari Pengaturan Toko.

### 8. Pelanggan (Pro+)

List + saldo hutang. Klik pelanggan → detail: saldo hutang besar di atas, daftar transaksi belum lunas, riwayat pembayaran, tombol **Catat Pembayaran** (alokasi FIFO ke sales terlama).

Status saat ini: pelanggan dan hutang sudah tersedia untuk paket yang membuka `customer_debt`.

### 9. Pembelian / Restok (semua paket)

Dari supplier mana, barang apa, harga beli berapa, jumlah berapa. Simpan **Draft** (catat saja) atau **Posting** (stok otomatis bertambah, harga beli ter-update, stock_movement terekam).

Status saat ini: supplier, daftar pembelian, tambah pembelian, detail pembelian, draft/posting, update stok, dan update harga beli sudah ada.

### 10. Stok Opname (semua paket)

Hitung fisik di gudang vs angka di sistem. Selisih dihitung otomatis (hijau lebih, merah kurang). Posting → stok disesuaikan, audit trail tersimpan.

Status saat ini: opname draft/posting, tambah semua barang aktif, penyesuaian stok, dan audit `stock_movements` sudah ada.

### 11. Pengaturan Toko & Lainnya

Owner only. Nama toko, alamat, HP, pesan bawah struk, paket aktif, daftar kasir/admin, riwayat pembayaran, dan tambah outlet untuk Premium.

Status saat ini: pengaturan toko, pesan bawah struk, user toko, paket, riwayat bayar, tenant switcher, dan tambah outlet Premium sudah ada. Logo struk dan gambar QRIS masih roadmap.

### 12. Billing & Paket Habis

Halaman billing tidak boleh mengganggu transaksi selama toko masih aktif. Jika trial/subscription habis, user diarahkan ke `/paket-habis`; halaman checkout dan riwayat bayar tetap bisa diakses.

Status saat ini: `billing.expired`, `billing.checkout`, `billing.history`, payment demo, dan command harian `subscriptions:process` sudah ada.

### 13. Super-Admin Internal Stoko

Ini bukan fitur untuk pemilik toko. Super-admin dipakai tim Stoko untuk melihat kondisi SaaS: total toko, status paket, trial, expired, pembayaran, detail toko, suspend/activate, dan extend trial.

Status saat ini: panel `/admin` sudah ada dengan dashboard, daftar tenant, dan detail tenant.

---

## Paket Langganan

Bukan cuma limit slot. Paket = kombinasi fitur dan batas operasional yang mudah dipahami.

| Paket | Harga | Limit | Fitur khas |
|---|---|---|---|
| **Trial** | Gratis 14 hari | 100 barang, 2 kasir, 1 admin | Diskon, cetak struk, hutang pelanggan; tanpa multi outlet |
| **Basic** | Rp 25.000/bln | 500 barang, 2 kasir, 1 admin | Kasir + cetak struk |
| **Pro** | Rp 49.000/bln | 2.000 barang, 5 kasir, 3 admin | + Diskon dan pelanggan/hutang |
| **Premium** | Rp 99.000/bln | Tanpa batas | + Multi outlet dan fitur penuh |

Setiap fitur "premium" punya alasan jelas—bukan sekadar "slot lebih banyak".

Catatan roadmap: QRIS otomatis belum menjadi bagian paket aktif sampai integrasi gateway produksi selesai.

---

## Backend — Aturan Tidak Boleh Dilanggar

1. **Tenant isolation absolut.** Tidak ada query operasional yang lupa `tenant_id`. Test untuk ini wajib ada.
2. **DB transaction untuk sale.** Lock product, kurangi stok, simpan sale + items + movements dalam satu commit.
3. **Stok update otomatis.** Setiap sale → `-`, setiap purchase posted → `+`, setiap opname posted → `=`. Sumber tunggal: `stock_movements`.
4. **Validasi ramah.** Bahasa Indonesia di `lang/id/validation.php`. Custom messages saat perlu.
5. **Role enforcement.** Middleware `role:owner` di route owner-only. Kasir tidak bisa lihat estimasi untung. Admin tidak bisa edit paket.
6. **Subscription gate.** Trial habis → redirect ke `/paket-habis`. Halaman billing tetap bisa diakses. Sisanya: blokir.
7. **Feature flag.** Akses fitur via `PlanLimits::can($tenant, 'feature_key')`—jangan hardcode plan name.
8. **Audit trail.** Stok bergerak = `stock_movements` tercatat. Pembayaran hutang = `customer_payments` tercatat. Pembelian = `purchases` + `purchase_items` tercatat.
9. **Error message manusiawi.** "Stok Indomie tidak cukup", bukan "InsufficientStockException at line 142".
10. **Livewire tenant context persistent.** Middleware tenant/subscription/role harus tetap jalan di `/livewire/update`; kalau tidak, aksi Livewire bisa kehilangan `TenantContext`.
11. **Admin/cron lintas tenant eksplisit.** Query lintas tenant hanya boleh untuk super-admin panel atau command internal seperti `subscriptions:process`.

---

## Implementasi UI — Cara Hidupkan Desain

### Livewire

**Single-file component** sebagai default (`resources/views/components/<domain>/⚡<name>.blade.php`). PHP di atas, Blade di bawah. Reactivity built-in.

**Pakai untuk:**
- POS (search, cart, total real-time)
- Stok opname (input fisik per item)
- Customer detail (catat pembayaran)
- Modal form yang perlu validasi server

**Tidak perlu untuk:**
- Halaman statis (landing, struk thermal)
- Layout shell

**Patokan loading state:**
- `wire:loading.attr="disabled"` di tombol submit
- `wire:loading.remove` + `wire:loading` untuk swap label
- `wire:navigate` untuk transisi antar halaman (SPA-feel tanpa SPA)

### Alpine.js

Untuk interaksi yang tidak butuh round-trip server:
- Toggle modal/dropdown (`x-data`, `x-show`, `x-transition`)
- Show/hide password
- Toast queue (`$store.toast`)
- Tenant switcher dropdown
- Bottom panel collapse di POS

**Jangan double-load.** Livewire sudah bundel Alpine + plugin `navigate`. Import Alpine sendiri → konflik (`Alpine.navigate is not a function`).

### Tailwind

Utility-first. Tokens didefinisikan di `tailwind.config.js`:

```js
colors: { bg, surface, ink, muted, line, primary, warning, danger, info }
borderRadius: { sm: 10px, md: 14px, lg: 16px, xl: 20px }
boxShadow: { soft, card }
```

Class `.tap` untuk feedback tombol:
```css
.tap { transition: transform 140ms cubic-bezier(0.22, 1, 0.36, 1); }
.tap:active { transform: scale(0.97); }
```

---

## Checklist Sebelum Final

### Visual
- [ ] Bersih, tidak ramai
- [ ] Warna konsisten dengan token
- [ ] Card & tombol terasa satu sistem
- [ ] Modern tapi tetap ramah

### UX
- [ ] User baru langsung paham (tanpa tutorial)
- [ ] Alur utama selesai dalam langkah minimal
- [ ] Nyaman di HP 360px lebar
- [ ] Tombol utama ≥44px, dalam jangkauan ibu jari
- [ ] Tiap role lihat hal yang relevan untuk dia

### Multi-tenant
- [ ] Kompleksitas tenant disembunyikan dari user
- [ ] Owner & kasir dapat UI sesuai kebutuhan
- [ ] Billing tidak mengganggu transaksi
- [ ] Switcher toko muncul hanya jika user punya >1 toko

### Transaksi
- [ ] Selesai dalam ≤3 ketukan untuk skenario simple
- [ ] Total selalu terlihat tanpa scroll
- [ ] Search/scan barcode <200ms feedback
- [ ] Tidak ada popup yang menutup keranjang
- [ ] Tidak ada pindah halaman selama transaksi

### Backend
- [ ] Query tenant-scoped (test ada)
- [ ] Validasi ramah bahasa Indonesia
- [ ] Sale pakai `DB::transaction` + `lockForUpdate`
- [ ] Stok auto-update via stock_movements
- [ ] Role enforced via middleware
- [ ] Subscription gated di middleware
- [ ] Feature flag via `PlanLimits::can()`

### Motion
- [ ] Membantu, bukan dekorasi
- [ ] Cepat (≤300ms untuk modal)
- [ ] Tidak memperlambat transaksi
- [ ] Stabil di HP entry-level

---

## Prompt Singkat — Untuk AI / Vibe Coding

> Bangun UI modern, bersih, konsisten, dan sangat mudah dipahami untuk platform kasir & stok multi-toko untuk toko Madura/kelontong di Indonesia. Stack: Laravel + MySQL + Livewire + Tailwind + Alpine.js. Multi-tenant SaaS, tapi kompleksitas tenant disembunyikan—user merasa pakai aplikasi sederhana milik toko sendiri. Mobile-first dari 360px. Tombol besar (≥44px), teks body 16px, bahasa Indonesia familiar (tidak ada "tenant"/"workspace"). Halaman transaksi prioritas tertinggi: cari/scan → keranjang → total sticky → simpan, ≤3 ketukan. POS saat ini fokus pada tunai, diskon sesuai paket, struk, dan hutang pelanggan. Motion ringan dan fungsional (modal 200–280ms, tap 140ms). Hijau (#16a34a) sebagai primary. Tidak boleh ada animasi >400ms, dashboard rumit, atau istilah teknis di UI.

## Prompt Versi Tegas

> Stoko adalah aplikasi kasir & stok mobile-first untuk toko kecil Indonesia, multi-tenant SaaS. Setiap toko punya owner/admin/kasir; super-admin internal dipisah di `/admin`. Wajib: Laravel + MySQL (shared tables + `tenant_id`) + Livewire (single-file component) + Tailwind + Alpine.js (bawaan Livewire, jangan import sendiri). UI: hijau #16a34a primary, Inter 16px body, radius 10–20px, shadow soft, motion 120–300ms. Halaman: Landing publik, Onboarding ≤60 detik, Dashboard 5-second-glance, Barang card-list (bukan tabel) + import CSV, POS dengan barcode scan + diskon sesuai paket + hutang pelanggan + struk, Laporan + riwayat stok, Supplier/Pembelian, Stok Opname, Billing, Lainnya untuk fitur owner. Aturan keras: bahasa Indonesia ramah ("Email wajib diisi" bukan "validation.required"), `DB::transaction` untuk sale, `lockForUpdate` untuk produk, `PlanLimits::can()` untuk feature gate, tidak ada "tenant" di UI. Larang keras: dashboard rumit, tabel padat di mobile, animasi >400ms, popup berlebihan, istilah backend bocor ke UI, query operasional tanpa tenant scope. QRIS otomatis dan multi-payment penuh masih roadmap, jangan dijanjikan sebagai fitur aktif.

---

## Penutup

Stoko bukan aplikasi paling canggih di pasar. Itu bukan tujuannya.

Stoko **paling cepat dimengerti** pemilik toko 50 tahun yang baru lulus dari buku tulis.
Stoko **paling nyaman dipakai** kasir saat antrian panjang dan tangan kotor.
Stoko **paling tidak menakutkan** untuk toko yang belum pernah pakai aplikasi POS.
Stoko **paling rapi di belakang** untuk developer yang lanjut maintain 2 tahun lagi.

Ukuran sukses bukan rating App Store, bukan jumlah fitur, bukan keren-kerenan UI.

Ukuran suksesnya:

> Pak Madun, jam 6 pagi, buka tokonya. Dia buka Stoko di HP Android-nya. Dia tidak nelpon anak-cucu untuk tanya cara pakainya.
>
> Dia langsung jualan.

Kalau itu tercapai, Stoko berhasil.
