# WACRM → Laravel + MySQL Refactoring Plan (Final)

> All architectural decisions are locked in. This plan is ready for execution.

---

## 1. Current Stack Identification

| Layer | Technology | Details |
|---|---|---|
| **Language** | TypeScript 6 | Strict typing across 377 source files |
| **Framework** | Next.js 16 (App Router) | Server Actions, SSR, ISR, API Routes |
| **Frontend** | React 19 | 200+ components in `src/components/` (15 feature directories + UI primitives) |
| **Styling** | Tailwind CSS v4 | Via PostCSS; `tw-animate-css`, `tailwind-merge`, `shadcn` (v4) |
| **Database** | PostgreSQL (via Supabase) | 39 sequential migrations, Row-Level Security (RLS) on every table |
| **Auth** | Supabase Auth | Email/password, session cookies, middleware-based route protection |
| **Realtime** | Supabase Realtime | Postgres publications on `messages`, `conversations`, `member_presence` |
| **Storage** | Supabase Storage | Buckets: `profile-avatars`, `chat-media`, `flow-media` |
| **WhatsApp** | Meta Cloud API (official) | Webhook ingestion, HMAC-SHA256 verification, AES-256-GCM token encryption |
| **AI** | OpenAI / Anthropic (BYOK) | Per-account keys (encrypted), auto-reply bot, knowledge base (FTS + pgvector) |
| **Internationalization** | next-intl v4 | Locale files in `messages/` directory |
| **Charts** | Recharts v3 | Dashboard analytics |
| **Visual Builder** | @xyflow/react (React Flow v12) | No-code automation & flow builders |
| **Drag & Drop** | @dnd-kit | Kanban pipeline boards |
| **Audio** | opus-recorder | Voice messages in inbox |
| **MCP Server** | Separate Node.js package | In `mcp-server/` — Model Context Protocol for AI assistants |
| **Testing** | Vitest v4 | Unit tests co-located with source files |
| **CI** | GitHub Actions | Typecheck + build on every PR |

---

## 2. Key Feature Prioritization

### 🔴 Critical (P0) — Core Business Logic

| # | Feature | Source Locations | Complexity | Notes |
|---|---|---|---|---|
| 1 | **WhatsApp Webhook Ingestion** | `src/app/api/whatsapp/webhook/`, `src/lib/whatsapp/` (39 files) | **Very High** | HMAC signature verification, message routing, status callbacks, media mirroring. Heart of the CRM. |
| 2 | **Shared Inbox** | `src/app/(dashboard)/inbox/`, `src/lib/inbox/`, `src/lib/conversations/` | **High** | Real-time message display, per-conversation assignment, status management, unread counts. Reverb-powered. |
| 3 | **WhatsApp Message Sending** | `src/lib/whatsapp/send-message.ts` (17KB), `meta-api.ts` (36KB) | **High** | Text, image, document, audio, video, template, interactive (buttons/lists). Resumable uploads for media headers. |
| 4 | **Authentication & Multi-Tenancy** | `src/lib/auth/` (8 files), `src/middleware.ts` | **High** | Account-scoped isolation via stancl/tenancy, RBAC (owner/admin/agent/viewer), invite links, ownership transfer. |
| 5 | **Contacts Management** | `src/app/(dashboard)/contacts/`, `src/lib/contacts/` | **Medium** | CRUD, tags (M2M), custom fields, custom values, notes, CSV import, phone deduplication. |

### 🟠 High (P1) — Major Features

| # | Feature | Source Locations | Complexity | Notes |
|---|---|---|---|---|
| 6 | **No-Code Automations** | `src/lib/automations/` (11 files), `src/app/(dashboard)/automations/` | **Very High** | Trigger engine (8 trigger types), 13 step types, conditional branches, wait steps, cron draining, execution logging. |
| 7 | **Flows (Visual Builder)** | `src/lib/flows/` (15 files, engine 42KB, validate 25KB) | **Very High** | Graph-based flow editor (React Flow), edge routing, dispatch engine, fallback handling, media nodes. |
| 8 | **Broadcasts** | `src/lib/whatsapp/broadcast-core.ts` (13KB), `broadcast-resume.ts` (9KB) | **High** | Template-based mass messaging, per-recipient variable substitution, delivery tracking, resume with locking. |
| 9 | **Sales Pipelines (Kanban)** | `src/app/(dashboard)/pipelines/`, `src/components/pipelines/` | **Medium** | Pipelines → stages → deals. Drag-and-drop via @dnd-kit. Deals linked to contacts & conversations. |
| 10 | **Message Templates** | `src/lib/whatsapp/template-*.ts` (11 files) | **High** | Create/edit/submit to Meta, header handle uploads, status sync from Meta webhook, validators. |

### 🟡 Medium (P2) — Supporting Features

| # | Feature | Source Locations | Complexity | Notes |
|---|---|---|---|---|
| 11 | **AI Reply Assistant** | `src/lib/ai/` (25 files) | **High** | BYOK OpenAI/Anthropic, draft replies, auto-reply bot with per-conversation cap, handoff. Knowledge base ships with MySQL FTS only; semantic search deferred. |
| 12 | **Public REST API (v1)** | `src/app/api/v1/` (6 resource dirs) | **Medium** | Scoped/revocable API keys (hashed), resources: contacts, conversations, messages, broadcasts, webhooks, me. |
| 13 | **Dashboard Analytics** | `src/app/(dashboard)/dashboard/`, `src/lib/dashboard/` | **Medium** | Response times, daily volume, pipeline value, activity feed. Recharts preserved via Inertia. |
| 14 | **Webhook Endpoints** | `src/lib/webhooks/` (10 files) | **Medium** | Outbound webhooks with HMAC signing, SSRF protection, delivery with retries. |
| 15 | **Team & Account Management** | `src/app/(dashboard)/agents/`, `settings/` | **Medium** | Invite by link, member list, role management, ownership transfer, profile (avatar, email, password). |

### 🟢 Low (P3) — Auxiliary

| # | Feature | Source Locations | Complexity | Notes |
|---|---|---|---|---|
| 16 | **Notifications** | `src/app/(dashboard)/notifications/` | **Low** | Assignment notifications, read tracking. |
| 17 | **Quick Replies** | `src/app/api/quick-replies/` | **Low** | Reusable text/interactive snippets. |
| 18 | **Agent Presence** | `src/lib/presence.ts` | **Low** | Online/offline/typing indicators via Reverb channels. |
| 19 | **Internationalization** | `src/i18n/`, `messages/` | **Low** | Locale routing, translation files → Laravel lang files. |
| 20 | **MCP Server** | `mcp-server/` (separate package) | **Out of scope** | Remains a standalone Node.js service. Communicates via the public REST API (`/api/v1`). Integrate tighter only if needed post-migration. |

---

## 3. Target Architecture

> [!NOTE]
> Every decision below is final. No open questions remain.

