# Implementation Plan — AI-Powered Business Automation & Workflow Management Platform

> **Status:** Pending User Confirmation  
> **Source Specifications:** `docs/project_specification.md.txt`, `docs/AGENTS.md.txt`, `docs/README.md.txt`

---

## 1. Current Project State & Environment Assessment

### 1.1 Workspace Inspection
- The repository currently contains only the `docs/` directory (`AGENTS.md.txt`, `README.md.txt`, `project_specification.md.txt`).
- No Laravel backend, Vue frontend, `composer.json`, `package.json`, or database migrations exist yet. Everything will be scaffolded cleanly from Phase 1 onward.

### 1.2 Local Environment Findings
- **Available in global PATH:**
  - Node.js `v24.19.0`
  - npm `11.17.0`
  - Docker `29.7.2`
- **Not currently in global PATH:**
  - `php`, `composer`, `psql`
- **Detected on host:**
  - `C:\laragon` directory exists on disk (likely contains PHP/Composer binaries), alongside Docker Desktop (`docker`).
- **Action needed in Phase 1:** Confirm whether to run the local PHP 8.3+ / PostgreSQL / Redis / Reverb stack via **Laragon** (adding PHP/Composer/PostgreSQL to PATH or using Laragon binaries) or **Docker / Laravel Sail** containers. Also verify the exact latest Laravel release supported by the installed PHP 8.3+ toolchain (targeting Laravel 13 per specification).

---

## 2. Non-Negotiable Architectural Principles

Every implementation phase must strictly uphold these core rules from `AGENTS.md.txt` and Sections 4–15 of `project_specification.md.txt`:

1. **Independent Channel Automations:** WhatsApp, Telegram, Facebook Messenger, Instagram, and Email must each have completely separate automation pipelines (dedicated controllers, webhook verification, queue jobs, contact/message services, outgoing senders, error handlers, and activity logging).
2. **Channel-Specific Database Storage:** No generic shared `messages` table. Each channel has its own contacts, conversations, messages, webhook events, and delivery log tables (`whatsapp_*`, `telegram_*`, `facebook_*`, `instagram_*`, `email_*`).
3. **Independent AI Agents with Shared Global Defaults (Option C):**
   - Central `ai_global_settings` holds platform-wide defaults (OpenAI connection, model, system instructions, tone, temperature, max tokens, language, safety instructions, fallback behaviour).
   - Five independent `ai_agents` records (`whatsapp`, `telegram`, `facebook`, `instagram`, `email`) store channel-specific overrides (`null` means inherit global default).
   - Updating a global default propagates automatically to channels inheriting that field without overwriting customized channel overrides.
   - Each agent retrieves conversation context exclusively from its own channel's tables.
4. **Secure Frontend-Based Integration Configuration:**
   - All 7 integrations (WhatsApp Business API, Facebook Messenger Platform, Instagram Messaging API, Telegram Bot API, Email Provider, OpenAI API, External PostgreSQL) are configured, tested, and managed from `Settings → Integrations` in the UI.
   - Credentials are encrypted on the backend, masked in UI responses (`••••••••`), never exposed to frontend JS/localStorage/logs/error messages, and never marked `Connected` until verified by a real backend API/connection check.
5. **Modular Business Logic:** Module 1 (Lead & Enquiry Automation), Module 2 (Project Intake Automation), and Module 3 (Creative Brief Automation) remain logically decoupled, interacting only via explicit application services and domain events (e.g., approved Project Intake → Creative Brief initialization).
6. **Queues & Real-Time:** Long-running webhook/email/AI/delivery tasks run on channel-isolated Laravel Queues; real-time UI updates broadcast over authenticated Laravel Reverb channels.

---

## 3. Target System Architecture

### 3.1 Backend Directory Structure (`app/`)

