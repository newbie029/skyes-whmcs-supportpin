# PRD — WHMCS Addon "Support PIN"

Tanggal: 2026-11-30
Status: Draft final, menunggu persetujuan

## 1. Latar belakang dan tujuan

Staf support perlu memastikan bahwa orang yang menghubungi mereka (telepon, live chat, dsb.) benar pemilik akun WHMCS. Addon ini memberi setiap klien sebuah **Support PIN** yang tampil di client area dan **berganti otomatis** tiap interval tertentu. Klien membacakan PIN ke staf; staf mencari PIN itu di admin area dan melihat klien mana pemiliknya.

Karena PIN berganti secara berkala, PIN yang bocor (misalnya terlihat di screenshot lama) cepat tidak berguna.

## 2. Goals

1. Klien yang login melihat Support PIN aktif beserta hitung mundur sampai PIN berganti, di homepage client area (`clientarea.php`).
2. PIN berganti otomatis tiap **X menit** (bisa dikonfigurasi, default **15**).
3. Admin dapat mencari klien berdasarkan PIN dengan cepat, tanpa peduli jumlah klien.
4. PIN yang baru saja berganti masih bisa dicari dalam masa tenggang singkat, agar pergantian di tengah percakapan tidak menggagalkan verifikasi.

## 3. Non-goals

- Klien membuat atau me-reset PIN sendiri (sengaja tidak ada).
- Log/riwayat pencarian PIN atau audit trail.
- Pengiriman PIN via email/SMS.
- Integrasi ke tiket (mis. kolom PIN di form tiket).
- Endpoint API eksternal.
- Menampilkan PIN klien di halaman profil klien sisi admin.

## 4. Anti-goals (gagal walau "jalan")

- PIN bisa dilihat tanpa login.
- Pencarian admin melambat seiring jumlah klien (scan seluruh klien).
- Dua klien memiliki PIN yang sama-sama bisa dicari pada saat bersamaan.
- Klien membacakan PIN lama dari tab yang dibiarkan terbuka dan PIN itu sudah tidak dikenali tanpa masa tenggang.

## 5. Constraints dan asumsi

- Target: **WHMCS 8.x**, PHP sesuai versi yang didukung WHMCS 8 (7.4–8.x).
- Akses database memakai **Capsule** (`WHMCS\Database\Capsule`), bukan query mentah.
- Struktur addon standar WHMCS: `modules/addons/supportpin/`.
- Tema client area: **Six** dan **Twenty-One**. Tema custom (mis. Lagom) dapat menaruh/menata panel homepage berbeda — di luar jaminan.
- Satu sumber waktu: **PHP `time()`** (Unix timestamp). Kolom waktu disimpan sebagai `INT` Unix timestamp, tidak memakai `NOW()` MySQL, untuk menghindari selisih zona waktu antara PHP dan MySQL.

## 6. Approaches yang dipertimbangkan

| | Cara | Kelebihan | Kekurangan |
|---|---|---|---|
| **A (dipilih)** | PIN disimpan di tabel, dibuat ulang secara *lazy* saat klien membuka client area dan PIN sudah kedaluwarsa | Pencarian admin satu query terindeks; tidak bergantung cron; keunikan PIN bisa dijamin | Perlu satu tabel tambahan |
| B | PIN diturunkan dari rumus TOTP (`HMAC(secret, waktu/interval)`), tidak disimpan | Tanpa penyimpanan PIN | Pencarian harus menghitung PIN semua klien (O(n)); tabrakan PIN tak terkendali |
| C | Cron membuat ulang PIN semua klien | Sederhana secara konsep | Beban besar untuk klien yang tidak aktif; presisi interval terikat jadwal cron (umumnya 5 menit) |

Pengguna memilih **A**.

## 7. Spesifikasi fungsional

### 7.1 Konfigurasi addon (`supportpin_config`)

