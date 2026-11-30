# Support PIN Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Addon WHMCS 8 yang menampilkan Support PIN berotasi (default 15 menit) ke owner akun klien di homepage client area, dan memungkinkan admin mencari klien berdasarkan PIN.

**Architecture:** Logika inti (rotasi lazy, keunikan, pencarian dengan masa tenggang, validasi konfigurasi) ada di kelas PHP murni yang menerima `Illuminate\Database\ConnectionInterface` dan waktu `int $now`, sehingga bisa diuji dengan PHPUnit + SQLite in-memory di luar WHMCS. File addon WHMCS (`supportpin.php`, `hooks.php`) hanya lem tipis yang memanggil kelas tersebut dengan `Capsule::connection()` dan `time()`.

**Tech Stack:** PHP 7.4–8.x, WHMCS 8.x addon API, Capsule (Illuminate Database), PHPUnit 9 + `illuminate/database` + SQLite (dev only).

**Spec:** `docs/superpowers/specs/2026-11-30-supportpin-prd.md`

## Global Constraints

- Target WHMCS 8.x; PHP 7.4–8.x (hindari sintaks PHP 8-only: no `match`, no constructor promotion, no union types).
- Akses DB lewat Capsule/Illuminate query builder; tidak ada query SQL mentah.
- Waktu: Unix timestamp `int` dari PHP `time()`; tidak pernah `NOW()` MySQL.
- PIN: 6 digit angka, string zero-padded, disimpan `CHAR(6)`.
- Interval default 15 (integer 1–1440); grace default 2 (integer ≥ 0 dan < interval). Nilai tidak valid → default + peringatan di halaman admin.
- Aturan pencarian = aturan keunikan: `(pin=q AND expires_at+grace*60>now) OR (prev_pin=q AND prev_expires_at+grace*60>now)`.
- Hanya owner akun klien yang melihat/memicu PIN.
- Tidak ada log pencarian; tidak ada tombol reset PIN untuk klien.
- Namespace kelas: `SupportPin\`. Tanpa autoloader composer di produksi: file addon `require_once` file `lib/`.
- Folder belum repo git: langkah commit dihilangkan; jangan `git init` kecuali pengguna meminta.

## Review Focus

1. PIN berawalan nol (`004217`) harus tetap 6 karakter saat disimpan, ditampilkan, dan dicari — Task 2.
2. Input admin dengan spasi/tanda (`" 123 456 "`, `123-456`) dinormalisasi ke 6 digit; input 5 atau 7 digit ditolak — Task 2.
3. Baris PIN yang kedaluwarsa jauh di masa lalu (klien tak pernah kembali) tidak boleh ditemukan setelah masa tenggang — Task 3.
4. Klien yang sudah dihapus dari `tblclients` tidak boleh membuat pencarian error atau muncul di hasil — Task 3.
5. Grace ≥ interval atau interval non-angka di konfigurasi → kembali ke default dengan peringatan, bukan PIN yang tak pernah kedaluwarsa — Task 1.

---

## File Structure

```
composer.json                                  # dev only: phpunit, illuminate/database
phpunit.xml
tests/bootstrap.php                            # Capsule SQLite in-memory + tabel tblclients minimal
tests/ConfigTest.php
tests/PinServiceTest.php
tests/SchemaTest.php
modules/addons/supportpin/
├── supportpin.php        # supportpin_config/_activate/_deactivate/_output
├── hooks.php             # ClientAreaHomepagePanels, IntelligentSearch
├── lib/Config.php        # validasi setting addon
├── lib/Schema.php        # create/drop tabel mod_supportpin
├── lib/PinService.php    # normalize, getOrRotate, search
└── lang/english.php, lang/indonesian.php
```

---

### Task 1: Tooling test + Config

**Files:**
- Create: `composer.json`, `phpunit.xml`, `tests/bootstrap.php`, `modules/addons/supportpin/lib/Config.php`
- Test: `tests/ConfigTest.php`

**Interfaces:**
- Produces: `SupportPin\Config::fromAddonVars(array $vars): SupportPin\Config` dengan properti publik `int $interval`, `int $grace`, `array $warnings` (string[]). Kunci setting: `interval_minutes`, `grace_minutes`.
- Produces: `tests/bootstrap.php` mendefinisikan fungsi `test_db(): Illuminate\Database\Connection` yang mengembalikan koneksi SQLite `:memory:` baru dengan tabel `tblclients` (`id`, `firstname`, `lastname`, `companyname`, `email`, `status`).

- [ ] **Step 1: Setup dev tooling**

`composer.json` require-dev: `phpunit/phpunit:^9.6`, `illuminate/database:^8.0` (rentang yang mendukung PHP 7.4), autoload-dev PSR-4 `SupportPin\\` → `modules/addons/supportpin/lib/`. `phpunit.xml` bootstrap `tests/bootstrap.php`, suite `tests/`. Jalankan `composer install`.

- [ ] **Step 2: Write failing tests**

```php
public function test_defaults_when_empty(): void {
    $c = Config::fromAddonVars([]);
    $this->assertSame(15, $c->interval);
    $this->assertSame(2, $c->grace);
    $this->assertSame([], $c->warnings);
}
public function test_valid_values(): void {
    $c = Config::fromAddonVars(['interval_minutes' => '30', 'grace_minutes' => '5']);
    $this->assertSame([30, 5, []], [$c->interval, $c->grace, $c->warnings]);
}
/** @dataProvider badInterval */
public function test_bad_interval_falls_back($v): void {
    $c = Config::fromAddonVars(['interval_minutes' => $v]);
    $this->assertSame(15, $c->interval);
    $this->assertCount(1, $c->warnings);
}
public function badInterval(): array { return [['0'], ['1441'], ['abc'], ['-5'], ['2.5']]; }
public function test_grace_not_less_than_interval_falls_back(): void {
    $c = Config::fromAddonVars(['interval_minutes' => '5', 'grace_minutes' => '5']);
    $this->assertSame([5, 2], [$c->interval, $c->grace]);
    $this->assertCount(1, $c->warnings);
}
public function test_grace_zero_allowed(): void {
    $this->assertSame(0, Config::fromAddonVars(['grace_minutes' => '0'])->grace);
}
```

Catatan: jika interval valid < 3 dan grace default 2 ≥ interval, grace jatuh ke `max(0, interval-1)` dengan peringatan.

- [ ] **Step 3: Run** `vendor/bin/phpunit tests/ConfigTest.php` → FAIL (class not found).
- [ ] **Step 4: Implement `Config::fromAddonVars`** di `lib/Config.php`. Validasi integer pakai `ctype_digit` setelah `trim`. Teks peringatan dalam bahasa Inggris (string literal; tampil hanya di admin).
- [ ] **Step 5: Run** → PASS.

---

### Task 2: Schema + normalisasi + rotasi PIN

**Files:**
- Create: `modules/addons/supportpin/lib/Schema.php`, `modules/addons/supportpin/lib/PinService.php`
- Test: `tests/SchemaTest.php`, `tests/PinServiceTest.php`

**Interfaces:**
- Consumes: `test_db()` (Task 1).
- Produces: `SupportPin\Schema::create(Illuminate\Database\ConnectionInterface $db): void` (idempotent), `Schema::drop($db): void`. Tabel `mod_supportpin`: `id` increments, `client_id` unsigned int unique, `pin` char(6) index, `expires_at` unsigned int, `prev_pin` char(6) nullable index, `prev_expires_at` unsigned int nullable.
- Produces: `SupportPin\PinService::__construct(ConnectionInterface $db, Config $config, ?callable $rng = null)` — `$rng(): int` default `fn() => random_int(0, 999999)`.
- Produces: `PinService::normalize(string $input): ?string` (static) — hapus semua non-digit, kembalikan string 6 digit atau `null`.
- Produces: `PinService::getOrRotate(int $clientId, int $now): array` → `['pin' => string, 'expires_at' => int]`.

- [ ] **Step 1: Write failing tests**

```php
// SchemaTest
public function test_create_is_idempotent_and_drop_removes(): void {
    $db = test_db(); Schema::create($db); Schema::create($db);
    $this->assertTrue($db->getSchemaBuilder()->hasTable('mod_supportpin'));
    Schema::drop($db);
    $this->assertFalse($db->getSchemaBuilder()->hasTable('mod_supportpin'));
}