```text
app/
├── Modules/
│   ├── LeadAutomation/
│   │   ├── WhatsApp/
│   │   │   ├── Controllers/        (WhatsAppWebhookController, WhatsAppConversationController, WhatsAppContactController)
│   │   │   ├── Webhooks/           (WhatsAppWebhookSignatureValidator, WhatsAppPayloadParser)
│   │   │   ├── Services/           (WhatsAppContactService, WhatsAppMessageService, WhatsAppOutgoingService)
│   │   │   ├── Jobs/               (ProcessWhatsAppWebhook, ProcessWhatsAppMessage, GenerateWhatsAppAIResponse, SendWhatsAppMessage)
│   │   │   ├── Models/             (WhatsAppContact, WhatsAppConversation, WhatsAppMessage, WhatsAppWebhookEvent, WhatsAppDeliveryLog)
│   │   │   └── Events/             (WhatsAppMessageReceived, WhatsAppMessageSent, WhatsAppDeliveryUpdated)
│   │   ├── Telegram/               (Mirror independent structure: Controllers, Webhooks, Services, Jobs, Models, Events)
│   │   ├── Facebook/               (Mirror independent structure)
│   │   ├── Instagram/              (Mirror independent structure)
│   │   ├── Email/                  (Controllers, Polling/Sync Services, OAuth/IMAP-SMTP Adapters, Jobs, Models, Events)
│   │   └── Shared/
│   │       ├── AI/                 (AgentResolver, ChannelContextContract, GlobalDefaultsService, AgentPromptBuilder)
│   │       ├── Contracts/          (ChannelAgentInterface, ChannelCredentialSchemaInterface)
│   │       └── Support/            (ChannelRegistry, WebhookIdempotencyHelper)
│   ├── ProjectIntake/
│   │   ├── Controllers/
│   │   ├── Requests/
│   │   ├── Services/               (ProjectIntakeService, ReferenceNumberGenerator, IntakeFieldConfigService)
│   │   ├── Models/                 (ProjectRequest, ProjectRequestAttachment, ProjectRequestStatusHistory, ProjectIntakeField)
│   │   ├── Events/                 (ProjectRequestSubmitted, ProjectRequestStatusChanged, ProjectRequestApproved)
│   │   └── Jobs/
│   └── CreativeBrief/
│       ├── Controllers/
│       ├── Requests/
│       ├── Services/               (CreativeBriefService, BriefGeneratorService, ProjectHandoffService)
│       ├── Models/                 (CreativeBrief, CreativeBriefAsset, CreativeBriefRevision)
│       ├── Events/                 (CreativeBriefCreated, CreativeBriefApproved, CreativeBriefClarificationRequested)
│       ├── Listeners/              (InitializeBriefFromApprovedProject)
│       └── Jobs/
├── Services/
│   ├── Integrations/
│   │   ├── Contracts/              (IntegrationDriverInterface)
│   │   ├── Drivers/                (WhatsAppDriver, TelegramDriver, FacebookDriver, InstagramDriver, EmailDriver, OpenAIDriver, PostgresDriver)
│   │   ├── IntegrationManager.php
│   │   ├── OAuthManager.php        (OAuth 2.0 state + PKCE handler)
│   │   └── ConnectionTester.php
│   ├── AI/
│   │   ├── OpenAIClientService.php
│   │   └── AIResponseRunner.php
│   ├── Encryption/
│   │   └── SecretVaultService.php  (Encrypt/decrypt, masking, redaction helpers)
│   ├── Storage/
│   │   └── PrivateAssetService.php
│   └── Notifications/
├── Models/                         (User, Integration, IntegrationCredential, IntegrationOAuthState, AIGlobalSetting, AIAgent, AIRequestLog, AuditLog)
├── Events/                         (IntegrationStatusUpdated, AutomationErrorOccurred)
└── Providers/
```

### 3.2 Database Architecture (PostgreSQL)

All schema changes will be managed via Laravel migrations with explicit foreign keys, composite indexes, and unique external ID constraints.

#### Core, Auth, Security & Monitoring
- `users`, `password_reset_tokens`, `sessions`
- `roles`, `permissions`, `role_user`, `permission_role` (RBAC for Admin, Operations Manager, Support Agent, Creative Lead, Viewer)
- `audit_logs` (actor, action, target type/id, redacted metadata, IP, timestamp)
- `jobs`, `job_batches`, `failed_jobs` (Laravel Queue tables; Redis recommended as primary queue driver with PostgreSQL fallback/audit)
- `ai_request_logs` (channel, agent_id, model, token counts, duration_ms, status, redacted error message)

#### Integration Management
- `integrations`
  - `id`, `provider` (unique enum/slug: `whatsapp`, `facebook`, `instagram`, `telegram`, `email`, `openai`, `postgresql`), `display_name`, `description`, `status` (`not_connected`, `configuration_required`, `pending_authorization`, `connected`, `connection_failed`, `expired`, `disabled`), `settings` (non-secret JSONB config such as webhook URL, bot username, model default, email provider type), `last_connected_at`, `last_tested_at`, `last_error`, `is_enabled`, `updated_by`