| Aspect | Decision | Rationale |
|---|---|---|
| **Laravel Version** | **12.x** (latest, released March 2025) | Active support, latest features |
| **PHP Version** | **8.4+** | Required by Laravel 12 |
| **Database** | **MySQL 8.0+** | Native JSON, CTEs, window functions, InnoDB |
| **Frontend** | **Inertia.js + React 19** | Preserves 200+ existing React components, React Flow visual builders, Recharts, @dnd-kit. Minimizes rewrite surface. |
| **CSS** | **Tailwind CSS v4** | Same as original; zero CSS migration needed |
| **Auth** | **Laravel Breeze (React + Inertia stack)** | Scaffolds login/register/forgot-password/email-verify with Inertia+React pages |
| **Multi-Tenancy** | **stancl/tenancy v3 (single-database mode)** | Column-based `account_id` isolation. Proven package handles scoping, identification, bootstrapping. Avoids hand-rolling global scopes on every model. |
| **Authorization** | **Laravel Policies + Gates** | RBAC enum: `owner > admin > agent > viewer`. `hasMinRole()` gate. |
| **API Auth** | **Laravel Sanctum** | Token-based auth for public API v1. Session auth for Inertia SPA. |
| **Realtime** | **Laravel Reverb** | Free, self-hosted WebSocket server. Replaces Supabase Realtime. Paired with Laravel Echo on the React client. |
| **Queues** | **Laravel Queue (Redis driver)** | Broadcast delivery, automation execution, webhook dispatch, media mirroring. |
| **Scheduling** | **Laravel Task Scheduler** | Cron-based automation wait-step draining, scheduled broadcast sends. |
| **File Storage** | **Laravel Storage (local or S3)** | Profile avatars, chat media, flow media. Flysystem abstraction. |
| **Encryption** | **Laravel `Crypt` facade + custom AES-256-GCM wrapper** | WhatsApp tokens and AI keys encrypted at rest. GCM wrapper for backward compatibility with existing encrypted data during migration. |
| **i18n** | **Laravel Localization** | Built-in `lang/` directory; port `messages/` locale files. |
| **Testing** | **Pest PHP** | Feature + unit tests for each module. Co-located or in `tests/`. |
| **Static Analysis** | **PHPStan level 8 + Laravel Pint** | Code quality gates. |
| **Vector Search** | **Deferred** | Phase 7 ships with MySQL full-text search only. Semantic vector search planned as a post-migration Phase 12 follow-up (external vector store like Qdrant or Typesense). |
| **MCP Server** | **Excluded from migration** | Stays as standalone Node.js service. No changes needed — it already talks to the app via REST API. |

### Architecture Diagram

```mermaid
graph TB
    subgraph Client
        Browser["Browser (React 19 + Inertia.js)"]
        Echo["Laravel Echo (WebSocket client)"]
    end

    subgraph Laravel["Laravel 12 Application"]
        Inertia["Inertia.js Middleware"]
        Controllers["Controllers"]
        Services["Service Classes"]
        Jobs["Queued Jobs"]
        Events["Events + Listeners"]
        Policies["Policies + Gates"]
        Scheduler["Task Scheduler"]
    end

    subgraph Infrastructure
        MySQL["MySQL 8.0+"]
        Redis["Redis (Queue + Cache + Session)"]
        Reverb["Laravel Reverb (WebSocket)"]
        Storage["File Storage (Local/S3)"]
    end

    subgraph External
        MetaAPI["Meta Cloud API (WhatsApp)"]
        OpenAI["OpenAI / Anthropic"]
        MCP["MCP Server (Node.js, standalone)"]
    end

    Browser --> Inertia --> Controllers
    Echo --> Reverb
    Controllers --> Services --> MySQL
    Controllers --> Policies
    Services --> Jobs --> Redis
    Services --> Events
    Events --> Reverb
    Jobs --> MetaAPI
    Jobs --> Storage
    Services --> OpenAI
    MCP -->|"REST API v1"| Controllers
    Scheduler --> Jobs
```

---

## 4. Data Migration Strategy

### 4.1 Current Database System

- **PostgreSQL 15+** hosted on Supabase
- **39 sequential SQL migrations** defining 30+ tables
- **RLS policies** on every table → replaced by stancl/tenancy scoping + Laravel Policies
- **Supabase-specific features**: `auth.users`, `auth.uid()`, `supabase_realtime` publication, Storage buckets, `pgvector`
- **Stored procedures (RPCs)**: Member management, invitation accept/reject, incremental counters, phone dedup triggers

### 4.2 Schema Summary — Tables to Migrate

| Table | Volume | Key Constraints | MySQL Migration Notes |
|---|---|---|---|
| `auth.users` + `profiles` | Low | FK, unique `user_id` | **Merge** into single Laravel `users` table with all profile fields |
| `accounts` | Low | Owner FK | Direct port. stancl/tenancy tenant model. |
| `account_members` | Low | Composite unique | Junction table with `AccountRole` enum column |
| `account_invitations` | Low | Token hash, expiry | SHA-256 hashed tokens, nullable `accepted_at` |
| `contacts` | High | `phone_normalized` unique per account | **Mutator** generates normalized phone on save. Unique compound index `(account_id, phone_normalized)` |
| `tags` / `contact_tags` | Medium | M2M, unique constraint | Standard pivot table |
| `custom_fields` / `contact_custom_values` | Medium | EAV pattern | Unchanged structure |
| `contact_notes` | Medium | FK to contact + user | Direct port |
| `conversations` | High | Status enum, AI fields | Enum column via `$casts`. Add composite index `(account_id, status, last_message_at)` |
| `messages` | **Very High** | 7 content types, 5 statuses, JSON payloads | Largest table. **Ordered UUIDs** (`Str::orderedUuid()`) for InnoDB clustered index perf. Composite index `(conversation_id, created_at)` |
| `message_reactions` | Medium | FK to message | Direct port |
| `whatsapp_configs` | Low | Encrypted token, unique phone_number_id | `Crypt::encrypt()` for access_token. Unique `(account_id, phone_number_id)` |
| `message_templates` | Medium | JSON buttons, sample values, Meta status | JSON cast for `buttons`, `sample_values`. Status enum. |
| `pipelines` / `pipeline_stages` / `deals` | Medium | Positional ordering, currency decimal | `DECIMAL(12,2)` for deal value. Position `INT` with reorder logic. |
| `broadcasts` / `broadcast_recipients` | Medium–High | Delivery lock timestamp, JSON template_params | Lock column `DATETIME NULL` for concurrent resume protection |
| `automations` / `automation_steps` | Medium | Nested tree (parent_id + branch), JSON configs | Self-referential FK. JSON cast for `step_config`, `trigger_config` |
| `automation_logs` | Medium | JSON step results | JSON cast for `steps_executed` |
| `automation_pending_waits` | Low | Scheduled future execution | `execute_at` indexed for cron drain query |
| `flows` / `flow_nodes` / `flow_edges` / `flow_runs` | Medium | Graph structure, JSON node configs, runtime state | JSON casts. Composite indexes on `(flow_id, position)` |
| `quick_replies` | Low | JSON interactive_payload | Direct port |
| `api_keys` | Low | SHA-256 hashed key, JSON scopes | Direct port. Sanctum-compatible auth middleware. |
| `notifications` | Medium | FK to conversation, contact, actor | Direct port |
| `webhook_endpoints` | Low | HMAC secret (encrypted) | `Crypt::encrypt()` for secret |
| `ai_configs` | Low | Encrypted provider key, per-account settings | `Crypt::encrypt()` for provider_key |
| `ai_knowledge_entries` | Low | Content chunks, optional embedding vector | **Drop embedding column** in MySQL migration. FTS index on `content`. Vector search deferred. |
| `member_presence` | Low | Ephemeral, TTL-based | Direct port. Reverb presence channels may replace DB-backed presence. |

### 4.3 Data Integrity Constraints & Transformations

| Concern | Transformation Required |
|---|---|
| **UUID Primary Keys** | Use `Str::orderedUuid()` (UUID v7-like) for new rows → InnoDB-friendly ordered inserts. Existing UUIDs imported as-is via `CHAR(36)` columns. |
| **Encrypted fields** | Re-encrypt `whatsapp_config.access_token`, `ai_config.provider_key`, `webhook_endpoint.secret` using Laravel `Crypt` (AES-256-CBC). Write a one-time artisan command that decrypts with the old GCM key and re-encrypts with Laravel's `APP_KEY`. |
| **JSON columns** | MySQL 8 native JSON. Eloquent `$casts = ['column' => 'array']` or `'json'`. |
| **Phone normalization** | Postgres trigger → Laravel model mutator: `setPhoneAttribute()` strips non-digits, stores in `phone_normalized`. |
| **RLS → stancl/tenancy** | Every table with `account_id` gets automatic tenant scoping via stancl's single-database mode. No manual global scopes needed. |
| **`auth.users` merge** | Supabase `auth.users` (id, email, encrypted_password, metadata) + `profiles` (full_name, avatar_url, role, beta_features) → single `users` table. Passwords must be re-hashed (Supabase uses bcrypt, Laravel uses bcrypt by default — compatible if same hash). |
| **Postgres enums** | MySQL `ENUM()` columns or `VARCHAR` with app-level validation. Use PHP Enums (8.1+) in Eloquent casts. |
| **Postgres `text[]`** | MySQL has no array type. Store as JSON array or separate table. `beta_features text[]` → `JSON` column. |
| **`pgvector` embeddings** | **Dropped** from MySQL schema. Embedding column omitted. MySQL FTS handles knowledge base search in Phase 7. Semantic search is Phase 12. |
| **Supabase Realtime publications** | Removed. Replaced by Laravel Events → Reverb broadcast on model changes. |
| **Supabase Storage** | Files moved to Laravel Storage disk. URL references updated via migration script. |
| **Stored procedures / RPCs** | Reimplemented as Laravel Service methods (PHP). No MySQL stored procedures. |

