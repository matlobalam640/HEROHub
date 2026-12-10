# HEROHub B2B Enrollment & Payment Flows

**Audience:** Product, operations, admin, and engineering  
**Scope:** Small Business / Corporate company enrollment — **public website** and **portal (admin + HR)**  
**Payment processor:** USA Payments (Collect.js + subscription charge)  
**Last aligned to codebase:** November 2026

---

## 1. Actors

| Actor | Who | What they do |
|--------|-----|----------------|
| Prospect / billing contact | Guest on website | Completes org enrollment and pays |
| HR company owner | Portal user (`business` role) | Adds employees, pays overage cart, views invoices |
| Covered employee | Member record only | No login; covered under company plan |
| Admin / Dispatch | Portal (`admin` / `dispatch`) | Creates companies, stages employees, assigns lead partners |
| Partner / salesperson | Optional on org lead | Earns commission when a paid website lead is attributed |
| USA Payments | Gateway | Card fields + charge |

---

## 2. At a glance

```mermaid
flowchart TB
  subgraph Website["A · Public website"]
    W1["Select size → Company details → Pick plan → Summary"] --> W2["Create unpaid enrollment lead"]
    W2 --> W3["Pay with card"]
    W3 -->|Approved| W4["Company active + prepaid seats + HR invite"]
    W3 -->|Declined| W5["Lead marked failed"]
  end

  subgraph PortalAdmin["B · Admin portal"]
    A1["Create company + HR user"] --> A2["Company active + HR invite"]
    A3["Stage employees on company"] --> A4{"Payment decision"}
    A4 -->|already_paid| A5["External invoice → activate memberships"]
    A4 -->|needs_collect| A6["Drafts wait for HR cart payment"]
  end

  subgraph PortalHR["C · HR company portal"]
    H1["Add employee"] --> H2{"Prepaid seat left?"}
    H2 -->|Yes| H3["Activate immediately — no charge"]
    H2 -->|No| H4["Add to cart → Pay overage"]
  end

  W4 --> H1
  A2 --> H1
  A6 --> H4
```

**Rule of thumb**

| Path | Who pays for seats? | When is the company created? |
|------|---------------------|------------------------------|
| Website enroll + pay | Prospect pays prepaid seats online | On successful payment |
| Admin create company | No seat purchase at create | Immediately (active) |
| Admin `already_paid` employees | Recorded as external payment | Company already exists |
| Admin `needs_collect` / HR overage | HR pays in portal cart | Company already exists |

---

## 3. Website flow (self-serve)

**URL:** `/enroll/organization`  
**Routes:** `public.organization-enrollment.*` → `public.organization-enrollment.pay.*`

### 3.1 Steps

1. **Company size** — Small Business (≈25–399) or Corporate (400+). Sets segment and which plan catalog shows (`HB-*` vs `HC-*`).
2. **Company details** — Company name, industry, contact, phone, address, employee count.
3. **Select plan** — Exactly **one** coverage plan (no seat fields on this step).
4. **Summary** — Confirm monthly vs annual, edit seat quantity, change plan, see TCA tax, continue to payment.
5. **Checkout** — Billing address + secure card fields → Pay.
6. **Thanks** — Portal invite emailed to contact; company is live.

### 3.2 What gets created

| When | Record | Key fields |
|------|--------|------------|
| After Summary → Pay | `OrganizationEnrollmentRequest` (lead) | `status=submitted`, `payment_status=unpaid`, `payment_token`, plan lines, totals |
| After successful charge | `Company` | `enrollment_status=active`, seat limit, USA Payments subscription |
| | `User` (HR owner) | `business` role; credentials emailed |
| | `CompanyPayment` | Invoice `ORG-…`, `provider=usa_payments`, `status=paid` |
| | `CompanyPlanSeat` | Prepaid inventory: purchased qty per plan / interval |
| | Lead update | `status=converted`, `payment_status=paid`, linked `converted_company_id` |

Employees are **not** created at website payment. HR adds them later using prepaid seats.

### 3.3 Edge cases

| Situation | Outcome |
|-----------|---------|
| Leaves after form, before pay | Lead stays `submitted` / `unpaid`; pay link still works |
| Card declined | Lead `payment_status=failed` (retry / re-enroll as needed) |
| Already paid | Pay link redirects to thanks; cannot charge twice |
| Duplicate company name | Company create fails validation (ops follow-up if gateway already charged) |

### 3.4 Org enrollment leads after website pay

Leads remain useful for:

- **Unpaid / abandoned** checkouts (ops follow-up)
- **Partner / commission** assignment
- **Audit** (what was purchased, invoice, converted company)

They are **not** a manual “convert to company” step for the normal paid website path — conversion already happens in `completePayment`.

Admin UI: `/admin/org-enrollment-leads`