- `integration_credentials`
  - `id`, `integration_id` (FK), `encrypted_payload` (Laravel `encrypted:array` cast storing API keys, app secrets, access/refresh tokens, DB passwords), `secret_fingerprints` (last-4 / key presence map for masked UI display without decrypting raw secrets for the frontend), `expires_at`, `rotated_at`, `updated_by`
- `integration_oauth_states`
  - `id`, `integration_id` (FK), `user_id` (FK), `state` (unique hash), `code_verifier` (encrypted for PKCE), `redirect_uri`, `expires_at`, `used_at`

#### AI Configuration (Option C)
- `ai_global_settings`
  - Singleton/versioned settings row: `default_provider`, `default_model`, `default_system_instructions`, `default_response_behaviour`, `default_temperature`, `default_max_tokens`, `default_language`, `default_safety_instructions`, `default_fallback_behaviour`, `updated_by`
- `ai_agents`
  - One row per channel (`channel`: `whatsapp`, `telegram`, `facebook`, `instagram`, `email`, unique)
  - `name`, `description`, `is_enabled`
  - Nullable override columns (`null` = inherit from `ai_global_settings`): `system_prompt`, `personality`, `tone`, `instructions`, `additional_instructions`, `model`, `response_behaviour`, `language`, `response_length`, `temperature`, `max_tokens`, `safety_instructions`, `fallback_behaviour`
  - `updated_by`

#### Module 1 — Channel-Specific Tables (Strict Isolation)
Each platform gets its own independent set of tables tailored to its API identifiers:

| Channel | Tables | Key Platform-Specific Fields |
|---|---|---|
| **WhatsApp** | `whatsapp_contacts`, `whatsapp_conversations`, `whatsapp_messages`, `whatsapp_webhook_events`, `whatsapp_delivery_logs` | `wa_id` (phone/WABA ID), `phone_number`, `profile_name`, `wamid` (`external_message_id`), `phone_number_id`, `message_type` (text/image/audio/document/template/interactive), `media_id`, `delivery_status` (sent/delivered/read/failed) |
| **Telegram** | `telegram_contacts`, `telegram_conversations`, `telegram_messages`, `telegram_webhook_events`, `telegram_delivery_logs` | `telegram_user_id`, `chat_id`, `username`, `first_name`, `last_name`, `language_code`, `update_id` (dedup), `telegram_message_id`, `reply_to_message_id` |
| **Facebook** | `facebook_contacts`, `facebook_conversations`, `facebook_messages`, `facebook_webhook_events`, `facebook_delivery_logs` | `psid` (Page-Scoped ID), `page_id`, `mid` (`external_message_id`), `attachments` JSONB, `delivery_watermark`, `read_watermark` |
| **Instagram** | `instagram_contacts`, `instagram_conversations`, `instagram_messages`, `instagram_webhook_events`, `instagram_delivery_logs` | `ig_scoped_id`, `ig_username`, `instagram_account_id`, `mid` (`external_message_id`), `story_mention_url`, `media_type` |
| **Email** | `email_contacts`, `email_conversations`, `email_messages`, `email_sync_logs`, `email_delivery_logs` | `email_address`, `display_name`, `thread_id` / `subject`, `rfc_message_id`, `in_reply_to`, `references_header`, `provider_message_id`, `body_text`, `body_html_sanitized`, `attachments_meta` |

Common message columns across channel tables (adapted per schema): `id`, `contact_id`, `conversation_id`, `external_message_id` (unique per channel/account), `direction` (`inbound` / `outbound`), `message_type`, `message_content`, `media_payload` (JSONB), `ai_generated` (boolean), `ai_model`, `delivery_status`, `processing_status` (`pending`, `processing`, `completed`, `failed`), `error_message`, `received_at`, `sent_at`, `created_at`, `updated_at`.