### 4.4 Migration Approach: Phased (Module-by-Module)

> [!TIP]
> Each phase produces a working, testable subsystem before the next begins. Rollback is limited to the current phase.

```mermaid
graph LR
    P1["Phase 1: Auth + Tenancy"] --> P2["Phase 2: Contacts"]
    P2 --> P3["Phase 3: WhatsApp Core"]
    P3 --> P4["Phase 4: Templates + Broadcasts"]
    P4 --> P5["Phase 5: Pipelines + Deals"]
    P5 --> P6["Phase 6: Automations + Flows"]
    P6 --> P7["Phase 7: AI (FTS only)"]
    P7 --> P8["Phase 8: API + Webhooks"]
    P8 --> P9["Phase 9: Frontend"]
    P9 --> P10["Phase 10: Optimization"]
    P10 --> P11["Phase 11: Security"]
```

**For existing production data migration** (if applicable):

| Step | Action | Tool |
|---|---|---|
| 1 | Export from Supabase Postgres | `pg_dump --data-only --format=plain` per table |
| 2 | Transform | Artisan command: re-key UUIDs if needed, re-encrypt tokens, normalize phones, merge auth.users+profiles, drop pgvector columns |
| 3 | Import into MySQL | Laravel seeders or `LOAD DATA INFILE` for large tables (messages, broadcast_recipients) |
| 4 | Validate | Row counts, FK integrity check, spot-check encrypted fields decrypt correctly, test login with migrated credentials |

---

## 5. Refactoring Scope Details

### 5.1 Code Optimization Goals

1. **Database Query Performance**
   - Replace Supabase REST-over-HTTP calls with Eloquent ORM (direct MySQL wire protocol — 10-50x faster per query)
   - Eager loading (`with()`) to eliminate N+1 on: inbox conversations→contact→tags, pipeline→stages→deals→contact, broadcast→recipients→contact
   - Composite indexes targeting hot paths (see Schema Summary above)
   - MySQL query cache + Laravel model caching (Redis) for dashboard aggregations

2. **Background Processing via Laravel Queue (Redis)**
   - Broadcast fan-out: `BroadcastDeliveryJob` — chunked dispatch, rate-limited (Meta API limit: ~80 msgs/sec), retriable
   - Automation engine: `RunAutomationJob` — queued per trigger event, isolated execution per automation
   - Webhook delivery: `DeliverWebhookJob` — exponential backoff retry (3 attempts, 10s/30s/120s)
   - Media mirroring: `MirrorInboundMediaJob` — download from Meta CDN, upload to Laravel Storage
   - Template status sync: `SyncTemplateStatusJob`

3. **Code Structure — Laravel Best Practices**
   - **Controllers**: thin, delegate to services. One controller per resource.
   - **Service classes**: `WhatsAppService`, `AutomationEngine`, `FlowEngine`, `BroadcastService`, `AiService` — all business logic here
   - **Form Requests**: all input validation (no inline `$request->validate()`)
   - **API Resources**: `ContactResource`, `ConversationResource`, `MessageResource`, etc. — consistent JSON shape
   - **Events + Listeners**: decouple side effects. e.g., `MessageReceived` event → `TriggerAutomations` listener + `BroadcastToInbox` listener + `MirrorMedia` listener
   - **DTOs**: typed data transfer between layers (PHP 8.4 readonly classes)
   - **Enums**: `ConversationStatus`, `MessageStatus`, `AccountRole`, `AutomationTriggerType`, `ContentType`, etc. — backed PHP enums with Eloquent cast

4. **Performance Targets**
   - Inbox page load: **< 200ms** (direct MySQL vs current REST-over-HTTP)
   - Webhook POST acknowledgment: **< 100ms** (accept → queue → 200 OK)
   - Broadcast throughput: **1000 recipients/minute** via chunked queued jobs
   - Dashboard load: **< 500ms** (cached aggregations)

### 5.2 Security Review Specification

> [!WARNING]
> The original codebase has strong security primitives (AES-256-GCM, HMAC, RLS, CSP, rate limiting). The Laravel refactor must match or exceed this baseline.