| Field | Tipe | Default | Validasi |
|---|---|---|---|
| Interval pergantian PIN (menit) | text/angka | 15 | integer, ≥ 1, ≤ 1440 |
| Masa tenggang PIN lama (menit) | text/angka | 2 | integer, ≥ 0, **< interval** |

Nilai tidak valid → pakai default dan tampilkan peringatan di halaman addon admin.

Perubahan interval **tidak** mengubah `expires_at` PIN yang sudah ada; interval baru berlaku saat pergantian berikutnya.

Hak akses halaman admin memakai fitur *Access Control* bawaan addon WHMCS (per role admin).

### 7.2 Data model

Tabel `mod_supportpin` (dibuat di `supportpin_activate`):

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | INT PK auto increment | |
| `client_id` | INT, UNIQUE | relasi ke `tblclients.id` |
| `pin` | CHAR(6) | PIN saat ini, diindeks |
| `expires_at` | INT | Unix timestamp kedaluwarsa PIN saat ini |
| `prev_pin` | CHAR(6) NULL | PIN sebelumnya, diindeks |
| `prev_expires_at` | INT NULL | `expires_at` milik PIN sebelumnya |

Waktu disimpan **mentah** (tanpa masa tenggang); masa tenggang diterapkan saat query.

`supportpin_deactivate` menghapus tabel (PIN bersifat sementara, tidak ada data yang perlu dipertahankan).

### 7.3 Pembuatan dan pergantian PIN

- Format: **6 digit angka**, dari `random_int(0, 999999)` dan di-*zero-pad* (contoh `004217`).
- Dipicu saat klien yang login membuka homepage client area:
  - Belum punya baris → buat PIN baru, `expires_at = time() + interval*60`.
  - `expires_at <= time()` → pindahkan `pin/expires_at` ke `prev_pin/prev_expires_at`, buat PIN baru.
  - Masih berlaku → tampilkan apa adanya.
- **Keunikan:** PIN baru tidak boleh sama dengan PIN lain yang **bisa dicari** saat itu, yaitu himpunan yang sama dengan aturan pencarian di 7.5. Coba ulang maksimal 10 kali; jika tetap tabrakan, lempar error dan log ke Activity Log WHMCS (ini log error sistem, bukan log pencarian).
- **Konkurensi:** dua tab yang memicu pergantian bersamaan tidak boleh menghasilkan dua PIN. Update dilakukan secara kondisional (`UPDATE ... WHERE client_id = ? AND expires_at = <nilai lama>`); jika 0 baris terpengaruh, baca ulang baris dan pakai PIN yang sudah dibuat proses lain.
- Klien yang tidak membuka client area tidak mendapat PIN baru — tidak masalah, karena ia butuh membuka client area untuk mengetahui PIN-nya.

### 7.4 Tampilan klien

- **Hanya owner akun** yang melihat PIN. WHMCS 8 memisahkan *User* dan *Client*; user lain yang punya akses ke akun klien tidak melihat panel, dan PIN tidak dibuat/diputar untuk mereka. Cek dilakukan dengan membandingkan user yang sedang login dengan owner klien (mis. `Client::owner()` vs user aktif dari `WHMCS\Authentication\CurrentUser`) — **builder wajib memverifikasi API ini di versi target**.
- PIN melekat pada **akun klien**, bukan pada user. Satu user bisa memiliki beberapa akun klien (fitur *Switch Account*); panel menampilkan PIN akun yang sedang aktif bila user tersebut owner-nya. Layanan yang dibeli user non-owner saat aktif di akun orang lain tercatat di akun itu (owner-nya yang memegang PIN). Bila user ingin layanan atas namanya sendiri, ia membuat/memakai akun klien miliknya sendiri dan otomatis mendapat PIN di akun tersebut.
- Hook `ClientAreaHomepagePanels` menambahkan panel "Support PIN" di homepage `clientarea.php`.
- Isi panel:
  - PIN dalam huruf besar/monospace.
  - Hitung mundur `mm:ss` sampai PIN berganti (JavaScript, dari `expires_at - time()` yang dirender server).
  - Teks singkat: "Sebutkan PIN ini saat menghubungi tim support."
