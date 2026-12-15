<div align="center">

# STO Alat Berat Wilayah 1

**Turn STO PDFs into a searchable ledger.** Upload Sales Transport Order documents, let the app read every order inside them, and get monthly recaps, profit per equipment group, and Excel reports for the Heavy Equipment team, Region 1, of PT Petrokopindo Cipta Selaras.

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![Tests](https://img.shields.io/badge/tests-66%20passing-6C9A3B?logo=php&logoColor=white)

</div>

---

## Overview

Heavy equipment handling jobs (loading, unloading, bagging, moving stock between warehouses) are billed through **Sales Transport Orders (STO)**. The team used to copy every order from the PDF documents into a monthly "POSTO" spreadsheet by hand.

This app follows the same spreadsheet logic but does the typing for you:

```text
Upload STO PDFs ─► Parse every order ─► Preview and check ─► Save
                                                              │
     Monthly report, recap, Excel ◄── Fill in HPP, SOJ, MMJ ◄─┘
```

## Screenshots

| Dashboard | STO list |
| :---: | :---: |
| ![Dashboard](docs/screenshots/dashboard.jpg) | ![STO list](docs/screenshots/sto-list.jpg) |

<sub>All data in the screenshots is fictitious.</sub>

## Features

**PDF import**
- Upload up to 20 STO PDFs at once (10 MB each); each file can contain many orders.
- Extracts STO number, date, origin and destination, delivery terms, reference, PO notes, items, quantities, rates, and totals.
- Guesses the activity type from keywords in the document; the importer confirms it in a preview before saving.
- Reports pages that could not be read, and keeps the source PDF page for every order.

**STO ledger**
- Search and filter by text, activity, equipment group, date range, and completeness.
- Fill in HPP (cost of goods), SOJ (finish status), and MMJ for one STO or many at once with *Lengkapi cepat* (quick fill).
- Profit is calculated automatically: **profit = total − HPP**.
- Change log for every STO (who changed what, and when).
- Export to Excel.

**Reports**
- Dashboard with total STOs, billed amount, tonnage, incomplete entries, tonnage per month, and the latest imports.
- Recap per month and per activity, with profit.
- Monthly report per equipment group, matching the blocks of the original spreadsheet, ready to print or download as Excel.

**Master data and users**
- Activities (with matching keywords), equipment groups, equipment units and types, and measurement units with ton conversion.
- Two roles: admin (can delete STOs and manage users) and input staff.

## How It Maps to the POSTO Spreadsheet

| Spreadsheet | App |
| --- | --- |
| Activity column | *Data Master → Kegiatan*, guessed from the PDF and confirmed in the preview |
| Blocks `*1`, `*2`, ... in the monthly sheet | *Data Master → Kelompok Alat* (equipment type, area or warehouse, unit numbers) |
| HPP and profit | HPP per STO; profit = total − HPP |
| SOJ | Finish status |
| Monthly sheet | *Laporan Bulanan*, printable and exportable to Excel |

## Tech Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.2, Laravel 12 |
| PDF parsing | [smalot/pdfparser](https://github.com/smalot/pdfparser) |
| Database | MySQL / MariaDB |
| Frontend | Blade, custom CSS, vanilla JavaScript |
| Testing | PHPUnit 11 |

## Getting Started

### Prerequisites

- PHP 8.2 or newer
- Composer
- MySQL or MariaDB

### Installation

```bash
git clone https://github.com/muharienal/sto-alber.git
cd sto-alber

composer install
cp .env.example .env
php artisan key:generate
```

Create the database:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS sto_alat_berat_w1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

In `.env`, set `DB_USERNAME` and `DB_PASSWORD`, and choose the first admin account (password of at least 6 characters):

```dotenv
ADMIN_USERNAME=admin
ADMIN_PASSWORD="choose-a-strong-password"
```

Then run:

```bash
php artisan migrate --seed
php artisan serve
```

Open `http://127.0.0.1:8000` and sign in with that username and password.

### Running Tests

```bash
php vendor/bin/phpunit
```

Tests that read real STO documents look for them in `tests/Fixtures/`. Those PDFs are not stored in the repository, so the tests are skipped when the files are missing.

## Project Structure

```text
app/
├── Http/Controllers/      # STO, import preview, recap, monthly report, master data, users
├── Services/StoPdfParser.php
└── Support/               # activity guesser, periods, tonnage, Excel writer
database/
├── migrations/
└── seeders/               # first admin account (master data is created by migrations)
resources/views/
tests/
├── Feature/               # import flow, recap, spreadsheet logic
└── Unit/StoPdfParserTest.php
```

## Author

**Muhammad Arienal Haq** ([@muharienal](https://github.com/muharienal)), IT, PT Petrokopindo Cipta Selaras