#### Module 2 — Project Intake Automation
- `project_intake_fields` — configurable form schema (field key, label, type, validation rules, required flag, options JSONB, sort order, active flag)
- `project_requests` — `reference_number` (unique, e.g., `PRJ-2026-0001`), `client_name`, `company`, `email`, `phone`, `project_title`, `project_category`, `description`, `objectives`, `scope_of_work`, `expected_deliverables`, `budget`, `deadline`, `priority`, `additional_requirements`, `reference_links` (JSONB), `custom_fields` (JSONB), `requires_creative_work` (boolean), `status` (`new`, `under_review`, `information_required`, `approved`, `rejected`, `ready_to_start`, `in_progress`, `completed`), `missing_info_notes`, `assigned_to` (FK `users`), `submitted_by` (nullable FK `users`)
- `project_request_attachments` — private disk path, original filename, mime type, size, uploaded_by
- `project_request_status_histories` — `project_request_id`, `from_status`, `to_status`, `changed_by`, `notes`, `created_at`

#### Module 3 — Creative Brief Automation
- `creative_briefs` — `reference_number` (unique, e.g., `BRF-2026-0001`), `project_request_id` (nullable FK `project_requests`), `project_name`, `client_name`, `client_email`, `client_company`, `project_category`, `description`, `objectives`, `creative_type`, `design_requirements`, `brand_guidelines`, `visual_direction`, `preferred_style`, `colour_preferences`, `typography_preferences`, `required_dimensions`, `required_formats`, `deliverables_count`, `start_date`, `first_draft_deadline`, `revision_deadline`, `final_delivery_deadline`, `important_notes`, `restrictions`, `special_requirements`, `client_preferences`, `status` (`draft`, `submitted`, `under_review`, `clarification_required`, `approved`, `in_production`, `completed`), `creative_lead_id` (FK `users`), `approved_by` (nullable FK `users`), `approved_at`
- `creative_brief_assets` — `creative_brief_id`, `asset_category` (`reference_image`, `brand_logo`, `existing_design`, `inspiration_link`, `document`, `video`, `other`), `title`, `url` (for inspiration links), `disk_path`, `original_filename`, `mime_type`, `file_size`, `uploaded_by`
- `creative_brief_revisions` — `creative_brief_id`, `version`, `changed_by`, `change_summary`, `snapshot` (JSONB), `clarification_notes`, `created_at`

---

## 4. Queue, Real-Time & Security Design

### 4.1 Independent Queue Topology
- Dedicated queues per channel + AI + modules:
  - `whatsapp`, `telegram`, `facebook`, `instagram`, `email`, `project-intake`, `creative-brief`, `default`
- Every webhook endpoint returns `200 OK` fast after signature validation and storing raw event in `*_webhook_events` (idempotency check on `external_event_id` / `external_message_id`), then dispatches the channel's `Process*Webhook` job onto its dedicated queue.
- Each job implements `$tries`, exponential `$backoff`, `ShouldBeUnique` (where applicable), and `failed(\Throwable $e)` hooks that record sanitized failure state in the channel's message/log table and broadcast an `AutomationErrorOccurred` event without blocking any other channel.

### 4.2 Real-Time Broadcasting (Laravel Reverb)
- Private authenticated channels configured in `routes/channels.php` gated by RBAC permissions:
  - `channel.whatsapp`, `channel.telegram`, `channel.facebook`, `channel.instagram`, `channel.email` (conversations, incoming messages, AI replies, delivery status updates, new contacts)
  - `module.project-intake` (new submissions, status updates)
  - `module.creative-brief` (new briefs, clarification requests, approvals)
  - `system.integrations` (connection status updates)
  - `system.monitoring` (queue errors, webhook alerts)
- Frontend Vue composables (`useReverbChannel`) subscribe cleanly via Laravel Echo on mount and clean up on unmount.

### 4.3 Security & Credential Guardrails
- **Credential encryption:** `SecretVaultService` + Laravel `encrypted:array` cast backed by `APP_KEY`. Only `secret_fingerprints` (e.g., `{ "api_key": { "configured": true, "masked": "••••••••1234" } }`) are serialized via Inertia props or JSON responses.
- **Log & error sanitization:** Custom exception/log scrubbing ensures `Authorization`, `access_token`, `bot_token`, `client_secret`, `api_key`, and database passwords are never written to `storage/logs`, `audit_logs`, or `failed_jobs` UI views.
- **Webhook security:**
  - Meta (WhatsApp, Facebook, Instagram): verify `GET` hub challenge (`hub.verify_token`) and `POST` HMAC-SHA256 `X-Hub-Signature-256` against encrypted App Secret.
  - Telegram: verify `X-Telegram-Bot-Api-Secret-Token` header using constant-time comparison (`hash_equals`).
  - Email: OAuth 2.0 state + PKCE validation on callback; signed webhook / verified push notifications or authenticated polling.
