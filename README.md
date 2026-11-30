# skyes-whmcs-supportpin

Addon WHMCS 8 untuk **Support PIN**: PIN 6 digit yang tampil di client area dan berganti otomatis, dipakai staf support untuk memverifikasi bahwa penelepon/pengirim chat benar pemilik akun.

## Fitur

- **Panel Support PIN** di homepage client area (`clientarea.php`), dengan hitung mundur sampai PIN berganti dan reload otomatis saat PIN baru dibuat.
- **Hanya owner akun klien** yang melihat PIN. User lain yang punya akses ke akun tersebut tidak melihatnya.
- **PIN berganti otomatis** tiap X menit (default 15). Klien tidak bisa membuat atau me-reset PIN sendiri.
- **Pencarian PIN di admin**:
  - Halaman **Addons → Support PIN**: hasil berisi nama klien, perusahaan, email, status, label PIN, dan sisa waktu, dengan link ke profil klien.
  - Kotak **pencarian global admin** (hook `IntelligentSearch`).
- **Masa tenggang** (default 2 menit): PIN yang baru berganti masih bisa dicari dan ditandai "PIN sebelumnya", supaya pergantian di tengah percakapan tidak menggagalkan verifikasi.
- PIN dijamin unik di antara PIN yang sedang bisa dicari.
- Bahasa **Inggris** dan **Indonesia** (`indonesian` maupun `indonesia`).

## Kebutuhan

- WHMCS 8.x
- PHP 7.4 – 8.x

## Instalasi

1. Unduh zip rilis (atau salin folder `modules/addons/supportpin/` dari repo ini).
2. Extract di root WHMCS sehingga file berada di `modules/addons/supportpin/`.
3. Admin → **System Settings → Addon Modules** → **Activate** pada *Support PIN*. Tabel `mod_supportpin` dibuat otomatis.
4. Klik **Configure**:
   - **PIN interval (minutes)**: 1–1440, default 15.
   - **Grace period (minutes)**: harus lebih kecil dari interval, default 2.
   - **Access Control**: centang role admin yang boleh memakai halaman pencarian.

> Deaktivasi addon menghapus tabel `mod_supportpin`. PIN bersifat sementara, jadi tidak ada data penting yang hilang.

## Cara pakai

1. Klien login ke client area dan melihat PIN di panel **Support PIN**.
2. Saat menghubungi support, klien menyebutkan PIN tersebut.
3. Staf membuka **Addons → Support PIN** (atau mengetik PIN di pencarian global admin) dan memastikan klien yang muncul sesuai.

PIN hanya dibuat ulang saat owner membuka client area. PIN yang sudah lewat masa berlaku plus masa tenggang tidak akan ditemukan.

## Struktur

```
modules/addons/supportpin/
├── supportpin.php        # config, activate/deactivate, halaman admin
├── hooks.php             # panel client area, IntelligentSearch
├── lib/
│   ├── Config.php        # validasi pengaturan
│   ├── Schema.php        # tabel mod_supportpin
│   ├── PinService.php    # rotasi, keunikan, pencarian
│   ├── SearchResults.php # format hasil IntelligentSearch
│   └── Language.php      # pemilihan file bahasa
└── lang/                 # english, indonesian, indonesia
```

Dokumen desain: [PRD](docs/superpowers/specs/2026-11-30-supportpin-prd.md) · [Rencana implementasi](docs/superpowers/plans/2026-11-30-supportpin.md) · [Changelog](CHANGELOG.md)

## Pengembangan

Test memakai PHPUnit + SQLite in-memory (tanpa WHMCS). Dependensi hanya untuk pengembangan; tidak diperlukan di server WHMCS.

```bash
composer install
vendor/bin/phpunit
```

Butuh ekstensi PHP `pdo_sqlite`.

## Catatan

- Cara mengecek owner akun (`isOwner()` / `owner()`) tidak terdokumentasi resmi oleh WHMCS. Jika tidak tersedia di versi WHMCS Anda, panel disembunyikan dan dicatat sekali per sesi di Activity Log.
- Panel diuji di tema bawaan; tema custom bisa menata panel homepage berbeda.
