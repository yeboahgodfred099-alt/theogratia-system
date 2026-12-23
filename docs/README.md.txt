# AI Business Automation Platform (Theogratia)

## Overview
A centralized, modular AI-powered business automation and workflow management platform built with Laravel 13, PHP 8.3+, Vue 3, TypeScript, Inertia.js, Tailwind CSS, PostgreSQL, Laravel Queues, and Laravel Reverb.

## Features
- **Module 1 — Lead & Enquiry Automation:** Strictly independent automation pipelines, queue workers, and dedicated database tables for **WhatsApp, Telegram, Facebook Messenger, Instagram, and Email**.
- **Module 2 — Project Intake Automation:** Structured project request capture (`PRJ-YYYY-XXXX`), configurable intake fields, private attachment storage, missing-field detection, and status audit timelines.
- **Module 3 — Creative Brief Automation:** Structured creative briefs (`BRF-YYYY-XXXX`), private creative asset library, revision snapshots, Creative Lead approval workflow, and decoupled handoff from approved Project Intake requests.
- **Option C AI Infrastructure:** Centralized Global AI Defaults with 5 independent channel AI agents supporting field-level overrides, inheritance reset, and interactive sandbox testing.
- **Integration Management & Encrypted Vault:** UI-driven credential management for all 7 integrations with encrypted storage, masked fingerprints, OAuth 2.0 + PKCE support, and live backend connection verification.

## Technology Stack
- **Backend:** Laravel 13 (`^13.17`), PHP 8.3+, Laravel Queues, Laravel Reverb
- **Bridge:** Inertia.js (`inertiajs/inertia-laravel`, `@inertiajs/vue3`)
- **Frontend:** Vue 3, TypeScript, Tailwind CSS v4, Vite, `@lucide/vue`
- **Database:** PostgreSQL (with SQLite supported for isolated test suites)

## Installation
```sh
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
php artisan migrate --seed
```

Default seeded administrator account (change password immediately in production):
- Email: `admin@theogratia.local`
- Password: `Password123!`

## Environment & Database Setup
Configure PostgreSQL and Reverb in `.env`:
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=theogratia_automation
DB_USERNAME=postgres
DB_PASSWORD=your_password

BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database
```

## Running the Application
Run the web server, Vite dev server, Reverb WebSocket server, channel queue workers, and scheduler:
```sh
php artisan serve
npm run dev
php artisan reverb:start
php artisan queue:work --queue=whatsapp,telegram,facebook,instagram,email,default --tries=3
php artisan schedule:work
```
For production isolation, run dedicated workers per channel queue (`--queue=whatsapp`, `--queue=telegram`, `--queue=facebook`, `--queue=instagram`, `--queue=email`).

## Security
- Credentials are encrypted with `APP_KEY` via `SecretVaultService` (`encrypted:array`) and never returned in API responses or Inertia props.
- Webhook endpoints (`/webhooks/*`) validate `X-Hub-Signature-256` (Meta) or `X-Telegram-Bot-Api-Secret-Token` (Telegram) and deduplicate repeated deliveries.
- Attachments and creative assets are stored on the private `local` disk (`storage/app/private`) and served only through RBAC-protected routes.

## Testing
```sh
npx vue-tsc --noEmit
npm run build
php artisan test
```
