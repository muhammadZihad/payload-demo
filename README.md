# Payload Platform

A Laravel 13 payment platform that integrates with [Payload](https://payload.com) and [Plaid](https://plaid.com) to manage invoices, bills, and payment processing between companies and their agents.

## Requirements

- PHP 8.3+
- Composer
- Node.js 20+ and npm
- SQLite (default) or MySQL/PostgreSQL

## First-Time Setup

### 1. Install dependencies

```bash
composer install
npm install
```

Or use the setup shortcut which runs both and seeds the database:

```bash
composer setup
```

If you ran `composer setup`, skip to step 5.

### 2. Configure environment

```bash
cp .env.example .env
php artisan key:generate
```

### 3. Configure Payload API credentials

Open `.env` and fill in your Payload API keys:

```env
PAYLOAD_MODE=demo                         # set to 'live' to use real Payload API
PAYLOAD_ENV=sandbox                       # 'sandbox' or 'production'
PAYLOAD_TEST_SECRET_KEY=your_test_key
PAYLOAD_TEST_CLIENT_KEY=your_test_client_key
PAYLOAD_LIVE_SECRET_KEY=your_live_key
PAYLOAD_LIVE_CLIENT_KEY=your_live_client_key
PAYLOAD_BASE_URL=https://api.payload.com
PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID=acct_xxxx   # your platform's master Payload account
```

To receive webhooks locally, use a tunneling tool (e.g. ngrok) and set:

```env
PAYLOAD_WEBHOOK_URL=https://your-tunnel-url/webhooks/payload
```

For bank account payments (ACH), fill in your Plaid credentials:

```env
PLAID_ENV=sandbox
PLAID_CLIENT_ID=your_client_id
PLAID_SECRET=your_secret
```

### 4. Run migrations and seed

```bash
php artisan migrate --seed
```

### 5. Build frontend assets

```bash
npm run build
```

### 6. Start the development server

```bash
composer dev
```

This starts four concurrent processes:

| Process | Command |
|---------|---------|
| HTTP server | `php artisan serve` |
| Queue worker | `php artisan queue:listen` |
| Log monitor | `php artisan pail` |
| Vite dev server | `npm run dev` |

The app will be available at **http://localhost:8000**.

---

## Logging In

After seeding, three company accounts and ten agent accounts are available. All accounts use the password `password`.

### Company accounts

| Email | Company | Notes |
|-------|---------|-------|
| `company1@example.com` | Company 1 | 4 agents, 2 payment methods (Visa + bank), sample invoices and bills |
| `company2@example.com` | Company 2 | 3 agents, 1 payment method (Mastercard) |
| `company3@example.com` | Company 3 | 3 agents, no payment methods |

### Agent accounts

| Email | Assigned to |
|-------|------------|
| `agent1@example.com` | Company 1 |
| `agent2@example.com` | Company 1 |
| `agent3@example.com` | Company 1 |
| `agent4@example.com` | Company 1 |
| `agent5@example.com` | Company 2 |
| `agent6@example.com` | Company 2 |
| `agent7@example.com` | Company 2 |
| `agent8@example.com` | Company 3 |
| `agent9@example.com` | Company 3 |
| `agent10@example.com` | Company 3 |

**All passwords:** `password`

Navigate to **http://localhost:8000/login** to sign in.

After login, users are redirected to their role-specific dashboard:
- Companies → `/company/dashboard`
- Agents → `/agent/dashboard`

---

## Key Features

- **Invoice management** — companies issue invoices to agents; customers pay via public payment link (card or bank account via Plaid ACH)
- **Bill management** — companies pay bills using their saved payment methods (card or bank account on file)
- **Payment methods** — companies store cards and bank accounts securely via Payload's hosted form
- **Processing accounts** — agents complete Payload onboarding to receive settlement payouts
- **Webhook handling** — Payload webhooks automatically capture authorized transactions, trigger settlement transfers, and update invoice/bill statuses
- **Fee calculation** — configurable platform fee + Payload processing fee (2.9% + $0.30 by default)

---

## Payment Flow

### Public invoice payment (customer → company)
1. Company sends invoice link to customer
2. Customer pays via card (Payload hosted form) or bank account (Plaid ACH)
3. Payment is charged to the platform's master processing account
4. Net amount is automatically transferred to the company's agent via settlement

### Internal bill payment (company → agent, using saved payment method)
1. Company selects a saved payment method on a bill
2. Payment is charged to the master processing account using the stored payment method
3. Net amount is automatically transferred to the agent's processing account via settlement

---

## Running Tests

```bash
composer test
```

---

## Environment Variables Reference

| Variable | Description | Default |
|----------|-------------|---------|
| `PAYLOAD_MODE` | `demo` (stub) or `live` (real API) | `demo` |
| `PAYLOAD_ENV` | `sandbox` or `production` | `sandbox` |
| `PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID` | Platform's Payload account that receives all charges | — |
| `PAYLOAD_WEBHOOK_URL` | Public URL for Payload to POST webhook events | — |
| `PAYLOAD_PLATFORM_FEE` | Flat platform fee per transaction (USD) | `1` |
| `PAYLOAD_PROCESSING_FEE_RATE` | Payload's percentage fee | `0.029` |
| `PAYLOAD_PROCESSING_FEE_FIXED` | Payload's fixed fee per transaction | `0.30` |
| `PLAID_ENV` | `sandbox` or `production` | `sandbox` |
| `DB_CONNECTION` | Database driver | `sqlite` |