| OWASP Category | Current Implementation | Laravel Implementation |
|---|---|---|
| **SQL Injection** | Parameterized via Supabase client | Eloquent ORM (parameterized by default). Raw queries only via `DB::select()` with `?` bindings. Zero raw string interpolation. |
| **XSS** | React auto-escaping | React auto-escaping preserved (Inertia renders React). No Blade `{!! !!}` unescaped output. |
| **CSRF** | Next.js middleware (limited) | Laravel `VerifyCsrfToken` middleware (built-in). Inertia handles CSRF headers automatically. |
| **Authentication** | Supabase Auth (JWT + cookies) | Laravel session auth (encrypted cookies) + Sanctum API tokens. Password hashing via bcrypt (Argon2id option). |
| **Authorization** | RLS policies per table | stancl/tenancy auto-scoping + Laravel Policies per model + `hasMinRole()` gate. Every controller action calls `$this->authorize()`. |
| **Secrets Encryption** | AES-256-GCM (custom `encryption.ts`) | Laravel `Crypt::encryptString()` / `decryptString()`. Custom GCM wrapper available for migration compatibility. |
| **Webhook Verification** | HMAC-SHA256 per Meta spec | `VerifyMetaWebhookSignature` middleware — identical HMAC-SHA256 with `META_APP_SECRET`. |
| **Rate Limiting** | Custom `rate-limit.ts` (7.5KB) | Laravel `RateLimiter` facade. Config in `RouteServiceProvider`: login (5/min), API (60/min), webhook (no limit but signature-verified), broadcast send (10/min). |
| **SSRF** | Custom `ssrf.ts` (3.4KB) | `SsrfGuard` service: validate outbound webhook URLs against private IP ranges (10.x, 172.16-31.x, 192.168.x, 127.x, ::1, link-local). DNS rebinding protection via pre-resolution. |
| **CSP Headers** | `next.config.ts` security headers | `SecurityHeaders` middleware: `Content-Security-Policy`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Strict-Transport-Security`, `Referrer-Policy`. Or `spatie/laravel-csp`. |
| **Mass Assignment** | N/A (no ORM in Next.js) | Eloquent `$fillable` on every model. No `$guarded = []`. |
| **File Upload** | Supabase Storage policies | Laravel validation: `mimes:jpg,png,pdf,ogg,mp4`, `max:10240`. Stored outside public root. Served via signed URLs or controller with auth check. |
| **API Key Security** | SHA-256 hashed, scoped | Identical: store `hash('sha256', $plainKey)`. Match on lookup. Scope enum validation. |

---

## 6. Detailed Task Breakdown

> **Total estimated effort: 35–47 developer-days**

### Phase 1: Project Scaffolding & Foundation
**Estimated effort: 3–4 days** · **Verification gate: ✅ Multi-user, multi-account auth working**

- [ ] **1.1** Initialize Laravel 12 project: `laravel new wacrm --stack=react` (Breeze + Inertia + React)
- [ ] **1.2** Install and configure packages:
  - `stancl/tenancy` (single-database mode, `account_id` column)
  - `laravel/reverb` (WebSocket server)
  - `laravel/sanctum` (API token auth)
  - `pestphp/pest` (testing)
  - `larastan/larastan` (PHPStan for Laravel)
  - `laravel/pint` (code style)
- [ ] **1.3** Configure MySQL connection, Redis for queue/cache/session, `.env` template with all required variables
- [ ] **1.4** Create `users` migration — merges Supabase `auth.users` + `profiles`:
  ```
  id (ordered UUID), email, password, full_name, avatar_url,
  account_id (FK), account_role (enum: owner|admin|agent|viewer),
  beta_features (JSON), email_verified_at, remember_token, timestamps
  ```
- [ ] **1.5** Create `accounts` migration: `id, name, owner_user_id (FK), timestamps`
- [ ] **1.6** Create `account_members` migration: `id, account_id, user_id, role (enum), joined_at, timestamps` — composite unique `(account_id, user_id)`
- [ ] **1.7** Create `account_invitations` migration: `id, account_id, role, created_by_user_id, label, token_hash (SHA-256), expires_at, accepted_at, accepted_by_user_id, timestamps`
- [ ] **1.8** Configure stancl/tenancy: `Account` as tenant model, `account_id` tenant column, automatic scoping on all tenant models
- [ ] **1.9** `User` model: relationships (`account`, `memberOf`), `AccountRole` PHP enum cast, password hashing
- [ ] **1.10** `Account` model: relationships (`owner`, `members`, `invitations`), tenant implementation
- [ ] **1.11** `AccountRole` PHP enum: `Owner`, `Admin`, `Agent`, `Viewer` with `hasMinRole(AccountRole $required): bool` method
- [ ] **1.12** Laravel Policies: `AccountPolicy`, `MemberPolicy`, `InvitationPolicy` — enforce role hierarchy
- [ ] **1.13** `AccountService`: create account on registration (auto-assign owner), transfer ownership
- [ ] **1.14** `InvitationService`: create invite (generate token, hash, store), accept invite (validate token, join account, set role)
- [ ] **1.15** Auth controllers: customize Breeze login/register to auto-create account; add `/join/{token}` route
- [ ] **1.16** Middleware: `EnsureAuthenticated`, `EnsureHasAccount`, `EnsureMinRole:admin`
- [ ] **1.17** Reverb configuration: install, configure `.env` Reverb vars, verify WebSocket connection from React client via Laravel Echo

**Verification**:
```
Register user → account auto-created (owner) →
Invite teammate by link → teammate signs up → accepts invite (agent role) →
Owner promotes to admin → verify role-gated routes →
Transfer ownership → verify old owner demoted
```

---

### Phase 2: Contacts Module
**Estimated effort: 2–3 days** · **Verification gate: ✅ Full contacts CRUD with tags, custom fields, CSV import**

- [ ] **2.1** Migrations: `contacts`, `tags`, `contact_tags`, `custom_fields`, `contact_custom_values`, `contact_notes`
- [ ] **2.2** Eloquent models with relationships, JSON casts, tenant scoping:
  - `Contact`: belongsTo `Account`, hasMany `Tags` (M2M via `contact_tags`), hasMany `CustomValues`, hasMany `Notes`
  - Phone normalization mutator: `setPhoneAttribute()` strips non-digits → `phone_normalized`
  - Unique compound index: `(account_id, phone_normalized)`
- [ ] **2.3** `ContactController`: index (paginated, searchable, filterable by tag), show, store, update, destroy
- [ ] **2.4** `ContactImportService`: CSV parsing, column mapping, deduplication (match on `phone_normalized` per account), batch upsert
- [ ] **2.5** `TagController`: CRUD, attach/detach from contacts
- [ ] **2.6** `CustomFieldController`: CRUD per account. `ContactCustomValueController`: set/update values on a contact
- [ ] **2.7** `ContactNoteController`: CRUD (scoped to contact)
- [ ] **2.8** Form Requests: `StoreContactRequest`, `UpdateContactRequest`, `ImportContactsRequest`, `StoreTagRequest`, `StoreCustomFieldRequest`
- [ ] **2.9** API Resources: `ContactResource` (with optional nested tags, custom values), `TagResource`, `CustomFieldResource`
- [ ] **2.10** Pest tests: contact CRUD, dedup on import, tag filtering, custom field values, tenant isolation (cannot see other account's contacts)

**Verification**:
```
Create contact → add tags → set custom fields → add notes →
Import CSV (50 rows, some duplicates) → verify dedup →
Filter by tag → search by name/phone → verify pagination →
Switch to second account → verify zero contacts visible
```

---

### Phase 3: WhatsApp Core
**Estimated effort: 5–6 days** · **Verification gate: ✅ Inbound webhooks processed, messages sent, real-time updates flowing**

- [ ] **3.1** Migrations: `whatsapp_configs`, `conversations`, `messages`, `message_reactions`
- [ ] **3.2** Models:
  - `WhatsAppConfig`: encrypted `access_token` via `Crypt`, unique `(account_id, phone_number_id)`
  - `Conversation`: `ConversationStatus` enum cast, relationships to contact + messages + assigned agent. Composite index `(account_id, status, last_message_at)`
  - `Message`: `ContentType` enum, `MessageStatus` enum, `SenderType` enum, JSON casts for `interactive_payload`. **Ordered UUID PK**. Composite index `(conversation_id, created_at)`
  - `MessageReaction`: FK to message
- [ ] **3.3** `MetaApiService` — port `meta-api.ts` (36KB):
  - `sendTextMessage()`, `sendMediaMessage()`, `sendTemplateMessage()`, `sendInteractiveMessage()`
  - `uploadMedia()`, `getMediaUrl()`, `downloadMedia()`
  - `resumableUpload()` — for template header images
  - `registerPhoneNumber()`, `subscribeApp()`
  - HTTP client: Laravel `Http` facade with timeout, retry, error handling
- [ ] **3.4** `SendMessageService` — port `send-message.ts` (17KB):
  - Unified `send()` method: resolves config, builds payload, calls MetaApiService, stores `Message` row, broadcasts event
  - Handles: text, image, document, audio, video, template, interactive (buttons/lists)
  - Reply-to support (`reply_to_message_id`)
- [ ] **3.5** `WhatsAppWebhookController`:
  - `verify()` — GET handler for Meta webhook verification (verify token check)
  - `handle()` — POST handler: validate HMAC-SHA256 → return 200 immediately → dispatch `ProcessWebhookJob`
- [ ] **3.6** `VerifyMetaSignature` middleware: compute `hash_hmac('sha256', $payload, $metaAppSecret)`, compare with `X-Hub-Signature-256` header
- [ ] **3.7** `ProcessWebhookJob` (queued):
  - Route by entry type: `messages` → `handleInboundMessage()`, `statuses` → `handleStatusUpdate()`, `message_template_status_update` → `handleTemplateStatus()`
  - Inbound message: resolve contact (find or create), resolve conversation, store message, fire `MessageReceived` event
  - Status update: find message by `wamid`, update status enum, fire `MessageStatusUpdated` event
  - Reactions: store `MessageReaction`, fire event
- [ ] **3.8** `ConversationResolverService` — port `resolve-conversation.ts`:
  - Find existing conversation for `(account_id, contact phone)` or create new one
  - Auto-create contact if first inbound from unknown number
  - Dedup: handle race condition where two webhooks arrive simultaneously for same new contact
- [ ] **3.9** `MirrorInboundMediaJob` (queued) — port `mirror-inbound-media.ts`:
  - Download media from Meta CDN (using temporary URL from `getMediaUrl()`)
  - Upload to Laravel Storage disk (local/S3)
  - Update `Message.media_url` to local path
  - Respect `whatsapp_config.mirror_inbound_media` toggle
- [ ] **3.10** `PhoneUtils` helper class — port `phone-utils.ts`: normalize, format, validate
- [ ] **3.11** `InteractiveMessageBuilder` — port `interactive.ts`: construct button/list payloads conforming to Meta spec
- [ ] **3.12** `WhatsAppConfigController`: CRUD config (save token encrypted, test connection, register phone)
- [ ] **3.13** Laravel Events + Broadcasting:
  - `MessageReceived` → broadcast on private channel `conversation.{id}` via Reverb
  - `MessageStatusUpdated` → broadcast status change
  - `ConversationUpdated` → broadcast for inbox list refresh
- [ ] **3.14** Pest tests: webhook signature verification (valid/invalid), inbound message processing, conversation resolution, message sending (mocked Meta API), media mirroring, tenant isolation

**Verification**:
```
Save WhatsApp config (token encrypted in DB) →
Register phone with Meta → verify webhook URL with Meta →
Receive inbound message → contact auto-created → conversation opened →
Message appears in DB with correct content_type →
Send reply → Meta API called → message stored with 'sent' status →
Receive status webhook → message status updated to 'delivered' →
React client receives Reverb event → inbox updates in real-time →
Inbound image message → media mirrored to Storage →
Second account's webhook → verify tenant isolation
```

---

### Phase 4: Templates & Broadcasts
**Estimated effort: 3–4 days** · **Verification gate: ✅ Template lifecycle + broadcast delivery + status tracking**

- [ ] **4.1** Migrations: `message_templates` (with JSON `buttons`, `sample_values`, `MessageTemplateStatus` enum), `broadcasts`, `broadcast_recipients` (with `delivery_locked_at`, JSON `template_params`)
- [ ] **4.2** `TemplateValidatorService` — port `template-validators.ts` (11KB): name rules, body variable validation, button rules, header rules, category constraints
- [ ] **4.3** `TemplateBodyBuilder` — port `template-body.ts` (7KB): variable extraction `{{1}}`, sample value management
- [ ] **4.4** `TemplateComponentAssembler` — port `template-components.ts` (5KB): build Meta API component array from DB row
- [ ] **4.5** `TemplateHeaderHandleService` — port `template-header-handle.ts` (4KB): resumable upload for image headers
- [ ] **4.6** `TemplateSubmissionService`: submit to Meta, handle response, update status + `meta_template_id`
- [ ] **4.7** `TemplateWebhookHandler` — port `template-webhook.ts` (7KB): process `message_template_status_update` events from Meta, update local status
- [ ] **4.8** `TemplateSendBuilder` — port `template-send-builder.ts` (9KB): construct per-recipient send payload with variable substitution
- [ ] **4.9** `MessageTemplateController`: CRUD, submit, sync status
- [ ] **4.10** `BroadcastController`: CRUD, plan recipients (audience filter by tags/contact attributes), send
- [ ] **4.11** `BroadcastDeliveryJob` — port `broadcast-core.ts` (13KB):
  - Chunked dispatch (50 recipients per chunk)
  - Rate limiting (respect Meta's throughput limits)
  - Per-recipient variable substitution via `TemplateSendBuilder`
  - Update `sent_count`, `failed_count` incrementally
  - Fire `BroadcastProgressUpdated` event for real-time UI
- [ ] **4.12** `BroadcastResumeJob` — port `broadcast-resume.ts` (9KB):
  - Claim delivery lock (`UPDATE ... WHERE delivery_locked_at IS NULL`)
  - Resume from last successful recipient
  - Idempotent: skip already-sent recipients (check `whatsapp_message_id IS NOT NULL`)
- [ ] **4.13** Broadcast status tracking: webhook handler updates `broadcast_recipients.status` on delivery/read/reply callbacks
- [ ] **4.14** Pest tests: template validation rules, submission (mocked Meta), broadcast delivery (mocked), resume after partial failure, concurrent resume protection

**Verification**:
```
Create template → validate → submit to Meta (mocked) → status = PENDING →
Webhook fires → status = APPROVED →
Create broadcast → select audience by tag → plan 100 recipients →
Send broadcast → BroadcastDeliveryJob processes chunks →
Simulate failure at recipient #50 → resume → completes from #51 →
Webhook status updates flow → recipient statuses update →
Real-time progress updates displayed
```

---

### Phase 5: Sales Pipelines & Deals
**Estimated effort: 1–2 days** · **Verification gate: ✅ Kanban pipeline CRUD with deal management**

- [ ] **5.1** Migrations: `pipelines`, `pipeline_stages` (with `position INT`, `color`), `deals` (with `DECIMAL(12,2) value`, `DealStatus` enum, `assigned_to`, FK to contact/conversation)
- [ ] **5.2** Models with relationships: Pipeline hasMany Stages (ordered by position), Stage hasMany Deals, Deal belongsTo Contact/Conversation/Assignee
- [ ] **5.3** `PipelineController`: CRUD pipelines. `PipelineStageController`: CRUD stages, reorder (batch position update)
- [ ] **5.4** `DealController`: CRUD, move between stages (update `stage_id`), assign to team member, link to conversation
- [ ] **5.5** `CurrencyService` — port `currency.ts` (4KB): formatting, symbol lookup, account default currency
- [ ] **5.6** Form Requests + API Resources for all pipeline/stage/deal operations
- [ ] **5.7** Pest tests: pipeline lifecycle, deal stage movement, currency formatting, tenant isolation

**Verification**:
```
Create pipeline "Sales" → add stages (Lead, Qualified, Proposal, Won, Lost) →
Reorder stages → create deal linked to contact →
Move deal from Lead → Qualified → verify updated_at changes →
Assign deal to agent → link to conversation →
Verify formatted currency display
```

---

### Phase 6: Automations & Flows Engine
**Estimated effort: 5–7 days** · **Verification gate: ✅ All trigger types fire, all step types execute, flows traverse graph, wait steps drain**

- [ ] **6.1** Migrations: `automations`, `automation_steps` (self-referential `parent_step_id`, `branch` enum), `automation_logs` (JSON `steps_executed`), `automation_pending_waits` (indexed `execute_at`)
- [ ] **6.2** Migrations: `flows`, `flow_nodes` (JSON `config`, `position`), `flow_edges` (source/target node + handle), `flow_runs` (JSON `state`, status enum)
- [ ] **6.3** `AutomationEngine` service — port `engine.ts` (32KB):
  - `evaluate(TriggerType, context)`: find matching active automations for account, check trigger conditions
  - `execute(Automation, context)`: walk step tree, execute each step, handle branching (condition → yes/no paths)
  - `matchesKeyword()`, `matchesTrigger()` helper methods
  - Dispatch as `RunAutomationJob` (queued) to avoid blocking webhook response
- [ ] **6.4** Step executor methods (within engine or separate `StepExecutor` classes):
  - `executeSendMessage()` — call `SendMessageService`
  - `executeSendButtons()` / `executeSendList()` — call `SendMessageService` with interactive payload
  - `executeSendTemplate()` — call `SendMessageService` with template
  - `executeAddTag()` / `executeRemoveTag()` — attach/detach tag on contact
  - `executeAssignConversation()` — update `assigned_agent_id` (specific or round-robin)
  - `executeUpdateContactField()` — update contact column or custom field value. Supports `{{ vars }}` interpolation.
  - `executeCreateDeal()` — create deal in specified pipeline/stage
  - `executeWait()` — insert row into `automation_pending_waits` with computed `execute_at`. Stop current execution.
  - `executeCondition()` — evaluate subject (contact_field, tag_presence, message_content, time_of_day) → return branch (yes/no)
  - `executeSendWebhook()` — dispatch `DeliverWebhookJob`
  - `executeCloseConversation()` — set conversation status to 'closed'
- [ ] **6.5** `DrainAutomationWaitsCommand` (artisan command, scheduled every minute):
  - Query `automation_pending_waits WHERE execute_at <= now()`
  - For each: resume automation execution from the wait step's next sibling
  - Delete processed wait rows
- [ ] **6.6** `AutomationValidatorService` — port `validate.ts` (8KB): structural checks (at least one step, valid step configs, no orphaned branches)
- [ ] **6.7** `AutomationController`: CRUD, activate/deactivate, view logs
- [ ] **6.8** `FlowEngine` service — port `flows/engine.ts` (42KB):
  - `start(Flow, triggerContext)`: create FlowRun, traverse from trigger node
  - `dispatch(FlowRun, Node)`: execute current node, determine next edge(s), recurse
  - State machine: track current node, completed nodes, variable context
  - Node types: trigger, send_message, send_buttons, send_list, send_template, condition, wait, delay, webhook, tag, assign, close, end
- [ ] **6.9** `FlowValidatorService` — port `flows/validate.ts` (25KB): graph structure validation, orphaned nodes, missing edges, node config checks, cycle detection
- [ ] **6.10** `FlowEdgeRouter` — port `flows/edges.ts` (14KB): determine next node based on edge conditions (default, keyword match, button reply, fallback)
- [ ] **6.11** `FlowFallbackHandler` — port `flows/fallback.ts` (3KB): handle unmatched inputs in interactive nodes
- [ ] **6.12** `FlowMetaSendService` — port `flows/meta-send.ts` (15KB): build and send WhatsApp messages from flow node configs
- [ ] **6.13** `FlowController`: CRUD, activate/deactivate, view runs
- [ ] **6.14** Event listeners to trigger automations + flows:
  - `MessageReceived` → `TriggerAutomationsListener` + `TriggerFlowsListener`
  - `ContactCreated` → trigger `new_contact_created` automations
  - `TagAdded` → trigger `tag_added` automations
  - `ConversationAssigned` → trigger `conversation_assigned` automations
- [ ] **6.15** Execution logging: `AutomationLog` with per-step results (success/skipped/failed + detail)
- [ ] **6.16** Pest tests: each trigger type, each step type, condition branching, wait + drain, flow graph traversal, validation rules, concurrent execution safety

**Verification**:
```
Create automation: trigger=keyword_match("hello"), steps=[send_message("Hi!"), add_tag("greeted")] →
Send inbound "hello" → automation fires → reply sent → tag added → log recorded →
Create automation with wait step (5 minutes) → trigger → wait row created →
Run drain command → execution resumes after wait →
Create automation with condition (has tag?) → yes branch → no branch → both paths verified →
Create flow with branching graph → trigger → traverses correct path →
Flow with interactive buttons → customer taps button → correct edge followed →
Deactivate automation → trigger again → no execution
```

---

### Phase 7: AI Assistant & Knowledge Base
**Estimated effort: 2–3 days** · **Verification gate: ✅ AI draft replies, auto-reply bot, knowledge base search (FTS)**

> [!NOTE]
> This phase ships with **MySQL full-text search only**. Semantic vector search (embeddings) is deferred to a post-migration Phase 12 using an external vector store.

- [ ] **7.1** Migrations: `ai_configs` (encrypted `provider_key`, `provider` enum, per-account settings: model, system prompt, auto-reply toggle, per-conversation cap), `ai_knowledge_entries` (account_id, title, content TEXT with FULLTEXT index, chunks JSON — **no embedding column**)
- [ ] **7.2** `AiConfig` model: encrypted `provider_key` via `Crypt`. Relationships to account.
- [ ] **7.3** `AiProviderInterface` — abstraction for LLM providers:
  - `generateReply(string $systemPrompt, array $messages, array $options): string`
  - `OpenAiProvider` — port from `providers/openai.ts`: HTTP calls to OpenAI API
  - `AnthropicProvider` — port from `providers/anthropic.ts`: HTTP calls to Anthropic API
  - Factory: `AiProviderFactory::make(AiConfig $config): AiProviderInterface`
- [ ] **7.4** `AiGenerateService` — port `generate.ts`: assemble conversation context (last N messages), build system prompt (with knowledge base results), call provider, return draft
- [ ] **7.5** `AiContextBuilder` — port `context.ts`: format recent messages into provider-compatible message array
- [ ] **7.6** `AiAutoReplyService` — port `auto-reply.ts` (8KB):
  - Check: auto-reply enabled for account? conversation not disabled? reply count < cap?
  - Generate reply → send via `SendMessageService` (sender_type='bot', ai_generated=true)
  - Increment `conversation.ai_reply_count`
  - Handoff logic: if model returns handoff signal, set `ai_autoreply_disabled=true`, write `ai_handoff_summary`
- [ ] **7.7** `AiKnowledgeService` — port `knowledge.ts` (5KB):
  - CRUD knowledge entries
  - `search(string $query, int $accountId): Collection` — MySQL `MATCH ... AGAINST` full-text search
  - `ChunkService` — port `chunk.ts`: split long documents into searchable chunks
- [ ] **7.8** `AiController`: configure AI settings, manage knowledge entries
- [ ] **7.9** `AiReplyController`: `POST /conversations/{id}/ai-draft` → returns draft text. `POST /conversations/{id}/ai-send` → auto-sends.
- [ ] **7.10** `AiUsageService` — port `usage.ts`: track token usage per account (optional, for future billing)
- [ ] **7.11** Listener: `MessageReceived` → `AutoReplyListener` (runs after automations, checks if auto-reply should fire)
- [ ] **7.12** Pest tests: provider abstraction (mocked HTTP), draft generation with knowledge context, auto-reply cap enforcement, handoff, FTS search relevance

**Verification**:
```
Configure OpenAI key (saved encrypted) → add knowledge entries (FAQ docs) →
Open conversation → click "AI Draft" → draft uses knowledge base context →
Enable auto-reply (cap: 3 per conversation) → receive inbound → bot replies →
After 3 auto-replies → bot stops → handoff summary written →
Re-enable → counter resets → test with Anthropic provider →
FTS search: add entry about "refund policy" → search "refund" → entry found
```

---

### Phase 8: Public API, Webhooks & Supporting Features
**Estimated effort: 3–4 days** · **Verification gate: ✅ Full API v1 functional, outbound webhooks firing, notifications + quick replies working**

- [ ] **8.1** Migrations: `api_keys` (hashed key, JSON scopes, last_used_at), `webhook_endpoints` (URL, encrypted secret, events JSON, active toggle), `notifications` (type enum, read_at), `quick_replies` (kind enum, JSON interactive_payload)
- [ ] **8.2** `ApiKeyService` — port `api-keys/keys.ts` + `store.ts`:
  - `generate()`: create random key, hash with SHA-256, store hash, return plaintext once
  - `authenticate(string $key)`: hash presented key, lookup, validate scopes
  - `revoke(string $id)`: soft-delete or hard-delete
- [ ] **8.3** `ApiKeyScopeEnum` — port `api-keys/scopes.ts`: define permission scopes (contacts:read, contacts:write, conversations:read, messages:write, broadcasts:read, broadcasts:write, etc.)
- [ ] **8.4** `AuthenticateApiKey` middleware: extract `Authorization: Bearer <key>`, authenticate via `ApiKeyService`, set tenant context, validate scope for current route
- [ ] **8.5** API v1 Controllers (under `routes/api.php`, prefix `/api/v1`):
  - `Api\V1\ContactController`: index, show, store, update, destroy
  - `Api\V1\ConversationController`: index, show
  - `Api\V1\MessageController`: index (scoped to conversation), send
  - `Api\V1\BroadcastController`: index, show, create, send
  - `Api\V1\WebhookEndpointController`: index, store, update, destroy
  - `Api\V1\MeController`: show current account info
- [ ] **8.6** API Resources: `V1\ContactResource`, `V1\ConversationResource`, `V1\MessageResource`, `V1\BroadcastResource`
- [ ] **8.7** `OutboundWebhookService` — port `webhooks/deliver.ts` + `sign.ts` + `ssrf.ts`:
  - `dispatch(WebhookEndpoint, event, payload)`: validate URL (SSRF guard), sign payload (HMAC-SHA256), dispatch `DeliverWebhookJob`
  - `DeliverWebhookJob`: POST to endpoint URL with signature header, retry 3x with exponential backoff
  - `SsrfGuard`: resolve DNS, block private/internal IPs, block redirects to private IPs
- [ ] **8.8** `WebhookEventService` — port `webhooks/events.ts`: define event types (`message.received`, `message.sent`, `contact.created`, `broadcast.sent`, etc.), match against endpoint subscriptions
- [ ] **8.9** Event listeners: fire outbound webhooks on relevant model events
- [ ] **8.10** `NotificationController`: index (paginated), mark-as-read, mark-all-read
- [ ] **8.11** `NotificationService`: create notifications on conversation assignment (fire from `ConversationAssigned` event listener)
- [ ] **8.12** `QuickReplyController`: CRUD for text and interactive quick replies (account-scoped)
- [ ] **8.13** `PresenceService` — port `presence.ts`: track agent online/offline via Reverb presence channels. Optional DB-backed fallback for persistence.
- [ ] **8.14** Pest tests: API key auth (valid/invalid/revoked/wrong-scope), each v1 endpoint, webhook delivery (mocked), SSRF blocking, notification lifecycle

**Verification**:
```
Generate API key (scopes: contacts:read, messages:write) →
GET /api/v1/contacts → 200 with paginated results →
POST /api/v1/messages (send) → 200, message sent →
GET /api/v1/contacts with revoked key → 401 →
GET /api/v1/broadcasts (no scope) → 403 →
Create webhook endpoint (subscribe: message.received) →
Receive inbound message → webhook fires → POST to endpoint with HMAC signature →
Webhook URL pointing to 192.168.1.1 → SSRF blocked →
Assign conversation to agent → notification created → agent sees in notification panel →
Create quick reply → use in inbox send bar
```

---

### Phase 9: Frontend Migration (Inertia.js + React)
**Estimated effort: 6–8 days** · **Verification gate: ✅ All pages functional, real-time updates via Reverb, responsive design**

> [!NOTE]
> This phase migrates the existing React components from Next.js to Inertia.js. The strategy is **adapt, not rewrite**: most component logic stays intact; the data-fetching layer changes from Supabase client calls to Inertia page props.

- [ ] **9.1** Project structure setup:
  - `resources/js/Pages/` — Inertia page components (one per route)
  - `resources/js/Components/` — shared components (port from `src/components/`)
  - `resources/js/Layouts/` — dashboard shell layout
  - `resources/js/hooks/` — port custom React hooks
  - `resources/js/lib/` — client-side utilities (currency formatting, date formatting, etc.)
  - `resources/js/types/` — TypeScript interfaces (port from `src/types/index.ts`)
- [ ] **9.2** Install frontend dependencies:
  ```
  npm install @xyflow/react @dnd-kit/core @dnd-kit/sortable @dnd-kit/utilities
  npm install recharts lucide-react sonner class-variance-authority clsx tailwind-merge
  npm install date-fns opus-recorder laravel-echo pusher-js
  ```
- [ ] **9.3** Configure Tailwind CSS v4, shadcn/ui components (port `components.json` config)
- [ ] **9.4** `DashboardLayout` component — port `dashboard-shell.tsx`: sidebar nav, top bar, themed toaster, responsive shell
- [ ] **9.5** **Auth pages** (already scaffolded by Breeze): customize login, register, forgot-password styling to match WACRM brand
- [ ] **9.6** **Dashboard page** — port analytics: response time chart, daily volume, pipeline value, activity feed. Data via Inertia props from `DashboardController`.
- [ ] **9.7** **Inbox page** — port conversation list + message thread:
  - Conversation list (left panel): status filter, search, unread badges, contact avatar
  - Message thread (right panel): message bubbles, sender indicators, timestamps, media display, interactive button/list rendering
  - Send bar: text input, media upload, template picker, quick reply picker, AI draft button
  - **Real-time via Laravel Echo**: subscribe to `private-conversation.{id}`, listen for `MessageReceived`, `MessageStatusUpdated`, `ConversationUpdated` events
  - Voice message recording (opus-recorder)
- [ ] **9.8** **Contacts page** — port table view + detail panel:
  - Paginated table with search, tag filter columns
  - Detail slide-over: contact info, tags (add/remove), custom fields, notes, linked conversations
  - CSV import modal with column mapping UI
- [ ] **9.9** **Pipelines page** — port Kanban board:
  - Pipeline selector, stage columns, deal cards
  - Drag-and-drop via @dnd-kit (port existing DnD logic)
  - Deal detail modal: edit fields, assign, link to contact/conversation
- [ ] **9.10** **Broadcasts page** — port create/manage/track:
  - Broadcast list with status badges
  - Create wizard: select template → configure variables → select audience → preview → send
  - Detail view: recipient table with per-recipient status tracking, progress bar
- [ ] **9.11** **Automations page** — port visual builder:
  - Automation list (active/inactive toggle)
  - Builder: trigger selector + step chain editor (add/remove/reorder steps, configure each)
  - Condition branching UI (yes/no paths)
  - Log viewer
- [ ] **9.12** **Flows page** — port React Flow graph builder:
  - Flow list
  - Visual editor: React Flow canvas with custom node types, edge connections, node configuration panels
  - **This is the most complex UI** — React Flow components from the original can be adapted with minimal changes since we're staying on React
- [ ] **9.13** **Settings pages** — port all settings tabs:
  - WhatsApp configuration (connect, test, register)
  - Team members (invite, manage roles, remove, transfer ownership)
  - API keys (generate, view scopes, revoke)
  - AI Assistant (configure provider key, model, system prompt, auto-reply settings, knowledge base)
  - Account settings (name, default currency)
  - Profile settings (avatar upload, email, password change)
- [ ] **9.14** **Notifications panel** — dropdown or page with unread/read notifications
- [ ] **9.15** **Join/Invite page** (`/join/{token}`) — accept invitation UI
- [ ] **9.16** Internationalization: port `messages/` locale files to Laravel `lang/` directory. Use `useLaravelReactI18n` or pass translations as Inertia shared props.
- [ ] **9.17** Responsive design pass: verify all pages work on mobile (< 768px), tablet, desktop
- [ ] **9.18** Laravel Echo + Reverb integration:
  - Configure Echo in `resources/js/bootstrap.js` (Reverb broadcaster)
  - Private channels with auth: `Echo.private('conversation.{id}')`, `Echo.private('account.{id}')`
  - Presence channels for agent online status

**Verification**:
```
Navigate every page → verify data loads via Inertia props →
Inbox: send message → appears in real-time (Reverb) → status updates flow →
Contacts: CRUD → import CSV → tags → custom fields all functional →
Pipelines: drag deal between stages → position updates →
Automations: build automation in visual editor → save → activate → trigger works →
Flows: build flow in React Flow editor → save → activate → trigger → graph traverses →
Settings: configure WhatsApp → invite teammate → generate API key →
Mobile: verify responsive layout on all pages →
Multiple tabs: message in one → appears in other (real-time)
```

---

### Phase 10: Code Optimization Test ⚡
**Estimated effort: 2–3 days** · **Verification gate: ✅ Performance report with metrics meeting targets**

> [!IMPORTANT]
> This phase is a dedicated optimization and performance testing cycle. All features must be complete before starting.

- [ ] **10.1** **Database Query Audit**
  - Install Laravel Telescope (dev only) and Laravel Debugbar
  - Navigate every major flow and record query count + duration:
    - Inbox loading (conversation list + first thread)
    - Contact list (paginated, filtered, searched)
    - Dashboard (all aggregation queries)
    - Pipeline Kanban (all stages + deals)
    - Broadcast detail (recipient list)
  - Fix N+1 queries: add missing `with()` eager loads
  - Add missing indexes identified by `EXPLAIN` on slow queries
  - Target: **no page loads > 50 queries**; inbox < 15 queries

- [ ] **10.2** **Queue Performance & Reliability**
  - Load-test broadcast delivery: create broadcast with **1000+ recipients** (mocked Meta API)
  - Measure: total delivery time, jobs/second throughput, Redis memory usage
  - Verify: failed jobs retry correctly, dead-letter handling
  - Test concurrent broadcast resume: two workers claim same broadcast → only one proceeds (delivery lock)
  - Tune queue worker: `--tries=3 --timeout=60 --max-jobs=1000 --sleep=1`
  - Verify automation engine throughput: trigger 100 concurrent automations → all complete correctly

- [ ] **10.3** **Caching Strategy Implementation**
  - Redis cache for:
    - WhatsApp config lookup per account (invalidate on config save): `Cache::remember("wa_config:{$accountId}", 300, ...)`
    - Dashboard stats (5-minute TTL): `Cache::remember("dashboard:{$accountId}", 300, ...)`
    - Template list per account (invalidate on template CUD)
    - API key lookup (invalidate on revoke)
  - Model-level cache invalidation via model observers or events

- [ ] **10.4** **Static Analysis & Code Quality**
  - Run `vendor/bin/phpstan analyse --level=8` — fix all errors
  - Run `vendor/bin/pint` — fix code style
  - Verify every model has correct `$fillable`, `$casts`, `$hidden`
  - Verify every controller action has a Form Request
  - Verify every API controller returns an API Resource
  - Verify no raw SQL without parameter bindings (`grep -r 'DB::raw\|->whereRaw' --include="*.php"`)

- [ ] **10.5** **Benchmark Critical Endpoints**
  - Tool: `ab` (ApacheBench) or `k6`
  - Endpoints to benchmark:
    - `GET /inbox` — target: p95 < 200ms
    - `GET /contacts` — target: p95 < 200ms
    - `GET /dashboard` — target: p95 < 500ms
    - `POST /api/whatsapp/webhook` — target: p95 < 100ms (acknowledge time)
    - `GET /api/v1/contacts` — target: p95 < 150ms
    - `POST /api/v1/messages` — target: p95 < 300ms
  - Run each with 100 concurrent requests, 1000 total
  - Document results in performance report

**Deliverable**: Performance report artifact with query counts, response time percentiles, queue throughput metrics, and cache hit rates.

---

### Phase 11: Comprehensive Security Check 🔒
**Estimated effort: 2–3 days** · **Verification gate: ✅ Security audit report with all checks passed**

> [!CAUTION]
> This phase is a dedicated security audit of the ENTIRE refactored application. No feature work should be pending. Every finding must be documented and resolved.

- [ ] **11.1** **OWASP Top 10 — Automated + Manual Scan**
  - **A01 Broken Access Control**:
    - Test every controller action with: unauthenticated user, wrong account user, insufficient role
    - Verify stancl/tenancy scoping: query contacts/conversations/messages from Account A while authenticated as Account B → must return empty / 403
    - Verify API key scoping: use key with `contacts:read` scope to `POST /api/v1/messages` → 403
    - Verify invite token: use expired token → rejected; use already-accepted token → rejected
  - **A02 Cryptographic Failures**:
    - Verify WhatsApp tokens encrypted at rest, never logged, never in API responses
    - Verify AI keys encrypted at rest
    - Verify API keys stored as SHA-256 hash, plaintext returned only once at creation
    - Verify passwords hashed with bcrypt (cost ≥ 12)
    - Verify `APP_KEY` is set and unique per environment
  - **A03 Injection**:
    - SQL: grep codebase for raw queries, verify all use parameterized bindings
    - XSS: test stored XSS in contact name, message text, template body, automation name, note text → all escaped in React rendering
    - Command injection: verify no `exec()`, `shell_exec()`, `system()` calls
  - **A04 Insecure Design**: review all data flows for business logic flaws (e.g., can agent self-promote to admin? can viewer send broadcasts?)
  - **A05 Security Misconfiguration**:
    - `APP_DEBUG=false` in production
    - `APP_ENV=production`
    - No stack traces in error responses (verify with intentional 500)
    - Directory listing disabled
    - `.env` not accessible via web
  - **A07 Authentication**:
    - Test brute force: 10 rapid login attempts → rate limited (429)
    - Test session fixation: login → verify session ID rotated
    - Test password reset: valid flow + expired token rejection
    - Test remember-me cookie security (encrypted, HTTP-only, secure, same-site)
  - **A08 Data Integrity**:
    - Verify CSRF on all state-changing routes (Inertia handles this, but verify)
    - Verify Meta webhook HMAC verification (send request with tampered signature → 403)
  - **A09 Logging & Monitoring**:
    - Verify security events logged: failed logins, permission denials, webhook signature failures
    - Verify no sensitive data in logs: tokens, passwords, keys, PII in stack traces

- [ ] **11.2** **Multi-Tenancy Isolation Deep Dive**
  - For EVERY Eloquent model with `account_id`:
    - Verify stancl/tenancy global scope is applied (`Model::all()` returns only current tenant's rows)
    - Verify direct DB queries (`DB::table(...)`) also apply tenant filter where used
    - Test: create data in Account A, switch to Account B, attempt to access by ID → 404 or empty
  - Test edge cases:
    - Automation in Account A triggered by webhook for Account A → cannot affect Account B data
    - Broadcast in Account A → recipients only from Account A contacts
    - Flow in Account A → sends messages only via Account A's WhatsApp config

- [ ] **11.3** **Webhook Security**
  - Inbound Meta webhook:
    - Valid signature → 200, event processed
    - Missing signature header → 400
    - Invalid signature → 403
    - Replay: same payload twice → idempotent (no duplicate messages)
  - Outbound webhooks:
    - HMAC signature attached to every delivery
    - SSRF guard: test with URLs pointing to `127.0.0.1`, `10.0.0.1`, `192.168.1.1`, `[::1]`, `169.254.169.254` (AWS metadata) → all blocked
    - DNS rebinding: URL resolves to public IP initially, then to private IP → blocked on connection

- [ ] **11.4** **Rate Limiting Verification**
  - Login: 5 attempts in 1 minute → 6th blocked (429 with `Retry-After`)
  - API endpoints: 60 requests/minute → 61st blocked
  - Broadcast send: 10/minute → 11th blocked
  - Webhook inbound: no rate limit (but signature-verified)
  - Verify rate limit headers: `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `Retry-After`

