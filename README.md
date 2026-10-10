# AADi Mailer

<div align="center">

![PHP](https://img.shields.io/badge/PHP-8.4+-777BB4?style=for-the-badge&logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-Supabase-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white)
![Microsoft Graph](https://img.shields.io/badge/Microsoft_Graph-API-0078D4?style=for-the-badge&logo=microsoft&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white)
![Render](https://img.shields.io/badge/Deployed-Render-46E3B7?style=for-the-badge&logo=render&logoColor=white)

**Internal bulk email campaign tool for AADi organization.**
Compose, personalize, and send bulk emails to any recipient list — loaded from Google Sheets or added manually — via Microsoft Graph API.

</div>

---

## Table of Contents

- [Overview](#overview)
- [Features](#features)
- [Architecture](#architecture)
- [Request Flow](#request-flow)
- [Send Job Flow](#send-job-flow)
- [Database Schema](#database-schema)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [Setup & Installation](#setup--installation)
- [Environment Variables](#environment-variables)
- [Deployment (Render)](#deployment-render)
- [Cron Jobs](#cron-jobs)
- [API Endpoints](#api-endpoints)
- [Usage](#usage)
- [Security](#security)

---

## Overview

AADi Mailer is a single-page PHP bulk email tool for internal use by the AADi team. It imports recipients from Google Sheets (or manual entry), composes rich HTML emails using a Quill editor, previews them, and sends via Microsoft Graph API with real-time progress tracking.

```
Import from Google Sheet  →  Compose Email  →  Preview  →  Send to All  →  Done
```

---

## Features

| Feature | Description |
|---|---|
| 📥 Google Sheet Import | Load recipients from any public Google Sheet URL |
| ⭐ AADi Members Tab | One-click load from the hardcoded AADi Members sheet |
| 👤 Single Recipient | Manually add individual recipients |
| ✏️ Rich Text Editor | Quill.js editor with formatting, colors, links |
| 🔗 Placeholder System | Any sheet column becomes `{{placeholder}}` in subject + body |
| 👁️ Live Preview | Renders the email in an iframe with first recipient's data |
| 📡 Real-time Progress | Polling-based live progress bar during bulk send |
| ❌ Cancel Mid-Send | Cancel an in-progress campaign at any time |
| 💾 Save / Load Settings | Persist sender name, logo, subject, body, sheet URL to JSON |
| 🔍 Recipient Search | Filter loaded recipients by any field |
| 🔒 Login System | Pepper+bcrypt auth, CSRF, rate limiting (5 attempts / 15 min) |
| 🏥 Health Check | `/api/health.php` — DB connectivity check for uptime monitoring |
| 📬 Microsoft Graph | OAuth2 Client Credentials — sends from `info@theaadi.org` |

---

## Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                        BROWSER (Admin)                          │
└─────────────────────┬───────────────────────────────────────────┘
                      │ HTTP Request
                      ▼
┌─────────────────────────────────────────────────────────────────┐
│              login.php  (Login UI — CSRF + rate limit)          │
│              auth.php   (Login handler — pepper+bcrypt)         │
└──────────┬──────────────────────────────────────────────────────┘
           │ Session authenticated
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                        index.php                                │
│                                                                 │
│   AJAX handlers (start_job, job_progress, cancel_job,          │
│                  save_settings, load_settings, preview,        │
│                  load_sheet, load_aadi_sheet)                   │
│                                                                 │
│   Single-page UI (Recipients → Subject → Body → Send)          │
└──────────┬──────────────────────────────────────────────────────┘
           │ require_once
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                        includes/                                │
│                                                                 │
│   config.php  (env, DB, session, require_login())              │
└──────────┬──────────────────────────────────────────────────────┘
           │
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                          mail/                                  │
│                                                                 │
│   GraphMailer.php  (MS Graph OAuth2 + retry logic)             │
│   email_template.php  (build_email_html, placeholder fill)     │
└──────────┬──────────────────────────────────────────────────────┘
           │
           ▼
┌─────────────────────────────────────────────────────────────────┐
│                    Supabase PostgreSQL                          │
│   (aws-1-ap-south-1 — shared AADi project)                     │
│                                                                 │
│   users  (shared with AADi Reminder System)                    │
└─────────────────────────────────────────────────────────────────┘
```

---

## Request Flow

```
Browser
  │
  ├─► GET  login.php
  │         └─ CSRF token generated → form rendered
  │
  ├─► POST auth.php  (Login submit)
  │         ├─ CSRF verify
  │         ├─ Rate limit check (5 attempts / 15 min per IP)
  │         ├─ DB lookup → pepper + bcrypt verify
  │         └─ Session set → redirect to index.php
  │
  ├─► GET  index.php
  │         ├─ require_login() → redirect to login.php if not authed
  │         └─ Render single-page UI
  │
  ├─► POST index.php  action=load_aadi_sheet
  │         └─ Fetch hardcoded AADi Members Google Sheet → return rows
  │
  ├─► POST index.php  action=load_sheet
  │         └─ Fetch any Google Sheet URL → return rows + column headers
  │
  ├─► POST index.php  action=preview
  │         └─ Render email HTML with first recipient's data → return HTML
  │
  ├─► POST index.php  action=start_job
  │         ├─ Create /tmp/aadi_mailer_<job_id>.json
  │         ├─ exec() → send_job.php (background)
  │         └─ Return job_id
  │
  ├─► POST index.php  action=job_progress
  │         └─ Read /tmp/aadi_mailer_<job_id>.json → return progress
  │
  └─► POST index.php  action=cancel_job
            └─ Set cancelled=true in job JSON file
```

---

## Send Job Flow

```
Admin clicks "Send to All Recipients"
         │
         ▼
  index.php (JS) → SweetAlert confirm
         │
         ▼ POST action=start_job
  index.php (PHP)
  └─ Validates subject, body, targets
  └─ Creates /tmp/aadi_mailer_<job_id>.json
  └─ exec() → send_job.php (background process)
         │
         ├──────────────────────────────────────────┐
         │                                          │
         ▼ POST action=job_progress (every 1s) send_job.php
  index.php                                         │
  └─ Reads job JSON file                      foreach recipient:
  └─ Returns { sent, total, done, failed }     ├─ fill {{placeholders}}
         │                                     ├─ build_email_html()
         ▼                                     ├─ GraphMailer → send
  Progress bar updates in real-time            └─ update job JSON
```

---

## Database Schema

AADi Mailer uses only the `users` table — shared with AADi Reminder System on the same Supabase project.

```sql
-- Shared admin users table
CREATE TABLE users (
    id             SERIAL PRIMARY KEY,
    username       VARCHAR(100) NOT NULL UNIQUE,
    password_hash  TEXT NOT NULL,         -- pepper + bcrypt (cost 12)
    last_login     TIMESTAMPTZ,
    created_at     TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
);
```

> Recipient data is never stored in the DB — it lives only in the browser session and Google Sheets.

---

## Tech Stack

**Backend**
- PHP 8.4 (procedural, no framework)
- PostgreSQL via Supabase (PDO) — shared project on `aws-1-ap-south-1`

**Email Delivery**
- Microsoft Graph API — OAuth2 Client Credentials

**Frontend (CDN — no build step)**
- Bootstrap 5.3.2
- Font Awesome 6.4.2
- SweetAlert2 11
- Quill.js 1.3.6

**Infrastructure**
- Deployed on Render (Docker, free tier) via `render.yaml`
- Supabase (hosted PostgreSQL, `aws-1-ap-south-1`)
- Background jobs via CLI PHP + `exec()`
- Job progress via temp JSON file polling

---

## Project Structure

```
AADi Mailer/
├── index.php                  # Main app — all AJAX handlers + single-page UI
├── login.php                  # Login page (CSRF + show/hide password)
├── auth.php                   # Login handler (pepper+bcrypt) + logout
├── send_job.php               # Background worker — sends emails per recipient
├── setup_admin.php            # CLI-only — creates users table + admin account
├── mailer_settings.json       # Persisted settings (sender name, logo, subject, body)
├── .env                       # Secrets (git-ignored)
├── Dockerfile                 # Docker image for Render deployment
├── render.yaml                # Render web service + keep-alive cron config
│
├── api/
│   ├── health.php             # Health check — DB status
│   └── .htaccess              # Disable directory listing
│
├── includes/
│   └── config.php             # Bootstrap: env, DB, session, require_login()
│
├── mail/
│   ├── GraphMailer.php        # MS Graph OAuth2 mailer + retry logic
│   └── email_template.php     # build_email_html() — full HTML email renderer
│
└── assets/
    └── css/
        └── style.css          # Custom UI theme (design tokens + Bootstrap extension)
```

---

## Setup & Installation

### Prerequisites
- PHP 8.4+
- PostgreSQL (or Supabase account — shared with Reminder System)
- Microsoft 365 app registration (for Graph API)

### 1. Clone

```bash
git clone https://github.com/your-org/aadi-mailer.git
cd "aadi-mailer"
```

### 2. Configure Environment

```bash
cp .env.example .env
# Edit .env with your credentials
```

### 3. Create Admin Account

```bash
php setup_admin.php
```

This creates the `users` table (if not exists) and inserts the admin account.

> If the Reminder System is already deployed on the same Supabase project, the `users` table already exists — `setup_admin.php` handles this gracefully.

### 4. Start Dev Server

```bash
bash start.sh
# Opens http://localhost:8001
```

### 5. Login

```
Username: admin
Password: (set during setup)
```

---

## Environment Variables

```env
# Database (Supabase — aws-1-ap-south-1, shared with Reminder System)
DB_HOST=aws-1-ap-south-1.pooler.supabase.com
DB_PORT=5432
DB_NAME=postgres
DB_USER=postgres.<your-project-ref>
DB_PASS=<your-db-password>

# Microsoft Graph API
GRAPH_TENANT_ID=<your-tenant-id>
GRAPH_CLIENT_ID=<your-client-id>
GRAPH_CLIENT_SECRET=<your-client-secret>
GRAPH_SENDER_EMAIL=info@yourdomain.org
GRAPH_SENDER_NAME=AADi Team

# App
APP_URL=https://your-render-app.onrender.com

# Auth (same pepper as Reminder System — shared users table)
APP_PEPPER=<your-pepper-string>
```

> Both AADi Mailer and AADi Reminder System share the same Supabase project and `users` table. Use the same `APP_PEPPER` value in both projects.

---

## Deployment (Render)

### First-time deploy
1. Push code to GitHub
2. Create a new **Web Service** on Render → connect your repo
3. Render auto-detects `render.yaml` and `Dockerfile`
4. Go to **Environment** tab → add all variables from `.env`
5. Deploy

### Update environment variables
1. Render Dashboard → your service → **Environment** tab
2. Update values → **Save Changes** → Render auto-redeploys

### Manual redeploy
```
Render Dashboard → your service → Manual Deploy → Deploy latest commit
```

---

## Cron Jobs

One cron job keeps the service alive on Render's free tier and keeps Supabase active.

### Keep-alive ping (every 5 minutes)

| Setting | Value |
|---|---|
| URL | `https://your-app.onrender.com/api/health.php` |
| Schedule | `*/5 * * * *` |
| Method | GET |
| Expected status | `200` |

Set up at [cron-job.org](https://console.cron-job.org/dashboard).

The `render.yaml` also includes a Render-native cron service as a backup.

> AADi Mailer has no automated email sending — campaigns are always triggered manually by the admin. The cron job is for uptime only.

---

## API Endpoints

### `GET /api/health.php`
No authentication required. Returns DB connection status.

```json
{
  "status": "ok",
  "app": "AADi Mailer",
  "db": "connected",
  "db_error": null,
  "checked_at": "2026-01-15 09:00:01",
  "timezone": "Asia/Kolkata"
}
```

---

## Usage

### Sending a Campaign

```
1. Open AADi Mailer → log in
2. Step 1 — Import Recipients
   - AADi Members tab  → click "Load Members" (loads from hardcoded sheet)
   - Custom Sheet tab  → paste any Google Sheet URL → click "Load"
   - Add Single tab    → enter name + email manually
3. Step 2 — Enter Subject
   - Use {{column_name}} placeholders to personalize per recipient
4. Step 3 — Write Email Body
   - Use Quill editor for rich formatting
   - Click placeholder chips to insert at cursor position
5. Right panel — Settings
   - Set Sender Name
   - Override Logo URL if needed
   - Click "Save" to persist settings for next session
6. Right panel — Preview
   - Click "Generate Preview" to see rendered email with first recipient's data
7. Right panel — Send Campaign
   - Click "Send to All Recipients"
   - Confirm in SweetAlert dialog
   - Watch real-time progress bar
   - Click "Cancel" at any time to stop mid-send
```

### Google Sheet Format

The sheet must be shared as **"Anyone with the link can view"**.

Column headers are automatically normalized (spaces → underscores, lowercase) and become available as `{{placeholders}}`:

| Sheet Column | Placeholder |
|---|---|
| Full Name | `{{full_name}}` |
| Email | `{{email}}` |
| Membership ID | `{{membership_id}}` |
| Phone | `{{phone}}` |
| Any other column | `{{column_name}}` |

### Placeholder Usage

```
Subject:  Invitation to AADi CME 2026 — Dr. {{full_name}}
Body:     Dear Dr. {{full_name}}, your membership ID is {{membership_id}}...
```

---

## Security

| Measure | Implementation |
|---|---|
| Login Auth | Pepper + bcrypt (cost 12) via `password_verify()` |
| CSRF Protection | Token generated per session, verified on every POST |
| Rate Limiting | 5 failed attempts per IP per 15 min — session-based |
| XSS Protection | `e()` wrapper (`htmlspecialchars`) on all output |
| SQL Injection | PDO prepared statements for all DB queries |
| Session Security | `httponly`, `use_only_cookies`, secure flag on HTTPS |
| Sheet Validation | Only `docs.google.com` URLs accepted for sheet import |
| Credentials | Stored in `.env` (git-ignored), never hardcoded |
| CLI Guard | `send_job.php` exits if not invoked via CLI |

---

## Mail Provider Setup

### Microsoft Graph API

1. Go to [Azure Portal](https://portal.azure.com) → App Registrations → New Registration
2. Add API Permission: `Mail.Send` (Application, not Delegated)
3. Grant admin consent
4. Create a Client Secret
5. Copy Tenant ID, Client ID, Client Secret → `.env` and Render Environment

---

<div align="center">

Built for **AADi** — Fast, personalized bulk email campaigns, zero complexity.
Designed & Developed by [S-Sense Media](https://s-sensemedia.com)

</div>