---

## 4. Portal flows

### 4.1 Admin — create company (no website)

**URL:** `/admin/business-enrollment`  
**Service:** `BusinessEnrollmentService::enrollPendingCompany`

1. Admin enters company + HR contact (optional employee rows).
2. System creates **active** company + HR user and emails credentials.
3. No prepaid seat purchase is created by this step alone.
4. Employees (if listed) can be provisioned as drafts / memberships per admin tools.

Use when sales/ops enrolls offline or outside the public funnel.

### 4.2 Admin — stage employees on an existing company

**URL:** `/admin/companies/{id}`

When adding employees (single, bulk, or CSV), admin chooses:

| Decision | Meaning | Result |
|----------|---------|--------|
| **`already_paid`** | Money collected outside the portal | Requires invoice reference + source; creates external `CompanyPayment`; memberships activate; HR notified (no cart) |
| **`needs_collect`** | Company must pay in portal | Drafts stay pending; HR notified to complete **plan checkout** cart |

### 4.3 HR — day-2 coverage (company portal)

**URL prefix:** `/company`  
**Key screens:** Employees → Add; Plan checkout; Payments

```mermaid
flowchart LR
  Add["HR adds employee + plan"] --> Seat{"Remaining prepaid seat for that plan/interval?"}
  Seat -->|Yes| Free["Consume 1 seat → Membership active"]
  Seat -->|No| Cart["Draft in cart → Pay with card"]
  Cart --> Grant["Charge → grant seats + consume → Membership active"]
```

| Case | Charge? | Mechanism |
|------|---------|-----------|
| Prepaid remaining (e.g. bought 120 on website, used 40) | No | `CompanyPlanSeatService` consume |
| No prepaid / extra heads | Yes | Cart → `BusinessPlanCheckoutService::processCartCheckout` → invoice `BIZ-…` |

HR can also view payment history and download invoices under **Payments**.

---

## 5. Side-by-side comparison

| Topic | Website self-serve | Admin portal create | Admin employee staging | HR portal |
|-------|--------------------|---------------------|------------------------|-----------|
| Who starts it | Prospect | Admin / Dispatch | Admin / Dispatch | HR owner |
| Company created | On successful pay | Immediately | Already exists | Already exists |
| Prepaid seats | Yes (from paid plan qty) | Not from create alone | Via already_paid / later cart | Consume or buy overage |
| Lead record | Yes (`OrganizationEnrollmentRequest`) | No | No | No |
| Typical invoice | `ORG-…` | — | External ref or later `BIZ-…` | `BIZ-…` for cart |
| Manual convert needed after pay? | No | N/A | N/A | N/A |

---

## 6. Key entities

| Entity | Purpose |
|--------|---------|
| `OrganizationEnrollmentRequest` | Website checkout + CRM/commission shell |
| `Company` | B2B account; `enrollment_status` (`active` / legacy `pending_payment`) |
| `CompanyPlanSeat` | Prepaid inventory per plan + billing interval |
| `CompanyPayment` | Invoice / payment record (`usa_payments` or `external`) |
| `CompanyEmployeeDraft` | Pending employee before provision (`needs_collect` / `already_paid`) |
| `Membership` + `Member` | Covered employee (usually loginless under company) |
| `PartnerSale` | Commission when a partner is assigned to a paid converted lead |

### Useful statuses

**Lead workflow:** `submitted` → `in_review` → `converted` / `declined`  
**Lead payment:** `unpaid` | `paid` | `failed`  
**Draft:** `pending` | `provisioned` | `cancelled`  
**Membership (HR-managed):** `active` | `inactive` | `expired` | `cancelled`

---

## 7. Recommended ops view of leads

| Lead state | Ops action |
|------------|------------|
| `submitted` + `unpaid` | Follow up / resend pay link |
| `payment_status=failed` | Help retry payment or re-enroll |
| `converted` + `paid` | History only — company already live; optional partner assign |
| `declined` | Closed without conversion |

Default inbox focus: **unpaid / failed / in review**, not already-converted website sales.

---

## 8. Related routes (quick reference)

**Public**

- `GET/POST /enroll/organization`
- `GET/POST /enroll/organization/pay/{token}`
- `GET /enroll/organization/thanks/{reference}`

**Admin**

- `/admin/business-enrollment`
- `/admin/companies`, `/admin/companies/{id}`
- `/admin/org-enrollment-leads`

**Company portal**

- `/company` (portal home)
- `/company/employees`, add employee / drafts
- `/company/plan-checkout`
- `/company/payments`

---

## 9. One-sentence summary

**Website** sells prepaid seats and auto-opens the company portal; **Admin** can open companies and stage employees as prepaid-already or needs-pay; **HR** spends prepaid seats first and only pays in the portal when adding people beyond inventory.