- **External PostgreSQL safety:** Primary DB stays configured in `.env`. External PostgreSQL integration validates host/port/SSL, blocks loopback/link-local metadata targets unless explicitly allowed, runs read-only/health-check `SELECT 1` for connection testing, and restricts usage strictly to authorized backend services.
- **File uploads:** Stored on Laravel `local` / `private` disk outside `public/`, validated by MIME type and max size, served only via signed/policy-protected controller download endpoints.

---

## 5. Phased Implementation Roadmap

### Phase 1 — Foundation & Core Platform
**Goal:** Establish the Laravel 13 + Vue 3 + Inertia.js + Tailwind CSS + PostgreSQL + Reverb + Queue baseline with RBAC and main dashboard shell.
- Verify/configure local PHP 8.3+, Composer, PostgreSQL, and Redis/Reverb runtime.
- Scaffold Laravel 13 application with PostgreSQL connection, Vite, Vue 3 (TypeScript), Tailwind CSS, Inertia.js, and Laravel Reverb.
- Configure queue infrastructure (`config/queue.php`, Horizon or queue workers per channel queue).
- Implement authentication (login, logout, password reset, session security) and RBAC (`roles`, `permissions`, middleware/policies, seed initial Admin & role definitions).
- Implement `audit_logs` infrastructure and base error/monitoring layout.
- Build the persistent **Admin Dashboard Shell** in Vue 3 (sidebar matching Section 10.1 navigation: Main Dashboard, Lead & Enquiry, Project Intake, Creative Brief, AI Management, Integrations, Settings; top bar with real-time Reverb connection indicator and notifications).
- **Phase 1 Verification:** User can log in, navigate all module shell routes, pass RBAC policy tests, and observe a live Reverb ping/pong event in the browser.

### Phase 2 — Integration Management System & Secure Vault
**Goal:** Deliver `Settings → Integrations` with encrypted credential storage, OAuth 2.0 + PKCE infrastructure, webhook URL generator, and real backend connection testing.
- Create `integrations`, `integration_credentials`, and `integration_oauth_states` migrations & models.
- Build `SecretVaultService` (encryption, key rotation, masked fingerprint generation, log redaction).
- Build `IntegrationDriverInterface` and initial driver definitions + schema forms for all 7 integrations:
  1. OpenAI API
  2. WhatsApp Business API
  3. Telegram Bot API
  4. Facebook Messenger Platform
  5. Instagram Messaging API
  6. Email Provider (OAuth 2.0 + IMAP/SMTP options)
  7. External PostgreSQL
- Implement `OAuthManager` (authorization redirect, state + PKCE verification, callback token exchange, refresh token rotation).
- Implement `ConnectionTester` performing real outbound validation per driver (e.g., Telegram `getMe`, OpenAI `/v1/models`, Meta Graph `/me` or phone number check, PostgreSQL `SELECT 1`, Email profile check) before setting status to `Connected`.
- Build `Settings → Integrations` Vue UI: status badges (`Not Connected`, `Configuration Required`, `Pending Authorization`, `Connected`, `Connection Failed`, `Expired`, `Disabled`), masked credential inputs, webhook URL copy with verify token, OAuth connect button, Test Connection & Disconnect actions, and Reverb live status updates.
- **Phase 2 Verification:** Feature tests proving secrets are encrypted in DB, masked in Inertia props/API responses, invalid credentials yield `Connection Failed`, and valid test mocks/endpoints transition status properly.

### Phase 3 — AI Infrastructure (Option C: Independent Agents + Global Defaults)
**Goal:** Build OpenAI integration, centralized Global AI Defaults, 5 independent channel AI Agents with live inheritance/override resolution, and interactive Agent Testing.
- Create `ai_global_settings`, `ai_agents`, and `ai_request_logs` migrations, models, and seeders (seeding the 5 channel agents with `null` overrides so they inherit defaults cleanly).
- Implement `OpenAIClientService` reading encrypted credentials from the OpenAI integration record.
- Implement `AgentResolver` and `AgentPromptBuilder` implementing **Option C inheritance**:
  - For every field (`model`, `system_prompt`, `personality`, `tone`, `instructions`, `temperature`, `max_tokens`, `language`, `response_length`, `safety_instructions`, `fallback_behaviour`), resolve `channel_override ?? global_default`.
  - Expose provenance metadata (`inherited` vs. `overridden`) to the frontend.