- Saat hitung mundur mencapai 0 → `location.reload()` sehingga PIN baru dibuat dan tampil. Tidak perlu endpoint AJAX.
- Teks memakai file bahasa addon (`lang/english.php`, `lang/indonesian.php`).
- Klien tidak punya tombol untuk mengganti PIN.

### 7.5 Pencarian admin

Aturan pencocokan (satu sumber kebenaran, dipakai juga oleh pengecekan keunikan):

```
(pin = :q      AND expires_at      + grace*60 > :now)
OR
(prev_pin = :q AND prev_expires_at + grace*60 > :now)
```

Label hasil:
- **"PIN aktif"** — cocok di `pin` dan `expires_at > now`.
- **"PIN sebelumnya (masa tenggang)"** — cocok di `pin` dengan `expires_at <= now` (klien belum membuka client area lagi), atau cocok di `prev_pin`.

Dua jalur pencarian:

1. **Halaman addon** (`supportpin_output`, menu Addons → Support PIN) — jalur utama yang dijamin.
   - Form satu input PIN (hanya menerima 6 digit; input lain ditolak dengan pesan validasi).
   - Hasil: nama klien, perusahaan, email, status klien, label PIN, sisa waktu, link ke `clientssummary.php?userid=<id>`.
   - Tidak ditemukan → pesan "PIN tidak ditemukan atau sudah kedaluwarsa".
2. **Pencarian global admin** via hook `IntelligentSearch` — jika input berupa 6 digit, tampilkan hasil yang sama dengan link ke klien. **Builder wajib memverifikasi signature dan format return hook ini di dokumentasi WHMCS versi target**; jika tidak tersedia, jalur 1 sudah cukup.

## 8. Struktur file (usulan)

```
modules/addons/supportpin/
├── supportpin.php        # config, activate, deactivate, output (halaman admin)
├── hooks.php             # ClientAreaHomepagePanels, IntelligentSearch
├── lib/PinService.php    # get-or-rotate, generate unik, search
└── lang/
    ├── english.php
    └── indonesian.php
```

## 9. Kriteria penerimaan

1. Aktivasi addon membuat tabel `mod_supportpin`; deaktivasi menghapusnya.
2. Klien login melihat panel PIN 6 digit dengan hitung mundur di homepage client area.
3. Setelah interval lewat, membuka/me-reload client area menampilkan PIN baru; panel me-reload sendiri saat hitung mundur habis.
4. Mengubah interval di konfigurasi berlaku untuk pergantian berikutnya.
5. Admin memasukkan PIN aktif → klien yang benar muncul dengan label "PIN aktif".
6. Admin memasukkan PIN yang baru berganti (dalam masa tenggang) → klien muncul dengan label "PIN sebelumnya".
7. PIN di luar masa tenggang → tidak ditemukan.
8. Dua tab yang reload bersamaan saat PIN kedaluwarsa menghasilkan satu PIN yang sama.
9. Tidak ada dua klien dengan PIN yang sama-sama bisa dicari.
10. Halaman pencarian hanya dapat diakses role admin yang diberi izin di Access Control addon.
11. User non-owner yang login ke akun klien tidak melihat panel PIN.

## 10. Keputusan pengguna

1. **Siapa yang melihat PIN?** Hanya owner akun klien. User lain dengan akses ke akun tersebut tidak melihat PIN (lihat 7.4).

## 11. Keputusan yang diambil builder/penulis (bisa dikoreksi)

- PIN 6 digit angka, tidak bisa dikonfigurasi.
- Masa tenggang default 2 menit, bisa dikonfigurasi.
- Panel di homepage client area saja, bukan di semua halaman.
- Waktu berbasis Unix timestamp dari PHP.
- Tabel dihapus saat addon dinonaktifkan.
- Reload halaman saat hitung mundur habis (tanpa AJAX).
