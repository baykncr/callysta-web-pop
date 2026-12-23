# Callysta POP Web — ISP PPPoE Operations & MikroTik Auto-Backup Platform

Internal ISP / Network Operations Center (NOC) web platform built for **PT. Callysta Total Solusindo** using **Laravel 13**, **FilamentPHP v5**, **MikroTik RouterOS v7 REST API**, and **SSH `.rsc` Streaming (`phpseclib`)**.

Designed to unify multi-POP PPPoE customer auditing, automated naming standardization, dynamic billing/WhatsApp exports, monthly customer growth analytics, and zero-flash-write MikroTik configuration backups for **POP PPPoE**, **Corporate**, and **School** routers.

---

## Key Features

### 1. Multi-POP MikroTik RouterOS v7 Sync & Naming Compliance Audit
- **REST API Integration (`www-ssl`)**: Pulls live `/rest/ppp/secret` and `/rest/ppp/active` over custom HTTPS ports using encrypted credentials (`AES-256`).
- **Smart Username Parser**: Parses `[Name][RT/RW][AreaCode]` format (e.g., `Bayu24KTG` → `Bayu`, `RT 02 / RW 04`, `Karangtengah`), handles CamelCase spacing, preserves trailing unit numbers, and flags non-standard accounts automatically.
- **Audit Tab & Quick Override**: Lists non-standard usernames with IP, MAC (`caller-id`), live suggested username generator, 1-click Quick Override, and Bulk Area/RT-RW assignment.
- **MAC-Based Migration Tracking**: Automatically detects when a legacy PPPoE username is renamed on MikroTik by matching its `caller-id` (MAC address) without double-counting overrides or churning metrics.
- **Per-POP Standardization Progress**: Real-time compliance progress widget per POP on the NOC dashboard.

### 2. Nationwide Indonesian Location & POI Lookup (Offline + Live)
- **Full Indonesia Kemendagri Dataset (2025)**: Bundled offline **SQLite FTS5** database covering **38 provinces, 514 regencies/cities, 7,285 districts, and 83,762 villages** (`< 1 ms` query latency).
- **Live School / Office / Housing Search**: Integrates OpenStreetMap Photon API for searching schools, campuses, government offices, and residential clusters with automatic administrative cross-matching.

### 3. Dynamic Cascading Export (Excel `.xlsx` & WhatsApp)
- **4-Level Cascading Filters**: `Period (YYYY-MM) → POP → Area/Kelurahan → Multi RT/RW` + Online & Naming Format filters.
- **3 Operational Presets + Custom Columns**:
  - *Penarik Uang* (clean customer names only, grouped by RT/RW)
  - *Rekap Admin*
  - *Teknis / NOC* (username, profile, IP, MAC, uptime)
- **Outputs**: Styled `.xlsx` workbook via `openspout/openspout` and 1-click clipboard-ready WhatsApp text.

### 4. Monthly Change Analytics (New Installs vs Churn vs Isolir)
- Compares any two monthly sync periods across POPs or areas.
- Accurately separates **New Installs**, **Churned / Lost Customers**, **Disabled / Isolir** (highlighting newly isolated accounts), and **MAC-Matched Username Renames** so renames are never misreported as churn.
- Includes 1-click **Copy WhatsApp Report** and **Send Summary to Telegram**.

### 5. Zero-Flash-Write MikroTik Auto-Backup (`.rsc show-sensitive`)
- Streams `/export show-sensitive` over SSH (`phpseclib3`, with automatic `/export` fallback for RouterOS v6) **without writing to MikroTik flash storage**.
- **3 Device Modes & Dedicated Folder Structures**:
  - **POP PPPoE**: `Backup-MikroTik/YYYY-MM/{AREA_CODE}_YYYY-MM-DD.rsc`
  - **Korporat (Backup-Only)**: `Backup-MikroTik/Korporat/{Client Name}/{ClientName}-DDMMYYYY.rsc`
  - **Sekolah (Backup-Only)**: `Backup-MikroTik/Sekolah/{School Name}/{SchoolName}-DDMMYYYY.rsc`
- **Flexible Per-Router Schedules**: Daily, Weekly (chosen weekday), or Monthly (day 1–28), executed via Laravel Scheduler (`pop:backup`) & Queue (`BackupRouterJob`).
- **Dual Cloud Sync Options**: Direct **Google Drive for Desktop / Local Mirror Folder** AND optional **Google Drive REST API (OAuth 2.0)** with encrypted refresh tokens.

### 6. Built-in MikroTik CLI Script Generator & Multi-Channel Alerts
- **Auto-Generated RouterOS CLI Scripts**: Auto-detects the operator's public IP and generates step-by-step copy-paste scripts (SSL certificate creation/signing, `www-ssl`, `ssh`, and read-only user policies) tailored to each router type.
- **Notifications**: Instant `Test API` / `Test SSH` actions, Filament topbar **Database Notification Bell**, and free **Telegram Bot** alerts (with encrypted Bot Token & 1-click Chat ID auto-detection).

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.3 · Laravel 13 |
| Admin Panel & UI | FilamentPHP v5 · Livewire · Alpine.js · Custom Signal Orange NOC Theme |
| Database | SQLite / MySQL · SQLite FTS5 (83,762 Indonesian villages) |
| MikroTik Integration | RouterOS v7 REST API (`www-ssl`) · SSH2 Streaming (`phpseclib/phpseclib`) |
| Exports & Cloud | `openspout/openspout` (`.xlsx`) · Google Drive OAuth 2.0 & Desktop Mirror · Telegram Bot API |
| Testing & Quality | PHPUnit (50 Feature Tests, 440 Assertions) · Laravel Pint |

---

## Local Setup

```bash
# 1. Clone repository
git clone https://github.com/baykncr/callysta-web-pop.git
cd callysta-web-pop

# 2. Install dependencies
composer install

# 3. Configure environment
cp .env.example .env
php artisan key:generate

# 4. Create SQLite database & run migrations + seeders
touch database/database.sqlite
php artisan migrate --seed

# 5. Cache icons & start server
php artisan icons:cache
php artisan serve
```

Default seeded admin credentials (for local development):
- **URL**: `http://127.0.0.1:8000/admin`
- **Email**: `admin@callysta.local`
- **Password**: `password`

### Scheduled Automation & Queue Worker
```bash
# Run queue worker for batch backup jobs
php artisan queue:work --tries=2 --timeout=180

# Manual CLI commands
php artisan pop:sync
php artisan pop:backup --now
```

### Run Test Suite
```bash
php artisan test
```

---

## License

MIT License. Built for portfolio & internal ISP network operations showcase.