- Define `ChannelContextContract` so each channel supplies only its own conversation history.
- Build **AI Management** Vue pages:
  - `Global AI Settings` form
  - `Agent Management` overview + individual agent editor showing inherited vs. overridden badges and one-click "Restore Global Default" per field or full reset
  - `Agent Testing` sandbox page allowing admins to simulate a conversation turn against any single channel agent without polluting production channel tables.
- **Phase 3 Verification:** Unit & feature tests proving global changes update inheriting agents immediately, do not overwrite customized overrides, and resetting an override restores inheritance.

### Phase 4 — Module 1: Lead & Enquiry Automation (Channel-by-Channel)
**Goal:** Implement each of the 5 communication pipelines independently in strict sequence, testing each end-to-end before moving to the next.

1. **WhatsApp Automation:**
   - Migrations & models: `whatsapp_contacts`, `whatsapp_conversations`, `whatsapp_messages`, `whatsapp_webhook_events`, `whatsapp_delivery_logs`.
   - Webhook controller (`GET` verification + `POST` `X-Hub-Signature-256` validation).
   - Queue pipeline on `whatsapp` queue: `ProcessWhatsAppWebhook` → `ProcessWhatsAppMessage` → `GenerateWhatsAppAIResponse` → `SendWhatsAppMessage` (Cloud API).
   - Delivery/read receipt status updates + Reverb broadcasts on `channel.whatsapp`.
   - Channel UI: WhatsApp overview, contacts, conversations thread view, manual reply, AI status & retry failed jobs.

2. **Telegram Automation:**
   - Migrations & models: `telegram_contacts`, `telegram_conversations`, `telegram_messages`, `telegram_webhook_events`, `telegram_delivery_logs`.
   - Webhook controller (`X-Telegram-Bot-Api-Secret-Token` validation) + `setWebhook` helper in integration driver.
   - Queue pipeline on `telegram` queue: `ProcessTelegramWebhook` → `ProcessTelegramMessage` → `GenerateTelegramAIResponse` → `SendTelegramMessage` (Bot API).
   - Reverb broadcasts on `channel.telegram` + Telegram UI pages.

3. **Facebook Messenger Automation:**
   - Migrations & models: `facebook_contacts`, `facebook_conversations`, `facebook_messages`, `facebook_webhook_events`, `facebook_delivery_logs`.
   - Meta Messenger webhook verification + Page-Scoped ID (PSID) contact resolution + Send API integration.
   - Queue pipeline on `facebook` queue + Reverb broadcasts on `channel.facebook` + Facebook UI pages.

4. **Instagram Automation:**
   - Migrations & models: `instagram_contacts`, `instagram_conversations`, `instagram_messages`, `instagram_webhook_events`, `instagram_delivery_logs`.
   - Instagram Messaging API webhook verification + IG-scoped contact resolution + Graph API reply delivery.
   - Queue pipeline on `instagram` queue + Reverb broadcasts on `channel.instagram` + Instagram UI pages.

5. **Email Automation:**
   - Migrations & models: `email_contacts`, `email_conversations`, `email_messages`, `email_sync_logs`, `email_delivery_logs`.
   - OAuth 2.0 / IMAP-SMTP ingestion (scheduled polling job + webhook/push support where configured), RFC `Message-ID` / `In-Reply-To` threading, HTML sanitization.
   - Queue pipeline on `email` queue: `FetchIncomingEmails` / `ProcessIncomingEmail` → `GenerateEmailAIResponse` → `SendEmailResponse`.
   - Reverb broadcasts on `channel.email` + Email UI pages.