- [ ] **11.5** **Dependency & Infrastructure Audit**
  - `composer audit` — zero known CVEs in PHP dependencies
  - `npm audit` — zero critical/high CVEs in JS dependencies
  - Verify response headers:
    - `Content-Security-Policy` (script-src, style-src, img-src, connect-src)
    - `X-Frame-Options: DENY`
    - `X-Content-Type-Options: nosniff`
    - `Strict-Transport-Security: max-age=31536000; includeSubDomains`
    - `Referrer-Policy: strict-origin-when-cross-origin`
  - File upload validation: attempt to upload `.php`, `.exe`, `.sh` → rejected by validation rules
  - Verify uploaded files stored outside web root or served via auth-checked controller
  - Verify `.env`, `storage/`, `database/` not accessible via HTTP

- [ ] **11.6** **Encryption Key Rotation Procedure**
  - Document `APP_KEY` rotation steps
  - Verify `ENCRYPTION_KEY` (for WhatsApp/AI tokens) rotation: write artisan command to re-encrypt all encrypted columns with new key
  - Test: rotate key → verify existing encrypted data still decryptable after re-encryption command

**Deliverable**: Security audit report artifact documenting each check category, test cases executed, findings (if any), and remediation status (✅ passed / ⚠️ mitigated / ❌ requires fix).

