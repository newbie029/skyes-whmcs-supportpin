# skyes-whmcs-supportpin

A WHMCS 8 / 9 addon that gives every client account a **Support PIN**: a 6-digit code shown in the client area that rotates automatically. Support staff ask for the PIN to verify that the person calling or chatting really owns the account.

## Features

- **Support PIN panel** on the client area homepage (`clientarea.php`), with a countdown to the next rotation and an automatic reload when a new PIN is issued.
- **Account owner only.** Other users with access to the client account do not see the PIN.
- **Automatic rotation** every X minutes (default 15). Clients cannot create or reset their own PIN.
- **Admin PIN search**:
  - **Addons → Support PIN** page: shows client name, company, email, status, PIN label and remaining time, linked to the client profile.
  - The admin **global search** box (`IntelligentSearch` hook).
- **Grace period** (default 2 minutes): a PIN that has just rotated is still searchable and labelled "Previous PIN", so a rotation mid-conversation does not break verification.
- PINs are unique among all currently searchable PINs.
- **English** and **Indonesian** translations (`indonesian` and `indonesia` language names).

## Requirements

- WHMCS 8.x or 9.x (running in production on WHMCS 9)
- PHP 7.4 – 8.x (whatever your WHMCS version supports)

## Installation

1. Download the release zip (or copy `modules/addons/supportpin/` from this repository).
2. Extract it into your WHMCS root so the files end up in `modules/addons/supportpin/`.
3. Admin → **System Settings → Addon Modules** → **Activate** *Support PIN*. The `mod_supportpin` table is created automatically.
4. Click **Configure**:
   - **PIN interval (minutes)**: 1–1440, default 15.
   - **Grace period (minutes)**: must be shorter than the interval, default 2.
   - **Access Control**: tick the admin roles allowed to use the search page.

> Deactivating the addon drops the `mod_supportpin` table. PINs are temporary, so no important data is lost.

## Usage

1. The client logs in and sees their PIN in the **Support PIN** panel.
2. When contacting support, the client reads the PIN to the staff member.
3. Staff open **Addons → Support PIN** (or type the PIN into the admin global search) and confirm the client shown matches.

A new PIN is only generated when the owner opens the client area. A PIN past its expiry plus the grace period is never found.

## Structure

```
modules/addons/supportpin/
├── supportpin.php        # config, activate/deactivate, admin page
├── hooks.php             # client area panel, IntelligentSearch
├── lib/
│   ├── Config.php        # settings validation
│   ├── Schema.php        # mod_supportpin table
│   ├── PinService.php    # rotation, uniqueness, search
│   ├── SearchResults.php # IntelligentSearch result format
│   └── Language.php      # language file selection
└── lang/                 # english, indonesian, indonesia
```

Design docs (Indonesian): [PRD](docs/superpowers/specs/2026-11-30-supportpin-prd.md) · [Implementation plan](docs/superpowers/plans/2026-11-30-supportpin.md) · [Changelog](CHANGELOG.md)

## Development

Tests use PHPUnit with in-memory SQLite and do not need WHMCS. Dependencies are for development only; they are not needed on the WHMCS server.

```bash
composer install
vendor/bin/phpunit
```

Requires the PHP `pdo_sqlite` extension.

## Notes

- WHMCS does not officially document how to check the account owner (`isOwner()` / `owner()`). It works on WHMCS 9; if neither is available in your WHMCS version, the panel is hidden and a message is written once per session to the Activity Log.
- The panel was tested with a stock theme; custom themes may lay out homepage panels differently.

## Author

Aneryan

## License

Copyright (C) 2026 Aneryan

This program is free software: you can redistribute it and/or modify it under the terms of the [GNU General Public License version 3](LICENSE) as published by the Free Software Foundation.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

Releases up to and including v1.0.3 were published under the MIT License.