6. **Module 1 Shared Overview & Operations UI:**
   - Lead & Enquiry Overview dashboard (per-channel metrics queried independently without merging channel tables).
   - Channel-filtered Conversations workspace (explicitly queries the selected channel's model/table), Contacts directory (per-channel tabs), and Automation Logs / Failed Job recovery screen.

- **Phase 4 Verification:** Per-channel integration/feature tests simulating signed webhooks (and email ingestion), verifying strict table isolation, queue job execution, AI agent context isolation, outgoing API calls (HTTP faked in tests), and Reverb broadcasts.

### Phase 5 — Module 2: Project Intake Automation
**Goal:** Structured project request capture, validation, private attachment handling, status workflow, and Project Intake dashboard.
- Migrations & models: `project_intake_fields`, `project_requests`, `project_request_attachments`, `project_request_status_histories`.
- Services: `ReferenceNumberGenerator`, `ProjectIntakeService` (validation of core + configurable fields, missing-info detection, status transitions with audit history), `PrivateAssetService`.
- Controllers & Requests: Dashboard overview stats, list/filter/search requests, create/edit intake form, review & status transition actions, secure file upload/download, configurable intake fields admin UI.
- Events & Reverb: `ProjectRequestSubmitted`, `ProjectRequestStatusChanged`, `ProjectRequestApproved` broadcast to `module.project-intake`.
- Vue UI: Project Intake Overview, All Requests, New Requests, Pending Review, Approved Projects, Project Detail & Status Timeline drawer/page.
- **Phase 5 Verification:** Feature tests for intake submission, configurable field validation, attachment privacy (unauthorized user blocked), and status transition history.

### Phase 6 — Module 3: Creative Brief Automation & Module 2 Handoff
**Goal:** Structured creative brief management, creative asset management, Creative Lead review/approval workflow, revision history, and decoupled handoff from Project Intake.
- Migrations & models: `creative_briefs`, `creative_brief_assets`, `creative_brief_revisions`.
- Services: `CreativeBriefService`, `BriefGeneratorService` (compiles structured printable/exportable brief view from collected fields), `ProjectHandoffService`.
- Decoupled Integration with Module 2:
  - Listener `InitializeBriefFromApprovedProject` listens to `ProjectRequestApproved` (when `requires_creative_work` is true, or triggered manually via "Create Creative Brief" action on an approved project) and maps client/project/objectives/deadline metadata into a new `CreativeBrief` draft without coupling database schemas.
- Controllers & Vue UI: Creative Brief Overview, All Briefs, New Briefs, Pending Review, Approved Briefs, Creative Assets library, Brief Editor/Viewer, Clarification Request & Approval workflow, Revision History diff/log, Reverb updates on `module.creative-brief`.
- **Phase 6 Verification:** Feature tests covering brief creation, asset uploads, revision snapshots, clarification-to-approval lifecycle, and Project Intake → Creative Brief handoff.

### Phase 7 — Reliability, End-to-End Verification & Production Readiness
**Goal:** Comprehensive verification, performance tuning, documentation, and deployment readiness.
- Update `docs/README.md.txt` (or `README.md`) with complete installation, `.env`, PostgreSQL, Queue worker, Reverb, and webhook setup instructions.
- Build **System Monitoring & Reliability** dashboard views: queue health, failed jobs retry/discard, AI request error log, webhook verification failures, DB connectivity check.
- Run full automated test suite:
  - Channel isolation & database separation checks
  - Option C AI inheritance & override tests
  - Credential encryption, masking & log redaction security tests
  - Webhook signature & duplicate-idempotency tests
  - Queue failure isolation & retry tests
  - RBAC permission boundary tests
  - Frontend Vite production build & TypeScript check
- Performance optimization: PostgreSQL index review, eager loading audits (prevent N+1), queue worker supervisor config, rate-limit tuning.

---

## 6. Key Questions for Confirmation

Before starting **Phase 1**, please confirm the plan and clarify these 3 setup preferences:

1. **Local Runtime Environment:** Since `php`, `composer`, and `psql` are not currently in PATH while `C:\laragon` and `Docker` are both present on this machine, would you prefer to run the backend/database via **Laragon (native Windows PHP 8.3+ & PostgreSQL)** or **Docker / Laravel Sail**?
2. **Email Integration Scope (Phase 4.5):** Which email provider(s) should be prioritized first for OAuth 2.0 + email sync/send — **Google Workspace / Gmail API**, **Microsoft 365 / Outlook Graph API**, and/or **generic IMAP/SMTP**?
3. **Frontend Tooling:** Should we scaffold the Vue 3 + Inertia.js frontend with **TypeScript** enabled and **pure Tailwind CSS** (with Headless UI / Lucide icons), or do you prefer a specific Vue component library (e.g., PrimeVue or shadcn-vue)?
