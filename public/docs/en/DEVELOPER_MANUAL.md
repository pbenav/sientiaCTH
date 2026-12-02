# Developer Manual - sientiaCTH (Time and Schedule Control)

This document provides a detailed technical guide for developers who wish to maintain or extend the sientiaCTH system.

## 📋 Table of Contents

1. [License and Terms of Use](#1-license-and-terms-of-use)
2. [System Architecture](#2-system-architecture)
3. [Technology Stack](#3-technology-stack)
4. [Project Structure](#4-project-structure)
5. [Database and Models](#5-database-and-models)
6. [Business Logic (Services)](#6-business-logic-services)
7. [Frontend and Livewire 3](#7-frontend-and-livewire-3)
8. [API, Mobile Application & S2S Integration](#8-api-mobile-application--s2s-integration)
9. [Artisan Commands](#9-artisan-commands)
10. [Deployment and Configuration](#10-deployment-and-configuration)
11. [Security, ENS, GDPR & Auditing](#11-security-ens-gdpr--auditing)

---

## 1. License and Terms of Use

### Free Software under GNU AGPL v3 License

sientiaCTH (Time and Schedule Control) is **free and open-source software** distributed under the [GNU AGPL v3 License](../../../LICENSE) (Affero General Public License v3.0).

**Copyright © 2022-2026 pbenav**

#### Permissions

Under this license, you are permitted to:
- ✅ **Commercial and private use**: Use the software freely in personal, public, or commercial projects.
- ✅ **Modification**: Adapt the source code to your needs.
- ✅ **Distribution**: Share the original or modified software.

#### Conditions

- 📄 **Strong Copyleft (including SaaS)**: If you distribute modified versions or allow users to interact with the software over a network (SaaS), you must make the complete source code available under the same **GNU AGPL v3** license.
- 📄 **Copyright and license notice**: Preserve the copyright notice and full license text in all copies or substantial portions.

#### Limitations

- ⚠️ **No warranty**: The software is provided "as is", without warranties of any kind.
- ⚠️ **No liability**: The authors are not liable for damages arising from the use of the software.

#### License Header for Code Files

When creating new PHP files, use the following standard header:

```php
<?php

/**
 * sientiaCTH - Time and Schedule Control
 *
 * This file is part of sientiaCTH, a comprehensive time and
 * work schedule management platform.
 *
 * @package     sientiaCTH
 * @author      pbenav
 * @copyright   2022-2026 pbenav
 * @license     GNU AGPL v3
 * @link        https://github.com/pbenav/sientiaCTH
 * @since       Version 1.3.0
 */
```

For more details, see the [LICENSE](../../../LICENSE) file in the project root.

> [!TIP]
> **Enjoying the project?** Consider supporting it on [Patreon](https://www.patreon.com/cw/sientia) to ensure its continued development.

---

## 2. System Architecture

sientiaCTH follows a modular monolithic architecture based on Laravel. It applies the **Service Pattern** alongside strict lazy-loading prevention (`Model::preventLazyLoading()`) to catch N+1 queries early and keep production queries fast.

### Data Flow
The typical lifecycle of a **Request** in sientiaCTH is:
1. **Route**: Defines the **Endpoint** (web, Livewire, or Sanctum API).
2. **Middleware**: Handles authentication, team permissions, **Locale**, and **ENS** HTTP security headers.
3. **Controller / Livewire Component**: Handles validation and presentation logic.
4. **Service**: Encapsulates pure business logic (clock-ins, TREBEP quotas, workday adjustments, security).
5. **Model**: Interacts with the database through Eloquent.

---

## 3. Technology Stack

- **Backend**: Laravel 10.x (PHP `^8.2`, PHP `8.4` recommended).
- **Multi-tenancy & Auth**: Laravel Jetstream 4.x + Laravel Sanctum.
- **Frontend**: Livewire 3.x, Alpine.js, and Tailwind CSS (TALL Stack).
- **Database**: MySQL 8.0+ / MariaDB 10.5+.
- **PDF Reporting**: Browsershot (Puppeteer/Chromium) with mPDF fallback.
- **Mobile**: Flutter (Dart) with BLoC architecture and NFC support.
- **DevOps**: Docker, Composer 2, Node.js 18+, npm, SBOM (SPDX / CycloneDX).

---

## 4. Project Structure

### Key Directories
- `app/Http/Controllers`: Web, mobile API, and S2S integration controllers.
- `app/Livewire`: Livewire 3 reactive components (e.g., `AnnualVacationCalendar`, `SmartClockIn`, `UpdateTeamAnnualLeaveConfigForm`, `UpdateVacationPreferencesForm`).
- `app/Models`: Eloquent entities and relationships.
- `app/Services`: Core business logic (`SmartClockInService`, `PersonalDaysService`, `EventAdjustmentService`, `LoginSecurityService`, etc.).
- `app/Console/Commands`: Schedulable Artisan commands (TREBEP processing, MTX sync, GDPR cleanup, auto-close).
- `database/migrations`: Idempotent database schema definitions.
- `database/seeders`: Initial data, roles, and permissions.

---

## 5. Database and Models

### Main Models
- **User**: Worker profile (including DNI/NIE, locale, clock-in code, `UserMeta` metadata) and team memberships.
- **Team**: Jetstream multi-tenancy model holding schedule preferences, grace periods, and the `allow_personal_days` boolean switch (`Team::allowsPersonalDays()`) controlling whether personal days are enabled for that team.
- **Event** & **EventType**: Clock-in, pause, vacation, and absence records with per-team colors and unified effective-day accounting (`Event::getEffectiveDaysForUser()`).
- **TeamAnnualLeaveConfig**: Per-team annual vacation settings (working vs. calendar days mode, carryover rules, and quotas).
- **PersonalDayBalance**: Per-user, per-year personal days balance and seniority (TREBEP) bonus tracking.
- **WorkCenter**: Physical work centers, geolocation, NFC tags, and Kiosk Mode terminal support.
- **Holiday**: Official holiday calendars per team/location.
- **FailedLoginAttempt** & **PermissionAuditLog**: Brute-force tracking and permission audit trail.

### Migrations and Schema
The **Schema** is maintained through **Migrations** to ensure consistency across environments.

**Idempotency**: All migrations must be safe to re-run using `Schema::hasColumn()` and `Schema::hasTable()` guards.

![Database Diagram](images/db-schema.png)
*Caption: Simplified entity-relationship diagram of the sientiaCTH system.*

---

## 6. Business Logic (Services)

### SmartClockInService
The heart of the clock-in engine. It manages:
- Automatic detection of the next action (clock in, pause, resume, clock out).
- Time margin validation, single-shift rules, and flexible/unlimited grace closing.
- Secure **Token** generation for exceptional clock-ins and **Kiosk Mode (Numpad)** support.
- **Workday Calculation**: Conversion of net worked minutes into equivalent days based on `work_schedule`.

### PersonalDaysService (TREBEP Engine)
Implements annual vacation and personal-day rules:
- Automatic calculation of base quotas (22 working days or 30 calendar days) and seniority bonus days.
- Previous-year carryover tracking with automatic tool reset when exhausted.
- Respects the per-team `Team::allowsPersonalDays()` toggle: when disabled, personal-day management and calculations are suppressed for that team.
- Unified effective-day accounting excluding weekends and official holidays in working-days mode (and always for personal days).

### EventAdjustmentService
Enforces maximum daily workday duration limits and powers the automatic adjustment assistant (start, end, or proportional shift redistribution).

### LoginSecurityService
Manages brute-force protection, failed-attempt tracking (`FailedLoginAttempt`), IP blocking, and administrative lockout resets per user.

### Audit Log & History (InsertHistory Trait)
Optimized for performance and compact storage:
- **Diff Storage**: Persists only changed attributes via diff comparison.
- **Memory Optimization**: Strips eagerly loaded Eloquent relations prior to JSON serialization.
- **LongText Support**: Uses `LONGTEXT` columns to handle large audit payloads safely.

---

## 7. Frontend and Livewire 3

The UI combines **Blade** templates with **Livewire 3** components (`app/Livewire`) and **Alpine.js**, delivering snappy interactivity without the overhead of a separate SPA.

- **Annual Vacation Calendar (`AnnualVacationCalendar`)**: Renders all 12 months with Cycle Mode enabled by default (`cycle`), real team `EventType` colors, carryover breakdown, and automatic adaptation to the active team's `allow_personal_days` setting.
- **Clock-in Pad / Kiosk Mode (`Numpad`)**: Compact high-contrast touch terminal optimized for shared tablets and mobile devices.
- **Tailwind CSS Styling**: Configured in `tailwind.config.js` and bundled via Vite.

---

## 8. API, Mobile Application & S2S Integration

### REST API & Mobile App (Flutter)
The mobile app authenticates against the backend using **Laravel Sanctum** with mandatory personal access token expiration.

#### Main Endpoints
- `POST /api/login`: Authentication and **Token** issuance.
- `GET /api/clock-status`: Current clock-in state of the user.
- `POST /api/clock-in`: Clock-in, pause, or clock-out submission (including NFC tag scans).

See the complete specification in the [API Reference](API_REFERENCE.md).

### Server-to-Server (S2S) Sync with SientiaMTX
sientiaCTH provides a Sanctum-authenticated S2S channel to synchronize attendance, absence, and vacation records with **SientiaMTX**, supporting both live updates and historical backfills via Artisan (`mtx:sync-history`).

---

## 9. Artisan Commands

Key custom commands for daily operations and maintenance:

### HR, Vacations (TREBEP) & Clock-ins
- `php artisan hr:process-personal-days {--date=YYYY-MM-DD}`: Processes and updates annual personal day and TREBEP seniority balances (supports date simulation).
- `php artisan events:autoclose`: Automatically closes overdue open workdays according to team rules.
- `php artisan events:verify-and-fix {--dry-run}`: Audits and repairs inconsistencies in events, extra hours, and legacy records.

### SientiaMTX Sync & GDPR Compliance
- `php artisan mtx:sync-history {--from=YYYY-MM-DD} {--y}`: Synchronizes historical events with SientiaMTX starting from the given date (`--y` skips interactive confirmation for scripts/cron).
- `php artisan events:cleanup {--dry-run}`: Purges expired event records according to GDPR retention policies (run with `--dry-run` first to preview counts).

### Database, Permissions & Diagnostics
- `php artisan db:verify-schema {--fix} {--table=name}`: Audits production schema integrity and optionally adds missing columns.
- `php artisan permissions:update`: Synchronizes the centralized `PermissionMatrix` and system roles.
- `php artisan browsershot:detect`: Checks Chromium/Puppeteer dependencies required for PDF report generation.

---

## 10. Deployment and Configuration

### `.env` File
Sensitive configuration lives in `.env` (database, mail, `APP_KEY`, S2S credentials for SientiaMTX, Sanctum token expiration, and GDPR retention settings).

### Build and Assets
```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
php artisan migrate --force
php artisan optimize
```

---

## 11. Security, ENS, GDPR & Auditing

### Security & Spanish ENS Compliance
- **ENS HTTP Security Headers**: Dedicated middleware setting CSP, HSTS, `X-Frame-Options`, `X-Content-Type-Options`, and `Referrer-Policy`.
- **Authentication & Passwords**: Bcrypt password hashing, expiring Sanctum API tokens, and optional 2FA.
- **Brute-Force Protection**: Rate limiting, `FailedLoginAttempt` tracking, IP blocking, and per-user administrative lockout resets.
- **CSRF & Sanitization**: CSRF protection on every web form and `HtmlSanitizerService` (HTMLPurifier) for rich user content.
- **SBOM (SPDX / CycloneDX)**: Automated dependency inventory generation for ENS compliance and security audits.

### GDPR & Legal Compliance
- **Data Retention**: Schedulable `events:cleanup` command for automated periodic purging.
- **Dynamic Legal Pages**: Privacy policy, legal notice, and terms editable from the admin panel without code deployments.

### Logs & Auditing
Errors and critical events are written to `storage/logs/laravel.log`, complemented by database-level audit logs (`InsertHistory` and `PermissionAuditLog`).

---

## 💖 Support the Development

If sientiaCTH helps you in your workflow or your company, consider supporting us on Patreon:

👉 **[sientiaCTH on Patreon](https://www.patreon.com/cw/sientia)**

---
*Developer Manual - Version 1.3.0*
*© 2022-2026 sientiaCTH Team (GNU AGPL v3)*