// PinServiceTest (setUp: $db = test_db(); Schema::create($db); $cfg = Config::fromAddonVars([]);)
public function test_normalize(): void {
    $this->assertSame('123456', PinService::normalize(' 123 456 '));
    $this->assertSame('123456', PinService::normalize('123-456'));
    $this->assertSame('004217', PinService::normalize('004217'));
    $this->assertNull(PinService::normalize('12345'));
    $this->assertNull(PinService::normalize('1234567'));
    $this->assertNull(PinService::normalize(''));
}
public function test_first_call_creates_pin(): void {
    $s = new PinService($this->db, $this->cfg, fn() => 4217);
    $r = $s->getOrRotate(1, 1000);
    $this->assertSame(['pin' => '004217', 'expires_at' => 1000 + 900], $r);
}
public function test_same_pin_before_expiry(): void {
    $s = $this->svc([111111, 222222]);
    $a = $s->getOrRotate(1, 1000);
    $this->assertSame($a, $s->getOrRotate(1, 1899));
}
public function test_rotates_at_expiry_and_keeps_previous(): void {
    $s = $this->svc([111111, 222222]);
    $s->getOrRotate(1, 1000);
    $this->assertSame(['pin' => '222222', 'expires_at' => 1900 + 900], $s->getOrRotate(1, 1900));
    $row = $this->db->table('mod_supportpin')->where('client_id', 1)->first();
    $this->assertSame(['111111', 1900], [$row->prev_pin, (int) $row->prev_expires_at]);
}
public function test_interval_change_does_not_touch_existing_expiry(): void {
    $this->svc([111111])->getOrRotate(1, 1000);
    $s30 = new PinService($this->db, Config::fromAddonVars(['interval_minutes' => '30']), fn() => 222222);
    $this->assertSame(1900, $s30->getOrRotate(1, 1500)['expires_at']);
    $this->assertSame(1900 + 1800, $s30->getOrRotate(1, 1900)['expires_at']);
}
public function test_skips_pin_searchable_by_other_client(): void {
    $s = $this->svc([111111, 111111, 333333]);
    $s->getOrRotate(1, 1000);
    $this->assertSame('333333', $s->getOrRotate(2, 1000)['pin']);
}
public function test_reuses_pin_once_out_of_grace(): void {
    $s = $this->svc([111111, 111111]);
    $s->getOrRotate(1, 1000);                       // expires 1900, grace until 2020
    $this->assertSame('111111', $s->getOrRotate(2, 2020)['pin']);
}
public function test_throws_after_10_collisions(): void {
    $s = $this->svc(array_fill(0, 11, 111111));
    $s->getOrRotate(1, 1000);
    $this->expectException(\RuntimeException::class);
    $s->getOrRotate(2, 1000);
}
public function test_concurrent_rotation_returns_winner_pin(): void {
    $this->svc([111111])->getOrRotate(1, 1000);
    $other = $this->svc([222222]);
    $calls = 0;
    $s = new PinService($this->db, $this->cfg, function () use (&$calls, $other) {
        if ($calls++ === 0) { $other->getOrRotate(1, 1900); }   // competitor rotates first
        return 999999;
    });
    $this->assertSame('222222', $s->getOrRotate(1, 1900)['pin']);
}
// helper: svc(array $seq) → PinService dengan rng yang mengembalikan elemen $seq berurutan
```

- [ ] **Step 2: Run** `vendor/bin/phpunit` → FAIL.
- [ ] **Step 3: Implement `Schema`** dengan `$db->getSchemaBuilder()`; `create` cek `hasTable` dulu.
- [ ] **Step 4: Implement `PinService::normalize` dan `getOrRotate`.**
  - Keunikan: kandidat ditolak jika `isSearchable($candidate, $now)` (private, query sama persis dengan aturan pencarian di Global Constraints). Maks 10 percobaan → `RuntimeException('Unable to generate unique Support PIN')`.
  - Insert pertama: jika insert gagal karena unique `client_id` (balapan), baca ulang baris.
  - Rotasi: `update(['prev_pin'=>old pin,'prev_expires_at'=>old expires,'pin'=>new,'expires_at'=>now+interval*60])` dengan `where client_id=? and expires_at=<old>`; jika 0 baris terpengaruh → baca ulang dan kembalikan PIN baris itu.
  - PIN selalu `str_pad((string)$n, 6, '0', STR_PAD_LEFT)`.
- [ ] **Step 5: Run** → PASS.

---

### Task 3: Pencarian

**Files:**
- Modify: `modules/addons/supportpin/lib/PinService.php`
- Test: `tests/PinServiceTest.php`

**Interfaces:**
- Produces: `PinService::search(string $pin, int $now): array` — list baris `['client_id'=>int,'firstname'=>string,'lastname'=>string,'companyname'=>string,'email'=>string,'status'=>string,'label'=>'active'|'previous','expires_at'=>int]`. `$pin` diasumsikan sudah dinormalisasi. `expires_at` = waktu kedaluwarsa PIN yang cocok.

- [ ] **Step 1: Write failing tests** (setUp menambah `tblclients` id 1 dan 2)

```php
public function test_active_match(): void {
    $this->svc([111111])->getOrRotate(1, 1000);
    $r = $this->svc([])->search('111111', 1500);
    $this->assertSame([1, 'active', 1900], [$r[0]['client_id'], $r[0]['label'], $r[0]['expires_at']]);
}
public function test_expired_unrotated_pin_is_previous_within_grace(): void {
    $this->svc([111111])->getOrRotate(1, 1000);
    $this->assertSame('previous', $this->svc([])->search('111111', 2019)[0]['label']);
    $this->assertSame([], $this->svc([])->search('111111', 2020));
}
public function test_prev_pin_match_within_grace(): void {
    $s = $this->svc([111111, 222222]);
    $s->getOrRotate(1, 1000); $s->getOrRotate(1, 1900);
    $this->assertSame('previous', $s->search('111111', 2000)[0]['label']);
    $this->assertSame([], $s->search('111111', 2020));
    $this->assertSame('active', $s->search('222222', 2000)[0]['label']);
}
public function test_long_stale_pin_not_found(): void {
    $this->svc([111111])->getOrRotate(1, 1000);
    $this->assertSame([], $this->svc([])->search('111111', 1000 + 86400));
}
public function test_deleted_client_excluded(): void {
    $this->svc([111111])->getOrRotate(1, 1000);
    $this->db->table('tblclients')->where('id', 1)->delete();
    $this->assertSame([], $this->svc([])->search('111111', 1500));
}
public function test_leading_zero_pin_found(): void {
    $this->svc([4217])->getOrRotate(1, 1000);
    $this->assertCount(1, $this->svc([])->search('004217', 1500));
}
```

- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement `search`** — inner join `tblclients` on `tblclients.id = mod_supportpin.client_id`, WHERE sesuai aturan pencarian; label `active` hanya jika cocok di `pin` dan `expires_at > now`.
- [ ] **Step 4: Run** → PASS.

---

### Task 4: File addon + halaman admin

**Files:**
- Create: `modules/addons/supportpin/supportpin.php`, `modules/addons/supportpin/lang/english.php`, `modules/addons/supportpin/lang/indonesian.php`

**Interfaces:**
- Consumes: `Config::fromAddonVars`, `Schema::create/drop`, `PinService::normalize/search`.
- Produces: `supportpin_config(): array`, `supportpin_activate(): array`, `supportpin_deactivate(): array`, `supportpin_output(array $vars): void`. Kunci bahasa `$_ADDONLANG`: `panel_title`, `panel_hint`, `panel_changes_in`, `search_title`, `search_button`, `search_invalid`, `search_not_found`, `label_active`, `label_previous`, `col_client`, `col_company`, `col_email`, `col_status`, `col_remaining`.

- [ ] **Step 1: Implement `supportpin_config`** — `name` "Support PIN", `version` "1.0.0", `author`, `language` "english", fields `interval_minutes` (text, default 15, description) dan `grace_minutes` (text, default 2).
- [ ] **Step 2: Implement activate/deactivate** — panggil `Schema::create/drop(Capsule::connection())`, kembalikan `['status'=>'success'|'error','description'=>...]`; tangkap exception jadi status error.
- [ ] **Step 3: Implement `supportpin_output`** — tampilkan `$config->warnings`; form GET (`module=supportpin`, field `pin`); jika `pin` ada: `normalize` → null tampilkan `search_invalid`, selain itu `search`; tabel hasil: nama (link `clientssummary.php?userid={id}`), perusahaan, email, status, label, sisa waktu `max(0, expires_at + grace*60 - time())` detik dalam `mm:ss`. Semua output di-escape `htmlspecialchars`.
- [ ] **Step 4: Lint** `php -l` untuk tiap file → "No syntax errors detected". Jalankan `vendor/bin/phpunit` → tetap PASS.

---

### Task 5: Hooks client area + intelligent search

**Files:**
- Create: `modules/addons/supportpin/hooks.php`

**Interfaces:**
- Consumes: `Config`, `PinService::getOrRotate/normalize/search`. Setting addon dibaca dari `tbladdonmodules` (`module='supportpin'`).

- [ ] **Step 1: Verifikasi API WHMCS di dokumentasi versi target** — (a) hook `ClientAreaHomepagePanels` dan cara ambil klien aktif (`Menu::context('client')`); (b) cara cek owner: user login saat ini vs owner klien (`$client->owner()` / `\WHMCS\Authentication\CurrentUser`); (c) signature dan format return hook `IntelligentSearch`. Catat temuan sebagai komentar satu baris di `hooks.php`. Jika (c) tidak tersedia, lewati Step 4.
- [ ] **Step 2: Implement panel** — jika tidak ada klien atau user bukan owner → return tanpa panel (dan tanpa memanggil `getOrRotate`). Selain itu tambah panel `supportpin` (label `panel_title`, ikon `fa-key`) berisi PIN monospace besar, `panel_hint`, dan countdown `mm:ss` dari `expires_at - time()`; JS inline: saat 0 → `location.reload()`. Bungkus dalam try/catch: error → tanpa panel + `logActivity`.
- [ ] **Step 3: Lint** `php -l modules/addons/supportpin/hooks.php`.
- [ ] **Step 4: Implement `IntelligentSearch`** — hanya bila `normalize(searchTerm)` tidak null; hasil berisi nama klien + label + link `clientssummary.php?userid={id}`, format sesuai temuan Step 1.

---

### Task 6: Uji manual di WHMCS staging

- [ ] **Step 1:** Salin `modules/addons/supportpin/` ke instalasi WHMCS 8 staging; aktifkan addon, beri akses role admin.
- [ ] **Step 2:** Jalankan kriteria penerimaan PRD §9 nomor 1–11 satu per satu (pakai interval 1 menit, grace 0–1 menit untuk mempercepat); catat hasil tiap nomor.
- [ ] **Step 3:** Cek tema Six dan Twenty-One; catat bila tema lain dipakai.