---

## 7. Summary & Timeline

| Phase | Scope | Days | Cumulative |
|---|---|---|---|
| **1** | Foundation, Auth, Multi-Tenancy | 3–4 | 3–4 |
| **2** | Contacts Module | 2–3 | 5–7 |
| **3** | WhatsApp Core | 5–6 | 10–13 |
| **4** | Templates & Broadcasts | 3–4 | 13–17 |
| **5** | Pipelines & Deals | 1–2 | 14–19 |
| **6** | Automations & Flows | 5–7 | 19–26 |
| **7** | AI Assistant (FTS only) | 2–3 | 21–29 |
| **8** | Public API & Supporting | 3–4 | 24–33 |
| **9** | Frontend Migration | 6–8 | 30–41 |
| **10** | Optimization Test | 2–3 | 32–44 |
| **11** | Security Check | 2–3 | **35–47** |

> **Total: 35–47 developer-days** (7–10 weeks for a single developer, 4–5 weeks for a pair)

### Post-Migration Follow-ups (Not in scope)

| Item | Description |
|---|---|
| **Phase 12: Semantic Vector Search** | Integrate external vector store (Qdrant/Typesense) for AI knowledge base semantic search. Add embedding generation on knowledge entry save. |
| **MCP Server Tighter Integration** | If needed: port to PHP, or add dedicated Laravel API endpoints optimized for MCP tool calls. |
| **2FA** | Add TOTP-based two-factor authentication (Laravel Fortify supports this). |
| **Audit Log** | Add comprehensive audit trail for all CRM data changes (spatie/laravel-activitylog). |
| **Multi-language Templates** | Extend template management for multi-language variants. |
