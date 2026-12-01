# Changelog

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/), versi mengikuti [Semantic Versioning](https://semver.org/).

## [1.0.4] - 2026-12-01

### Changed
- Lisensi diganti dari MIT ke GNU GPL v3.0 (GPL-3.0-only). Rilis sampai v1.0.3 tetap berlisensi MIT.

## [1.0.3] - 2026-12-01

### Changed
- Author addon di WHMCS menjadi "Aneryan".
- Dokumentasi menyatakan dukungan WHMCS 8 dan 9.
- Lisensi MIT; file `LICENSE` ikut di dalam zip addon.

## [1.0.2] - 2026-11-30

### Fixed
- Bahasa Indonesia tidak terpakai di WHMCS yang menamai bahasanya `indonesia` (bukan `indonesian`). Ditambah file bahasa `lang/indonesia.php`.

## [1.0.1] - 2026-11-30

### Fixed
- Panel Support PIN tampil dalam bahasa Inggris walau client area berbahasa Indonesia. Bahasa kini diambil dari bahasa aktif WHMCS, lalu session, bahasa user, bahasa akun klien, dan default sistem. Pencarian global admin memakai bahasa admin.

## [1.0.0] - 2026-11-30

### Added
- Addon WHMCS 8 "Support PIN".
- PIN 6 digit tampil di panel homepage client area, hanya untuk owner akun klien, dengan hitung mundur dan reload otomatis saat PIN berganti.
- PIN berganti otomatis tiap X menit (default 15), dibuat ulang saat klien membuka client area. Klien tidak bisa membuat PIN sendiri.
- Halaman admin "Cari Support PIN" (Addons → Support PIN): nama klien, perusahaan, email, status, label PIN, dan sisa waktu.
- Pencarian PIN dari kotak pencarian global admin (hook `IntelligentSearch`).
- Masa tenggang (default 2 menit): PIN yang baru berganti masih bisa dicari, ditandai "PIN sebelumnya".
- Pengaturan interval dan masa tenggang dengan validasi; nilai tidak valid kembali ke default disertai peringatan.
- Bahasa Inggris dan Indonesia.
- Tabel `mod_supportpin` dibuat saat aktivasi dan dihapus saat deaktivasi.
