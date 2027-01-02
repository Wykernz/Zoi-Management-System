# Phase 1: Requirements Analysis & System Architecture
## Zoi Management System — Pastry & Pasta Business Management Platform

> [!NOTE]
> **How to use this document:** This is our architectural blueprint before writing a single line of code. Because you are learning PHP, OOP, and Laravel, every technical concept is introduced in plain language with small examples alongside senior-level engineering decisions. Review each section carefully—once you approve (or request adjustments), we will begin **Phase 2: Laravel Project Setup**.

---

## 1. Complete System Architecture

### The Big Picture: How Laravel Processes a Request

Laravel follows the **MVC (Model–View–Controller)** architectural pattern, enhanced for real-world business applications with a **Service Layer**, **Form Requests**, and **Policies**.

Think of your pastry and pasta shop as a well-run restaurant:

| Architectural Layer | Restaurant Analogy | What It Does in Laravel |
| :--- | :--- | :--- |
| **Routes** (`routes/web.php`) | The Front Door Signpost | Maps a URL (like `/orders/create`) to the exact Controller method that handles it. |
| **Middleware** | The Entrance Security Check | Runs *before* the request reaches your code (e.g., checks if the staff member is logged in and active). |
| **Form Requests** | The Order Slip Checker | Validates user input (e.g., quantity must be at least 1, price cannot be negative) *before* business logic runs. |
| **Policies & Gates** | The Manager's Permission Rules | Checks whether *this specific logged-in user* is allowed to perform *this specific action* (e.g., can Kitchen Staff approve a discount? No!). |
| **Controllers** | The Waiter / Coordinator | Thin traffic directors: accept a validated request, hand work to a Service, and return a View or redirect. |
| **Service Classes** | The Operations Manager | Holds complex multi-step business logic inside **Database Transactions** (e.g., confirming an order + generating kitchen tasks + creating a delivery record + writing an audit log). |
| **Eloquent Models** | The Ledger & Inventory Books | PHP classes that represent MySQL tables (`Order`, `Product`, `Payment`) and define how tables connect to one another. |
| **Views (Blade + Tailwind + Alpine.js)** | The Clean Counter & Screens | Renders HTML on the server using Laravel Blade, styled cleanly with Tailwind CSS, with lightweight Alpine.js for dynamic UI interactions (like adding rows to an order form). |

> [!TIP]
> **Beginner OOP Concept — Why add a Service Layer instead of putting everything in Controllers?**
> Imagine putting all the math for recording a payment, recalculating the remaining balance, updating `payment_status`, preventing duplicate payments, and writing an activity log inside `PaymentController`. Soon your controller is 500 lines long and impossible to test or reuse. Instead, `PaymentController` stays ~15 lines and calls `$paymentService->recordPayment($order, $validatedData, $user)`. Every piece has **one clear job** (Single Responsibility Principle).

### System Architecture Diagram

```mermaid
flowchart TD
    Browser["Staff Browser (Desktop / Tablet / Mobile)"]
    UI["Blade Views + Tailwind CSS + Alpine.js (Built via Vite)"]
    Router["Laravel Router (Named Routes)"]
    MW["Middleware (Auth, Active User, CSRF Protection)"]
    Authz["Policies and Gates (RBAC Permission Checks)"]
    Req["Form Request Classes (Input Validation)"]
    Ctrl["Thin Controllers (HTTP Coordination Only)"]
    Svc["Service Layer (OrderService, PaymentService, ProductionService, FulfillmentService, DeliveryService, ReportService)"]
    Model["Eloquent ORM Models and PHP Enums"]
    DB[("MySQL Database (ACID Transactions, Foreign Keys, Indexes)")]
    Storage["Local / Cloud File Storage (Product Images, CSV/PDF Exports)"]
    Audit["ActivityLogService (Immutable Audit Trail)"]

    Browser -->|"HTTP / HTTPS Request"| Router
    Router --> MW
    MW --> Authz
    MW --> Req
    Authz --> Ctrl
    Req --> Ctrl
    Ctrl --> Svc
    Svc --> Model
    Svc --> Audit
    Audit --> Model
    Model --> DB
    Svc --> Storage
    Ctrl --> UI
    UI -->|"HTML / JSON / File Download"| Browser
```

### UI/UX & Frontend Architecture

We will keep the frontend fast, predictable, and maintainable using **server-rendered Laravel Blade** with zero heavy SPA framework overhead:

- **Visual Identity (Minimalist Warm Bakery Palette):**
  - **Page Canvas:** Warm Cream (`#FAF7F2`) with crisp Off-White (`#FFFFFF`) cards and subtle warm borders (`#E7E2D8`).
  - **Primary Brand Color:** Forest Green (`#1F4D3A`, hover `#173B2C`) for primary actions, active sidebar states, and key headers.
  - **Subtle Accent:** Warm Gold (`#C59B43`) for highlights, featured badges, and subtle dividers.
  - **Typography & Text:** Neutral Charcoal (`#1F2937`) for headings/data and Muted Slate (`#57606A`) for labels and helper text.
  - **Semantic Status Pills (restrained, high-contrast):** Soft amber (Pending/Partial), muted blue (In Production/Out for Delivery), soft emerald (Paid/Verified/Completed), soft rose (Cancelled/Rejected/Unpaid overdue).
- **Alpine.js Usage (Strictly Where Needed):**
  - Dynamic order line-item builder (adding/removing products, selecting variants, live subtotal/discount/total preview before submitting—while the server *always* recalculates and enforces final totals).
  - Confirmation modals for destructive or sensitive actions (cancel order, void payment, approve fulfillment exception).
  - Mobile sidebar toggle, dropdowns, and toast dismissal.
- **Role-Focused Workspaces:**
  - **Admin / Order Staff:** Full sidebar with clean data tables, quick-entry order forms, and financial/operational summaries.
  - **Kitchen Staff:** Clean, tablet-friendly **Kitchen Production Board** with large readable item cards, quantities (`Done / Required`), requested dates, and one-tap progress update forms.
  - **Fulfillment Staff:** Dedicated **Verification Checklist** showing side-by-side `Ordered vs. Kitchen Completed vs. Verified` quantities.
  - **Delivery Staff:** Mobile-friendly **My Deliveries & Pickups** queue with addresses, contact numbers, status buttons, and confirmation forms.

### Security Architecture Built-In From Day One

1. **CSRF Protection:** Automatic `@csrf` tokens on all state-changing forms via Laravel middleware.
2. **XSS Prevention:** Blade's `{{ $variable }}` automatically escapes HTML; we will never output raw user input with `{!! !!}`.
3. **SQL Injection Prevention:** Exclusively Eloquent ORM and parameterized query bindings.
4. **Authentication & Session Hardening:** Bcrypt/Argon2 password hashing, session regeneration on login, account deactivation check (`is_active`) enforced on every request via middleware.
5. **Server-Side Authorization Everywhere:** Hiding a sidebar link is *UI convenience*, not security. Every route and controller action checks a Policy or Gate on the server.
6. **Financial & Audit Integrity:** No silent hard deletes on orders, payments, production logs, or fulfillment checks. Sensitive operations wrap in `DB::transaction()` and log `who`, `when`, `old_values`, and `new_values`.
7. **Secrets Management:** All DB credentials, app keys, and environment settings stay in `.env` (gitignored), with only safe placeholders in `.env.example`.

---

## 2. Module Breakdown

Below are all **12 system modules**, explaining what each does, why the business needs it, and what business rules govern it.

### A. Dashboard
- **Purpose:** Gives each staff member an immediate operational snapshot tailored to their role upon login.
- **Admin / Owner View:** Total sales today and this month, order status counters (total, pending, in production, awaiting fulfillment, completed), unpaid & partially paid order alerts, interactive sales trend chart (Chart.js via Vite—lightweight and zero framework lock-in), top-selling products, recent orders, recent payment transactions, and live kitchen production activity.
- **Role-Tailored Views:**
  - *Order Staff* sees order/customer/payment summaries relevant to daily intake (without admin revenue analytics if restricted).
  - *Kitchen Staff* lands directly on their active production queue & today's due items.
  - *Fulfillment Staff* lands on orders awaiting quality verification.
  - *Delivery Staff* lands on today's assigned deliveries and ready pickups.

### B. Order Management
- **Purpose:** Central hub for capturing and tracking customer orders from creation to completion.
- **Key Features:**
  - Auto-generated unique reference numbers (e.g., `ZOI-20261223-0001`).
  - Select an existing customer or quick-register a new customer during order entry.
  - Add multiple products and variants (e.g., `1x Chocolate Cake (8-inch)` + `3x Baked Lasagna (Party Tray)`).
  - Real-time client preview + authoritative server calculation of `subtotal`, `discount_amount`, `delivery_fee`, and `total_amount`.
  - Permission-gated discounts (e.g., Order Staff up to configured cap or Admin-only approval, with mandatory reason).
  - Pickup or Delivery selection with requested date and optional time window, plus order-level and item-level special instructions.
  - Status tracking (`draft`, `pending`, `confirmed`, `in_progress`, `completed`, `cancelled`) with strict allowed transitions.
  - Safe editing and cancellation rules with full audit logging.

### C. Product Management
- **Purpose:** Manages the pastry & pasta catalog cleanly so staff select standardized items and prices.
- **Key Features:**
  - Organize products under **Categories** (e.g., Cakes, Cupcakes, Cookies, Pasta Trays, Lasagna, Spaghetti).
  - Each **Product** has a name, description, optional uploaded image, availability toggle, and archive status.
  - Each product has one or more **Product Variants** (e.g., *Box of 6*, *Box of 12*, *Solo Tray*, *Medium Tray*, *Party Tray*) with independent prices, SKUs, and availability flags.
  - **Historical Price Preservation Rule:** When a variant is added to an order, `order_items` snapshots `product_name_snapshot`, `variant_name_snapshot`, and `unit_price`. Changing a cake from 950.00 to 1,100.00 next month never alters past orders or past revenue reports.
  - Archiving hides discontinued products from new order forms without breaking historical order records.

### D. Customer Management
- **Purpose:** Maintains a searchable directory of buyers, contact details, and lifetime purchase history.
- **Key Features:**
  - Stores full name, contact number, optional email, optional default delivery address, and staff notes (e.g., *"Allergic to peanuts"*, *"Prefers afternoon delivery"*).
  - Customer detail page shows full order history, calculated total purchases (from non-cancelled orders), outstanding unpaid balances, and quick "New Order for Customer" action.
  - Fast search by name, phone number, or email.

### E. Payment Management
- **Purpose:** Tracks every peso/dollar collected or refunded accurately, completely decoupled from order workflow status.
- **Key Features:**
  - Supports full payments, down payments, partial installments, and multiple payments per order.
  - Records payment type (`down_payment`, `payment`, `refund`), method (`cash`, `bank_transfer`, `e_wallet`, `card`, `other`), reference number, payment date/time, notes, and the staff member who recorded it.
  - Automatically recalculates `amount_paid`, `remaining_balance = total_amount - amount_paid`, and `payment_status` (`unpaid`, `partially_paid`, `fully_paid`, `partially_refunded`, `refunded`).
  - **Strict Rules:**
    - Never marks an order `fully_paid` unless posted net payments cover `total_amount`.
    - Blocks duplicate accidental submissions via an **idempotency token** per payment form submission.
    - Blocks overpayments beyond the remaining balance.
    - Payments are **never silently deleted**; errors are corrected by authorized **voiding** (with reason) or recording a **refund**.

### F. Kitchen Production Management
- **Purpose:** Gives bakers and cooks a dedicated workspace to track preparation without cluttering them with billing or admin pages.
- **Key Features:**
  - When an order is confirmed (subject to configured rules in Settings, e.g., immediately upon confirmation or after down payment), the system automatically generates one `production_task` per `order_item`.
  - Displays order reference, product & variant, required quantity, due date, item & order special instructions, assigned staff member, and current status.
  - Statuses: `queued`, `preparing`, `cooking_baking`, `quality_checking`, `completed`, `on_hold`, `cancelled`.
  - **Partial Production Tracking:** Staff log incremental batch updates (e.g., started +6, completed +6, rejected +0). The system tracks `quantity_started`, `quantity_completed`, `quantity_rejected`, and computes `quantity_remaining = max(0, quantity_required - quantity_completed)`. Every update writes an immutable row in `production_updates` with staff user + timestamp + remarks.

### G. Fulfillment and Quality Checking
- **Purpose:** Acts as an independent quality-control and packing gate **separate from kitchen production**.
- **Why Separation Matters:** Just because the kitchen says "10 cupcakes baked" doesn't mean all 10 are undamaged, properly boxed, labeled, and ready for the customer.
- **Key Features:**
  - Dedicated queue showing orders with items ready for inspection (including partially completed kitchen items for partial fulfillment!).
  - Side-by-side comparison per item: **Ordered**, **Kitchen Completed**, **Already Verified**, **Remaining to Verify**.
  - Staff record actual `quantity_verified`, plus any `quantity_missing`, `quantity_damaged`, or `quantity_rejected`, along with remarks. Every check stores `checked_by` and `checked_at`.
  - **Partial Fulfillment Example:** Customer ordered 5 pasta trays -> Kitchen completes 3 -> Fulfillment verifies 3 -> System shows `Ordered: 5 | Verified: 3 | Remaining: 2` (`partially_fulfilled`).
  - **Completion Gate:** An order becomes `fulfilled` *only* when every order item's cumulative `quantity_verified` equals its ordered `quantity`—OR when an authorized Admin/Owner explicitly records an **approved exception** with a written reason (`fulfilled_with_exception`).

### H. Delivery and Pickup Management
- **Purpose:** Coordinates final handoff to the customer (either shop pickup or rider delivery).
- **Key Features:**
  - Stores fulfillment method (`delivery` or `pickup`), recipient details, delivery address, scheduled date & time, assigned delivery staff, attempt count, and remarks.
  - Statuses: `awaiting_fulfillment`, `ready_for_pickup`, `ready_for_delivery`, `out_for_delivery`, `delivered`, `picked_up`, `failed_delivery`, `cancelled`.
  - **Hard Operational Gate:** Delivery or pickup **cannot** transition to `ready_for_pickup`, `ready_for_delivery`, `out_for_delivery`, `delivered`, or `picked_up` until the order's `fulfillment_status` is `fulfilled` or `fulfilled_with_exception`.
  - Records `confirmed_by` and `confirmed_at` when handed over to the customer.

### I. Staff and Role Management
- **Purpose:** Controls who can access the system and what each employee is allowed to see or modify.
- **Key Features:**
  - Admin creates staff accounts, assigns role(s), resets passwords, and activates/deactivates accounts (soft-deactivation preserves historical audit trails!).
  - Native Laravel RBAC (`roles`, `permissions`, `permission_role`, `role_user`) paired with Laravel **Policies** and **Gates**—transparent, lightweight, and zero black-box packages.

### J. Reports and Analytics
- **Purpose:** Turns daily operations into clear business insights for decision-making.
- **Key Reports (all filterable by date range):**
  - Sales reports: Daily, Weekly, Monthly, Annual revenue (net of discounts & refunds, plus collected cash vs. total billed).
  - Order metrics: Total, pending, completed, cancelled orders.
  - Receivables: Unpaid & partially paid orders with remaining balances.
  - Product performance: Top-selling products/variants by quantity and revenue.
  - Kitchen performance: Tasks completed, total produced vs. rejected units (spoilage/waste rate), staff workload.
  - Fulfillment performance: Verification pass rate, missing/damaged counts, approved exceptions log.
  - Delivery performance: On-time vs. failed deliveries, pickup vs. delivery split, completions per rider.
- **Exports:** Clean CSV exports (native PHP streaming—fast and memory-safe) and printable/PDF summary reports (using a single focused PDF library like `barryvdh/laravel-dompdf` when we reach Phase 7, or browser print-styled views if you prefer zero extra packages).

### K. System Settings
- **Purpose:** Allows the Owner/Admin to configure business rules without editing code.
- **Key Settings:** Business name, contact info, address, logo, currency symbol, timezone, order reference prefix (`ZOI`), kitchen auto-queue rule (*"Queue immediately on order confirmation"* vs. *"Queue only after minimum down payment"*), default delivery fee, Order Staff discount limit, and payment-before-handoff policy (*warn* vs. *require full payment before pickup/delivery*).

### L. Activity & Audit Logging
- **Purpose:** Accountability across every sensitive business event.
- **Tracked Events:** Order created/confirmed/edited/cancelled, discount applied, payment recorded/voided/refunded, production status & quantity changes, fulfillment verifications & exceptions, delivery assignments & confirmations, staff role changes, and settings updates.

---

## 3. Complete User-Role Permission Matrix

### Authorization Design (Beginner Explanation)

In Laravel, we enforce permissions at **two levels**:
1. **Gates** check general abilities like `Gate::allows('reports.view')`.
2. **Policies** check actions on a *specific model*, like `$user->can('confirmDelivery', $delivery)`—which checks both the user's role **and** whether `$delivery->assigned_to === $user->id` (or if the user is an Admin).

> [!TIP]
> **Why `role_user` (many-to-many) instead of a single `role` column?**
> In a real pastry and pasta shop, on busy holidays one trusted employee might cover both **Order Intake** and **Fulfillment**. Using a small `role_user` pivot table lets an employee hold one role normally—or two roles when needed—without rewriting our database later.

### Permission Matrix Across the 5 Core Roles

**Legend:** `Full` = Full Access | `View` = Read-Only | `Scoped` = Assigned/Own Records Only | `Limited` = Within Configured Rules | `—` = Denied (403 Forbidden)

| Module / Capability | Administrator / Owner | Order Staff | Kitchen Staff | Fulfillment Staff | Delivery Staff |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Dashboard** | Full (All KPIs & Charts) | Sales Intake & Order KPIs | Kitchen Queue Dashboard | Fulfillment Queue Dashboard | My Deliveries Dashboard |
| **Orders: View List & Details** | Full | Full | View (Production-relevant fields, no revenue totals) | View (Item & fulfillment details, no revenue totals) | Scoped (Assigned deliveries/pickups only) |
| **Orders: Create & Confirm** | Full | Full | — | — | — |
| **Orders: Edit Draft / Pending** | Full | Full | — | — | — |
| **Orders: Edit Confirmed Order** | Full | — | — | — | — |
| **Orders: Apply Discount** | Full (Any valid amount) | Limited (Up to Settings cap, or disabled) | — | — | — |
| **Orders: Cancel Order** | Full (Any non-completed) | Limited (Draft / Pending only) | — | — | — |
| **Products & Categories: View** | Full | View | View | View | — |
| **Products & Categories: Create / Edit / Archive** | Full | — | — | — | — |
| **Customers: View & Search** | Full | Full | — | View (Name/Notes only) | Scoped (Recipient contact on assigned delivery) |
| **Customers: Create / Edit** | Full | Full | — | — | — |
| **Customers: Archive / Delete** | Full | — | — | — | — |
| **Payments: View History & Balances** | Full | Full | — | — | Scoped (Remaining balance badge only for COD) |
| **Payments: Record Payment / Down Payment** | Full | Full | — | — | — |
| **Payments: Void Payment / Issue Refund** | Full | — | — | — | — |
| **Kitchen: View Production Queue** | Full | View (Status only) | Full (All or assigned queue) | View (To plan packing) | — |
| **Kitchen: Assign Production Tasks** | Full | — | Limited (Self-claim if unassigned) | — | — |
| **Kitchen: Update Progress & Quantities** | Full | — | Full / Scoped (Assigned tasks) | — | — |
| **Fulfillment: View Queue & Checks** | Full | View (Status only) | View (Feedback on rejects) | Full | View (Ready status only) |
| **Fulfillment: Record Verification & Discrepancies** | Full | — | — | Full | — |
| **Fulfillment: Approve Fulfillment Exception** | Full | — | — | — | — |
| **Delivery/Pickup: View All Schedules** | Full | View | — | View | Scoped (Assigned tasks + Ready pickups) |
| **Delivery/Pickup: Assign Rider & Schedule** | Full | Full | — | Limited (Mark ready) | — |
| **Delivery/Pickup: Mark Out for Delivery / Confirm / Failed** | Full | Limited (Confirm walk-in pickup) | — | — | Scoped (Assigned deliveries / pickups) |
| **Reports & Exports (CSV/PDF)** | Full | — | — | — | — |
| **Staff & Roles Management** | Full | — | — | — | — |
| **System Settings & Audit Logs** | Full | — | — | — | — |

---

## 4. Detailed Order-to-Production-to-Fulfillment-to-Delivery Workflow

### Core Architectural Principle: Separate State Tracks

A very common beginner mistake is storing only a single `status` column on `orders` (like `pending`, `paid`, `baking`, `delivered`). That immediately breaks down in real food businesses because:
- A customer might pay a 50% deposit while the cake is still in the oven.
- Half the pasta trays might be verified and boxed while the other half are still baking.
- A customer might pay in full *before* kitchen production even starts, or pay the remaining balance upon pickup.

Therefore, our system tracks **five clean, independent status dimensions** that stay coordinated through our Service Layer:

| Track | Stored On | Allowed Statuses |
| :--- | :--- | :--- |
| **1. Order Lifecycle** | `orders.status` | `draft` -> `pending` -> `confirmed` -> `in_progress` -> `completed` (or `cancelled`) |
| **2. Payment Lifecycle** | `orders.payment_status` | `unpaid`, `partially_paid`, `fully_paid`, `partially_refunded`, `refunded` |
| **3. Kitchen Production** | `production_tasks.status` (per item) | `queued`, `preparing`, `cooking_baking`, `quality_checking`, `completed`, `on_hold`, `cancelled` |
| **4. Fulfillment / QC** | `orders.fulfillment_status` (rolled up from `fulfillment_checks`) | `pending`, `partially_fulfilled`, `fulfilled`, `fulfilled_with_exception` |
| **5. Delivery / Pickup** | `deliveries.status` | `awaiting_fulfillment` -> `ready_for_pickup` / `ready_for_delivery` -> `out_for_delivery` -> `delivered` / `picked_up` (or `failed_delivery`, `cancelled`) |

### End-to-End Operational Flowchart

```mermaid
flowchart TD
    Start(["1. Order Intake"]) --> CreateOrder["Order Staff creates Order + Items (Prices snapshotted)"]
    CreateOrder --> PayTrack["Parallel Payment Track: Record Down / Partial / Full Payment anytime"]
    CreateOrder --> Confirm{"2. Confirm Order?"}
    Confirm -->|"Draft / Pending"| WaitConfirm["Order remains editable; Not sent to Kitchen"]
    Confirm -->|"Confirmed (meets configured queue rule)"| SpawnTasks["DB Transaction: Generate ProductionTask per OrderItem + Create Delivery record (awaiting_fulfillment)"]

    SpawnTasks --> KitchenQueue["3. Kitchen Production Queue (Status: queued)"]
    KitchenQueue --> KitchenWork["Kitchen updates batch progress: started, completed, rejected (Partial quantities supported)"]
    KitchenWork --> KitchenCheck{"All required units completed?"}
    KitchenCheck -->|"Partial completed (e.g., 6 of 10)"| FulfillPartial["4. Fulfillment can inspect and verify completed batch"]
    KitchenCheck -->|"All completed (e.g., 10 of 10)"| FulfillInspect["4. Fulfillment Quality Check (Separate from Kitchen)"]

    FulfillPartial --> KitchenWork
    FulfillInspect --> QCOutcome{"Verification Result"}
    QCOutcome -->|"Missing / Damaged / Rejected"| HandleIssue{"Rework or Admin Exception?"}
    HandleIssue -->|"Send back for replacement"| Rework["Kitchen produces replacement units"]
    Rework --> FulfillInspect
    HandleIssue -->|"Owner approves exception"| ExceptionDone["Order Fulfillment: fulfilled_with_exception (Logged with Admin ID + Reason)"]
    QCOutcome -->|"All ordered quantities verified"| FulfilledDone["Order Fulfillment: fulfilled (Verified by Staff ID + Timestamp)"]

    FulfilledDone --> GateCheck["5. Hard Fulfillment Gate Passed"]
    ExceptionDone --> GateCheck

    GateCheck --> Method{"Pickup or Delivery?"}
    Method -->|"Pickup"| ReadyPickup["Status: ready_for_pickup"]
    ReadyPickup --> ConfirmPickup["Staff confirms Pickup (confirmed_by + confirmed_at) → picked_up"]

    Method -->|"Delivery"| ReadyDelivery["Status: ready_for_delivery → Assign Rider"]
    ReadyDelivery --> OutDelivery["Rider marks out_for_delivery"]
    OutDelivery --> DeliveryResult{"Handoff Result"}
    DeliveryResult -->|"Success"| ConfirmDelivery["Rider confirms Delivery (confirmed_by + confirmed_at) → delivered"]
    DeliveryResult -->|"Customer unavailable"| FailedDelivery["Status: failed_delivery (Log remarks, reschedule attempt)"]
    FailedDelivery --> ReadyDelivery

    ConfirmPickup --> CompleteOrder["6. Order Status → completed (Payment status remains independent if COD balance due)"]
    ConfirmDelivery --> CompleteOrder
```

### Concrete Walkthrough Example (Partial Production + Partial Fulfillment)

Suppose Customer **Maria Santos** orders:
- **Item A:** 10 Red Velvet Cupcakes
- **Item B:** 5 Baked Lasagna Trays

1. **Order Confirmed:** `OrderService::confirm()` runs inside `DB::transaction()`:
   - Sets `orders.status = 'confirmed'`, records `confirmed_by` and `confirmed_at`.
   - Creates `ProductionTask #1` (10 Cupcakes, `queued`) and `ProductionTask #2` (5 Lasagna Trays, `queued`).
   - Creates `Delivery #1` (`delivery`, status: `awaiting_fulfillment`).
2. **Partial Kitchen Production:**
   - Baker finishes 6 cupcakes first -> logs `quantity_completed_delta = 6`. Task #1 shows **Completed: 6 | Remaining: 4** (status remains `cooking_baking` or `preparing`).
   - Pasta cook finishes 3 lasagna trays -> Task #2 shows **Completed: 3 | Remaining: 2**.
3. **Partial Fulfillment Verification:**
   - Fulfillment Staff inspects the 3 finished lasagna trays -> verifies 3 good trays (`quantity_verified = 3`).
   - Fulfillment screen displays for Lasagna: **Ordered: 5 | Kitchen Done: 3 | Verified: 3 | Remaining to Verify: 2**.
   - Order's `fulfillment_status` becomes `partially_fulfilled`. Delivery status **remains locked** at `awaiting_fulfillment` because the order is not fully verified yet!
4. **Damage During Inspection (Edge Case):**
   - Kitchen finishes the remaining 2 lasagna trays (total Kitchen Done: 5) and 4 cupcakes (total Kitchen Done: 10).
   - Fulfillment verifies all 10 cupcakes (`Verified: 10/10`), and inspects the 2 new lasagna trays—1 is good, 1 was cracked during transfer (`verified: 1`, `damaged: 1`).
   - Now Lasagna stands at **Ordered: 5 | Verified: 4 | Remaining: 1**.
   - **Choice 1 (Standard):** Fulfillment alerts Kitchen to remake 1 tray -> Kitchen completes 1 replacement -> Fulfillment verifies the 5th tray -> Order becomes `fulfilled`.
   - **Choice 2 (Exception):** Customer agrees to accept 4 trays and receive a refund for 1 tray -> Admin records an **Approved Fulfillment Exception** (`exception_approved_by = Admin`, `exception_reason = "Customer agreed to 4 trays; 1 tray refunded"`) -> Order becomes `fulfilled_with_exception`.
5. **Delivery & Completion:**
   - Only *now* does the Delivery gate unlock (`ready_for_delivery`).
   - Rider is assigned -> marks `out_for_delivery` -> delivers to Maria -> confirms `delivered` (`confirmed_by = Rider`, `confirmed_at = now()`).
   - Order transitions to `completed`. If Maria paid 50% online and 50% cash on delivery, Order Staff/Admin records the remaining cash payment so `payment_status` becomes `fully_paid`.

---

## 5. Normalized MySQL Database Design

### Beginner Explanation: What Is Database Normalization?

**Normalization** means organizing tables so every piece of data has **one authoritative home**:
- **1st Normal Form (1NF):** No comma-separated lists inside one column (we use a separate `order_items` table instead of putting `"Cake, Lasagna"` in `orders`).
- **2nd Normal Form (2NF):** Every non-key column depends on the entire table's primary key (product details live in `products`, not repeated in every `order_items` row—*except* intentional historical snapshots like `unit_price` at purchase time!).
- **3rd Normal Form (3NF):** No duplicate calculated/unrelated data across tables (e.g., `delivery_fee` lives **only** on `orders` for billing, never duplicated on `deliveries`).

> [!IMPORTANT]
> **Design Decision — `VARCHAR` + PHP Enums vs. MySQL `ENUM`:**
> We will store status columns as indexed `VARCHAR(30)` in MySQL and enforce strict allowed values in Laravel using **PHP 8.1+ Backed Enums** (e.g., `OrderStatus::Confirmed`). Why? Altering a MySQL `ENUM` column later requires locking and rebuilding the table, whereas PHP Enums give full type-safety, readable methods (`$order->status->label()`, `$order->status->color()`), and painless future status additions.

### Complete Table Specifications (18 Tables)

#### 1. `users` (Staff Accounts)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, Auto-increment |
| `name` | `VARCHAR(150)` | NOT NULL |
| `email` | `VARCHAR(150)` | UNIQUE, NOT NULL |
| `phone` | `VARCHAR(30)` | NULLABLE |
| `password` | `VARCHAR(255)` | NOT NULL (hashed) |
| `is_active` | `BOOLEAN` | DEFAULT `true`, INDEX |
| `remember_token` | `VARCHAR(100)` | NULLABLE |
| `last_login_at` | `TIMESTAMP` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |
| `deleted_at` | `TIMESTAMP` | Soft delete (preserves FK audit history) |

#### 2. `roles`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `name` | `VARCHAR(60)` | NOT NULL (e.g., `Administrator`, `Kitchen Staff`) |
| `slug` | `VARCHAR(60)` | UNIQUE, NOT NULL (e.g., `admin`, `kitchen_staff`) |
| `description` | `VARCHAR(255)` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 3. `permissions`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `name` | `VARCHAR(100)` | NOT NULL (e.g., `Approve Fulfillment Exception`) |
| `slug` | `VARCHAR(100)` | UNIQUE, NOT NULL (e.g., `fulfillment.approve_exception`) |
| `module` | `VARCHAR(50)` | NOT NULL, INDEX (groups permissions in UI) |
| `description` | `VARCHAR(255)` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 4. `role_user` (Pivot: Staff <-> Roles)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `role_id` | `BIGINT UNSIGNED` | FK -> `roles.id` (`ON DELETE CASCADE`) |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE CASCADE`) |
| *(Primary Key)* | Composite `(role_id, user_id)` | Prevents duplicate role assignment |

#### 5. `permission_role` (Pivot: Roles <-> Permissions)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `permission_id` | `BIGINT UNSIGNED` | FK -> `permissions.id` (`ON DELETE CASCADE`) |
| `role_id` | `BIGINT UNSIGNED` | FK -> `roles.id` (`ON DELETE CASCADE`) |
| *(Primary Key)* | Composite `(permission_id, role_id)` | Prevents duplicate grants |

#### 6. `customers`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `name` | `VARCHAR(150)` | NOT NULL, INDEX |
| `phone` | `VARCHAR(30)` | NOT NULL, INDEX |
| `email` | `VARCHAR(150)` | NULLABLE, INDEX |
| `address` | `TEXT` | NULLABLE |
| `notes` | `TEXT` | NULLABLE (allergies, preferences) |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |
| `deleted_at` | `TIMESTAMP` | Soft delete (cannot hard-delete customer with orders) |

#### 7. `categories`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `name` | `VARCHAR(100)` | NOT NULL |
| `slug` | `VARCHAR(120)` | UNIQUE, NOT NULL |
| `description` | `TEXT` | NULLABLE |
| `sort_order` | `INT UNSIGNED` | DEFAULT `0` |
| `is_active` | `BOOLEAN` | DEFAULT `true`, INDEX |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |
| `deleted_at` | `TIMESTAMP` | Soft delete |

#### 8. `products`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `category_id` | `BIGINT UNSIGNED` | FK -> `categories.id` (`ON DELETE RESTRICT`), INDEX |
| `name` | `VARCHAR(150)` | NOT NULL, INDEX |
| `slug` | `VARCHAR(170)` | UNIQUE, NOT NULL |
| `description` | `TEXT` | NULLABLE |
| `image_path` | `VARCHAR(255)` | NULLABLE |
| `is_available` | `BOOLEAN` | DEFAULT `true`, INDEX |
| `is_archived` | `BOOLEAN` | DEFAULT `false`, INDEX |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |
| `deleted_at` | `TIMESTAMP` | Soft delete |

#### 9. `product_variants`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `product_id` | `BIGINT UNSIGNED` | FK -> `products.id` (`ON DELETE RESTRICT`), INDEX |
| `name` | `VARCHAR(100)` | NOT NULL (e.g., `8-inch Round`, `Party Tray 10-12 pax`) |
| `sku` | `VARCHAR(60)` | UNIQUE, NULLABLE |
| `price` | `DECIMAL(12,2)` | NOT NULL (always exact decimal for money!) |
| `is_available` | `BOOLEAN` | DEFAULT `true`, INDEX |
| `sort_order` | `INT UNSIGNED` | DEFAULT `0` |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |
| `deleted_at` | `TIMESTAMP` | Soft delete |

#### 10. `orders`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `order_reference` | `VARCHAR(30)` | UNIQUE, NOT NULL (e.g., `ZOI-20261223-0001`) |
| `customer_id` | `BIGINT UNSIGNED` | FK -> `customers.id` (`ON DELETE RESTRICT`), INDEX |
| `created_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`) |
| `fulfillment_type` | `VARCHAR(20)` | NOT NULL (`pickup` or `delivery`) |
| `requested_date` | `DATE` | NOT NULL, INDEX (customer's requested date) |
| `requested_time` | `TIME` | NULLABLE |
| `status` | `VARCHAR(30)` | NOT NULL, DEFAULT `'pending'`, INDEX |
| `payment_status` | `VARCHAR(30)` | NOT NULL, DEFAULT `'unpaid'`, INDEX |
| `fulfillment_status` | `VARCHAR(30)` | NOT NULL, DEFAULT `'pending'`, INDEX |
| `subtotal_amount` | `DECIMAL(12,2)` | NOT NULL, DEFAULT `0.00` |
| `discount_amount` | `DECIMAL(12,2)` | NOT NULL, DEFAULT `0.00` |
| `discount_reason` | `VARCHAR(255)` | NULLABLE |
| `discount_approved_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE |
| `delivery_fee` | `DECIMAL(12,2)` | NOT NULL, DEFAULT `0.00` (single source of truth for fee) |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, DEFAULT `0.00` |
| `amount_paid` | `DECIMAL(12,2)` | NOT NULL, DEFAULT `0.00` (synced inside PaymentService transaction) |
| `special_instructions` | `TEXT` | NULLABLE |
| `confirmed_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE |
| `confirmed_at` | `TIMESTAMP` | NULLABLE |
| `cancelled_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE |
| `cancelled_at` | `TIMESTAMP` | NULLABLE |
| `cancellation_reason` | `TEXT` | NULLABLE |
| `completed_at` | `TIMESTAMP` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps, INDEX on `created_at` |
| `deleted_at` | `TIMESTAMP` | Soft delete (restricted—orders use `cancelled`, never hard-deleted) |

#### 11. `order_items`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `order_id` | `BIGINT UNSIGNED` | FK -> `orders.id` (`ON DELETE RESTRICT`), INDEX |
| `product_id` | `BIGINT UNSIGNED` | FK -> `products.id` (`ON DELETE RESTRICT`) |
| `product_variant_id` | `BIGINT UNSIGNED` | FK -> `product_variants.id` (`ON DELETE RESTRICT`) |
| `product_name_snapshot` | `VARCHAR(150)` | NOT NULL (historical snapshot) |
| `variant_name_snapshot` | `VARCHAR(100)` | NOT NULL (historical snapshot) |
| `unit_price` | `DECIMAL(12,2)` | NOT NULL (historical price frozen at order time!) |
| `quantity` | `INT UNSIGNED` | NOT NULL (`>= 1`) |
| `line_total` | `DECIMAL(12,2)` | NOT NULL (`unit_price * quantity`) |
| `special_instructions` | `TEXT` | NULLABLE (e.g., cake dedication text) |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 12. `payments`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `order_id` | `BIGINT UNSIGNED` | FK -> `orders.id` (`ON DELETE RESTRICT`), INDEX |
| `payment_type` | `VARCHAR(20)` | NOT NULL (`down_payment`, `payment`, `refund`) |
| `amount` | `DECIMAL(12,2)` | NOT NULL (always `> 0.00`; direction defined by `payment_type`) |
| `payment_method` | `VARCHAR(30)` | NOT NULL (`cash`, `bank_transfer`, `e_wallet`, `card`, `other`) |
| `reference_number` | `VARCHAR(100)` | NULLABLE, INDEX |
| `idempotency_key` | `VARCHAR(64)` | UNIQUE, NULLABLE (blocks accidental double-submissions) |
| `paid_at` | `DATETIME` | NOT NULL, INDEX |
| `status` | `VARCHAR(20)` | NOT NULL, DEFAULT `'posted'`, INDEX (`posted`, `voided`) |
| `notes` | `TEXT` | NULLABLE |
| `recorded_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`) |
| `voided_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE |
| `voided_at` | `TIMESTAMP` | NULLABLE |
| `void_reason` | `TEXT` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps (no hard deletes!) |

#### 13. `production_tasks`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `order_id` | `BIGINT UNSIGNED` | FK -> `orders.id` (`ON DELETE RESTRICT`), INDEX |
| `order_item_id` | `BIGINT UNSIGNED` | FK -> `order_items.id` (`ON DELETE RESTRICT`), UNIQUE |
| `assigned_to` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE, INDEX |
| `status` | `VARCHAR(30)` | NOT NULL, DEFAULT `'queued'`, INDEX |
| `quantity_required` | `INT UNSIGNED` | NOT NULL |
| `quantity_started` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` (may exceed required if rework needed) |
| `quantity_completed` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` (good completed units) |
| `quantity_rejected` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` (spoiled/burnt units) |
| `due_date` | `DATE` | NOT NULL, INDEX |
| `started_at` | `TIMESTAMP` | NULLABLE |
| `completed_at` | `TIMESTAMP` | NULLABLE |
| `remarks` | `TEXT` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 14. `production_updates` (Immutable Batch Progress History)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `production_task_id` | `BIGINT UNSIGNED` | FK -> `production_tasks.id` (`ON DELETE RESTRICT`), INDEX |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`) |
| `previous_status` | `VARCHAR(30)` | NOT NULL |
| `new_status` | `VARCHAR(30)` | NOT NULL |
| `quantity_started_delta` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `quantity_completed_delta` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `quantity_rejected_delta` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `remarks` | `TEXT` | NULLABLE |
| `created_at` | `TIMESTAMP` | NOT NULL, INDEX (immutable log; no `updated_at`) |

#### 15. `fulfillment_checks` (Separate QC & Packing Verification Log)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `order_id` | `BIGINT UNSIGNED` | FK -> `orders.id` (`ON DELETE RESTRICT`), INDEX |
| `order_item_id` | `BIGINT UNSIGNED` | FK -> `order_items.id` (`ON DELETE RESTRICT`), INDEX |
| `checked_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`) |
| `quantity_verified` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `quantity_missing` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `quantity_damaged` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `quantity_rejected` | `INT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `check_status` | `VARCHAR(30)` | NOT NULL (`verified`, `partial`, `discrepancy`, `exception_approved`) |
| `is_exception` | `BOOLEAN` | NOT NULL, DEFAULT `false` |
| `exception_approved_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE |
| `exception_reason` | `TEXT` | NULLABLE |
| `remarks` | `TEXT` | NULLABLE |
| `checked_at` | `TIMESTAMP` | NOT NULL, INDEX |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 16. `deliveries` (Handles Both Delivery and Pickup Logistics)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `order_id` | `BIGINT UNSIGNED` | FK -> `orders.id` (`ON DELETE RESTRICT`), UNIQUE |
| `method` | `VARCHAR(20)` | NOT NULL (`delivery` or `pickup`) |
| `recipient_name` | `VARCHAR(150)` | NULLABLE |
| `recipient_phone` | `VARCHAR(30)` | NULLABLE |
| `delivery_address` | `TEXT` | NULLABLE (required when `method = 'delivery'`) |
| `scheduled_date` | `DATE` | NOT NULL, INDEX (operational schedule; may differ from `requested_date` if rescheduled) |
| `scheduled_time` | `TIME` | NULLABLE |
| `assigned_to` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE, INDEX |
| `status` | `VARCHAR(30)` | NOT NULL, DEFAULT `'awaiting_fulfillment'`, INDEX |
| `attempt_count` | `TINYINT UNSIGNED` | NOT NULL, DEFAULT `0` |
| `dispatched_at` | `TIMESTAMP` | NULLABLE |
| `confirmed_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE RESTRICT`), NULLABLE |
| `confirmed_at` | `TIMESTAMP` | NULLABLE |
| `remarks` | `TEXT` | NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 17. `settings`
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `group` | `VARCHAR(50)` | NOT NULL, INDEX (e.g., `business`, `orders`, `production`, `delivery`) |
| `key` | `VARCHAR(100)` | UNIQUE, NOT NULL (e.g., `production.auto_queue_trigger`) |
| `value` | `TEXT` | NULLABLE |
| `type` | `VARCHAR(20)` | NOT NULL, DEFAULT `'string'` (`string`, `integer`, `decimal`, `boolean`, `json`) |
| `updated_by` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE SET NULL`), NULLABLE |
| `created_at`, `updated_at` | `TIMESTAMP` | Laravel timestamps |

#### 18. `activity_logs` (Polymorphic Audit Trail)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id` (`ON DELETE SET NULL`), NULLABLE, INDEX |
| `action` | `VARCHAR(100)` | NOT NULL, INDEX (e.g., `order.confirmed`, `payment.voided`) |
| `subject_type` | `VARCHAR(120)` | NOT NULL (e.g., `App\Models\Order`) |
| `subject_id` | `BIGINT UNSIGNED` | NOT NULL |
| `description` | `VARCHAR(255)` | NOT NULL |
| `old_values` | `JSON` | NULLABLE |
| `new_values` | `JSON` | NULLABLE |
| `ip_address` | `VARCHAR(45)` | NULLABLE |
| `user_agent` | `VARCHAR(255)` | NULLABLE |
| `created_at` | `TIMESTAMP` | NOT NULL, INDEX |
| *(Composite Index)* | `(subject_type, subject_id)` | Fast history lookup for any order, payment, or task |

---

## 6. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o{ role_user : "assigned"
    roles ||--o{ role_user : "granted_to"
    roles ||--o{ permission_role : "has"
    permissions ||--o{ permission_role : "belongs_to"

    categories ||--o{ products : "organizes"
    products ||--o{ product_variants : "has_variants"

    customers ||--o{ orders : "places"
    users ||--o{ orders : "creates_confirms_cancels"

    orders ||--o{ order_items : "contains"
    products ||--o{ order_items : "referenced_by"
    product_variants ||--o{ order_items : "snapshotted_in"

    orders ||--o{ payments : "paid_via"
    users ||--o{ payments : "records_or_voids"

    orders ||--o{ production_tasks : "queues"
    order_items ||--o| production_tasks : "produces"
    users ||--o{ production_tasks : "assigned_kitchen_staff"
    production_tasks ||--o{ production_updates : "tracks_batches"
    users ||--o{ production_updates : "logs_progress"

    orders ||--o{ fulfillment_checks : "verified_by"
    order_items ||--o{ fulfillment_checks : "checked_via"
    users ||--o{ fulfillment_checks : "verifies_or_approves"

    orders ||--o| deliveries : "fulfilled_via"
    users ||--o{ deliveries : "assigned_or_confirms"

    users ||--o{ activity_logs : "performs"
    users ||--o{ settings : "updates"

    users {
        bigint id PK
        varchar name
        varchar email UK
        varchar phone
        varchar password
        boolean is_active
        timestamp deleted_at
    }

    roles {
        bigint id PK
        varchar name
        varchar slug UK
    }

    permissions {
        bigint id PK
        varchar name
        varchar slug UK
        varchar module
    }

    role_user {
        bigint role_id PK,FK
        bigint user_id PK,FK
    }

    permission_role {
        bigint permission_id PK,FK
        bigint role_id PK,FK
    }

    customers {
        bigint id PK
        varchar name
        varchar phone
        varchar email
        text address
        text notes
        timestamp deleted_at
    }

    categories {
        bigint id PK
        varchar name
        varchar slug UK
        boolean is_active
        timestamp deleted_at
    }

    products {
        bigint id PK
        bigint category_id FK
        varchar name
        varchar slug UK
        varchar image_path
        boolean is_available
        boolean is_archived
        timestamp deleted_at
    }

    product_variants {
        bigint id PK
        bigint product_id FK
        varchar name
        varchar sku UK
        decimal price
        boolean is_available
        timestamp deleted_at
    }

    orders {
        bigint id PK
        varchar order_reference UK
        bigint customer_id FK
        bigint created_by FK
        varchar fulfillment_type
        date requested_date
        varchar status
        varchar payment_status
        varchar fulfillment_status
        decimal subtotal_amount
        decimal discount_amount
        decimal delivery_fee
        decimal total_amount
        decimal amount_paid
        timestamp deleted_at
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        bigint product_variant_id FK
        varchar product_name_snapshot
        varchar variant_name_snapshot
        decimal unit_price
        int quantity
        decimal line_total
    }

    payments {
        bigint id PK
        bigint order_id FK
        varchar payment_type
        decimal amount
        varchar payment_method
        varchar reference_number
        varchar idempotency_key UK
        datetime paid_at
        varchar status
        bigint recorded_by FK
        bigint voided_by FK
    }

    production_tasks {
        bigint id PK
        bigint order_id FK
        bigint order_item_id UK,FK
        bigint assigned_to FK
        varchar status
        int quantity_required
        int quantity_started
        int quantity_completed
        int quantity_rejected
        date due_date
    }

    production_updates {
        bigint id PK
        bigint production_task_id FK
        bigint user_id FK
        varchar previous_status
        varchar new_status
        int quantity_started_delta
        int quantity_completed_delta
        int quantity_rejected_delta
        timestamp created_at
    }

    fulfillment_checks {
        bigint id PK
        bigint order_id FK
        bigint order_item_id FK
        bigint checked_by FK
        int quantity_verified
        int quantity_missing
        int quantity_damaged
        int quantity_rejected
        varchar check_status
        boolean is_exception
        bigint exception_approved_by FK
        timestamp checked_at
    }

    deliveries {
        bigint id PK
        bigint order_id UK,FK
        varchar method
        text delivery_address
        date scheduled_date
        bigint assigned_to FK
        varchar status
        tinyint attempt_count
        bigint confirmed_by FK
        timestamp confirmed_at
    }

    settings {
        bigint id PK
        varchar group
        varchar key UK
        text value
        varchar type
        bigint updated_by FK
    }

    activity_logs {
        bigint id PK
        bigint user_id FK
        varchar action
        varchar subject_type
        bigint subject_id
        json old_values
        json new_values
        timestamp created_at
    }
```

---

## 7. Recommended Laravel Folder Structure

> [!NOTE]
> We will verify your exact installed PHP and Laravel version in Phase 2 before creating files. The structure below follows modern Laravel conventions, keeping everything predictable and easy to navigate.

```text
zoi-management-system/
├── app/
│   ├── Enums/                          # Type-safe status enums (OrderStatus, PaymentStatus, ProductionStatus, etc.)
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/                   # Login, logout, password updates
│   │   │   ├── DashboardController.php
│   │   │   ├── OrderController.php
│   │   │   ├── CategoryController.php
│   │   │   ├── ProductController.php
│   │   │   ├── CustomerController.php
│   │   │   ├── PaymentController.php
│   │   │   ├── ProductionController.php
│   │   │   ├── FulfillmentController.php
│   │   │   ├── DeliveryController.php
│   │   │   ├── ReportController.php
│   │   │   ├── StaffController.php
│   │   │   └── SettingController.php
│   │   ├── Middleware/
│   │   │   └── EnsureUserIsActive.php  # Blocks deactivated staff immediately
│   │   └── Requests/                   # Form Request validation grouped by module
│   │       ├── Orders/                 # StoreOrderRequest, UpdateOrderRequest, CancelOrderRequest
│   │       ├── Products/               # StoreProductRequest, UpdateProductRequest
│   │       ├── Customers/              # StoreCustomerRequest, UpdateCustomerRequest
│   │       ├── Payments/               # StorePaymentRequest, VoidPaymentRequest
│   │       ├── Production/             # UpdateProductionProgressRequest
│   │       ├── Fulfillment/            # StoreFulfillmentCheckRequest, ApproveExceptionRequest
│   │       └── Delivery/               # UpdateDeliveryStatusRequest, ConfirmHandoffRequest
│   ├── Models/                         # Eloquent models with relationships, casts, and scopes
│   │   ├── User.php, Role.php, Permission.php
│   │   ├── Customer.php, Category.php, Product.php, ProductVariant.php
│   │   ├── Order.php, OrderItem.php, Payment.php
│   │   ├── ProductionTask.php, ProductionUpdate.php
│   │   ├── FulfillmentCheck.php, Delivery.php
│   │   └── Setting.php, ActivityLog.php
│   ├── Policies/                       # Authorization rules per model
│   │   ├── OrderPolicy.php, PaymentPolicy.php, ProductPolicy.php
│   │   ├── ProductionTaskPolicy.php, FulfillmentPolicy.php, DeliveryPolicy.php
│   │   └── UserPolicy.php
│   ├── Services/                       # Core business logic & DB transactions
│   │   ├── ActivityLogService.php
│   │   ├── SettingService.php
│   │   ├── OrderService.php
│   │   ├── PaymentService.php
│   │   ├── ProductionService.php
│   │   ├── FulfillmentService.php
│   │   ├── DeliveryService.php
│   │   └── ReportService.php
│   └── Providers/
│       └── AppServiceProvider.php      # Gate definitions & global bindings
├── database/
│   ├── factories/                      # Model factories for clean automated testing
│   ├── migrations/                     # Ordered timestamped MySQL schema migrations
│   └── seeders/                        # Roles, permissions, default settings, sample bakery data
├── resources/
│   ├── css/app.css                     # Tailwind CSS + warm bakery design tokens
│   ├── js/app.js                       # Alpine.js + Vite entry point
│   └── views/
│       ├── layouts/                    # app.blade.php (sidebar layout), guest.blade.php (login)
│       ├── components/                 # Reusable Blade UI (badge, card, modal, stat-card, table, alert)
│       ├── dashboard/                  # Role-specific dashboard views
│       ├── orders/
│       ├── products/
│       ├── categories/
│       ├── customers/
│       ├── payments/
│       ├── production/                 # Dedicated Kitchen Production Board
│       ├── fulfillment/                # Dedicated QC & Packing Verification UI
│       ├── deliveries/                 # Dedicated Delivery & Pickup UI
│       ├── reports/
│       ├── staff/
│       └── settings/
├── routes/
│   └── web.php                         # Clean, grouped, named routes with middleware
├── tests/
│   ├── Unit/                           # Calculation, enum, and service logic tests
│   └── Feature/                        # End-to-end HTTP, auth, workflow, and edge-case tests
├── .env.example                        # Safe environment template (no real passwords!)
└── vite.config.js                      # Frontend asset bundler config
```

---

## 8. Development Roadmap & Module Dependencies

Each phase builds directly on the verified foundation of the previous phase so we never have to rewrite finished work.

```mermaid
flowchart LR
    P1["Phase 1: Architecture & ERD"] --> P2["Phase 2: Laravel, MySQL, Tailwind, Git Setup"]
    P2 --> P3["Phase 3: Migrations, Models, Enums & Seeders"]
    P3 --> P4["Phase 4: Auth, RBAC, Policies & App Layout"]
    P4 --> P5A["Phase 5A: Categories, Products & Customers"]
    P5A --> P5B["Phase 5B: Orders & Price Snapshots"]
    P5B --> P5C["Phase 5C: Payments & Balance Engine"]
    P5B --> P6A["Phase 6A: Kitchen Production Queue"]
    P6A --> P6B["Phase 6B: Fulfillment & Quality Checking"]
    P6B --> P6C["Phase 6C: Delivery & Pickup Handoff"]
    P5C --> P7["Phase 7: Role Dashboards, Charts, Reports & Exports"]
    P6C --> P7
    P7 --> P8["Phase 8: Security Audit, Optimization & Full QA Suite"]
    P8 --> P9["Phase 9: Production Deployment & Backups"]
```

| Phase | Core Deliverables | Key Dependency | Verification Gate Before Moving On |
| :--- | :--- | :--- | :--- |
| **Phase 1** *(Current)* | Architecture, workflows, RBAC matrix, MySQL schema, ERD, risks | User approval | You review & approve this blueprint |
| **Phase 2** | Fresh Laravel install, MySQL DB connection, Tailwind + Alpine + Vite, Git repo | Local PHP/Composer/Node/MySQL | App boots locally; `php artisan migrate` connects cleanly |
| **Phase 3** | All 18 migrations, Eloquent models, relationships, PHP Enums, seeders & factories | Phase 2 | `migrate:fresh --seed` succeeds; relationship unit tests pass |
| **Phase 4** | Authentication, `EnsureUserIsActive`, RBAC Gates/Policies, minimalist sidebar layout + reusable Blade components | Phase 3 | Login/logout works; unauthorized role gets `403` in Feature tests |
| **Phase 5** | Categories, Products + Variants + Image upload, Customers, Multi-item Orders, Payment Ledger + ActivityLog + Settings | Phase 4 | Historical prices stay frozen; payment math & duplicate guards pass tests |
| **Phase 6** | Kitchen Production (partial batches), Fulfillment QC (partial checks & exceptions), Delivery/Pickup (fulfillment gate) | Phase 5 | Partial production/fulfillment tests pass; premature delivery is blocked |
| **Phase 7** | Role-aware Dashboards, Sales Charts, Operational & Financial Reports, CSV/PDF exports | Phases 5 & 6 | Totals match raw DB queries; exports download cleanly |
| **Phase 8** | Security review (IDOR/XSS/CSRF), N+1 query audit, responsive tablet/mobile polish, comprehensive Feature & Unit tests | Phase 7 | Full test suite passes with zero failures |
| **Phase 9** | Production `.env`, server/MySQL hardening, storage symlink, automated backups, runbook | Phase 8 | Production checklist verified |

---

## 9. Potential Business Risks & Edge Cases

Thinking through failure modes *before* writing code saves weeks of debugging later. Here are the critical real-world risks we will explicitly engineer and test against:

| # | Risk / Edge Case | What Could Go Wrong | How Our Architecture Prevents It |
| :--- | :--- | :--- | :--- |
| **1** | **Product Price Change or Deletion** | Updating Cake price from 950 to 1,100 silently changes last year's sales total. | `order_items` snapshots `unit_price`, `product_name_snapshot`, and `variant_name_snapshot`. Products/variants are soft-deleted/archived, never hard-deleted (`ON DELETE RESTRICT`). |
| **2** | **Duplicate Payments (Double-Click)** | Staff clicks "Save Payment" twice on slow Wi-Fi, recording two 2,500 payments. | Each payment form embeds a unique UUID `idempotency_key` with a MySQL `UNIQUE` constraint. Second click is safely ignored/rejected. |
| **3** | **Overpayments & Negative Balances** | Staff types 5,000 instead of 500 on a 1,500 balance, corrupting accounting. | `PaymentService` locks the `orders` row (`lockForUpdate()`), validates `amount <= remaining_balance`, and recalculates `amount_paid` and `payment_status` atomically. |
| **4** | **Editing Confirmed Orders Mid-Production** | Customer reduces order from 10 cupcakes to 6 after kitchen already baked 8. | Only Admins can edit confirmed orders; edits validate `new_quantity >= already_verified` and sync `production_tasks` with an explicit warning if `new_quantity < quantity_completed`, logging the adjustment. |
| **5** | **Kitchen Rejections & Rework Math** | 2 of 10 cupcakes burn in the oven. If `started` was capped at 10, kitchen couldn't bake 2 replacements. | `quantity_started` tracks total started attempts (can exceed `quantity_required`), `quantity_rejected` tracks waste, and `quantity_completed` tracks *good* units only (`remaining = required - completed`). |
| **6** | **Damage Found During Fulfillment** | Kitchen marks 5 trays done, but 1 tray cracks during packing. | Fulfillment logs `verified = 4, damaged = 1`. Because verified (4) < ordered (5), the order stays `partially_fulfilled` and Delivery stays locked until either Kitchen replaces 1 tray or Owner approves an exception. |
| **7** | **Premature Delivery / Pickup Confirmation** | Rider marks order "Delivered" before Fulfillment verifies all items. | `DeliveryService` enforces a hard backend check: `order.fulfillment_status` must be `fulfilled` or `fulfilled_with_exception`. Blocked even if someone crafts a raw HTTP POST request. |
| **8** | **Order Cancellation After Payment or Baking** | Order cancelled after a 50% down payment was collected and kitchen started baking. | `OrderService::cancel()` runs in a DB transaction: sets order `cancelled`, cancels open `production_tasks` and `deliveries`, keeps `payments` intact, and flags refundable balance for Admin to issue an explicit `refund` entry. |
| **9** | **Duplicate Order Reference Race Condition** | Two staff members save orders at the same millisecond and both get `ZOI-20261223-0001`. | Reference generator runs inside a DB transaction using a locked counter / retry-on-unique-collision strategy backed by a `UNIQUE` index on `order_reference`. |
| **10** | **Unauthorized Direct URL Access (IDOR)** | A Delivery rider manually opens `/payments` or tries to confirm another rider's delivery ID. | Every route uses auth/permission middleware and every controller action invokes a Laravel Policy checking both role permissions and record assignment. |
| **11** | **Unpaid Balance at Pickup / Delivery** | Rider hands over an unpaid custom cake without realizing a balance is still due. | Delivery/Pickup confirmation screen highlights remaining balance prominently; Settings allows Owner to choose between *Warn Staff* or *Block Handoff Until Fully Paid*. |
| **12** | **Timezone Mismatch on "Today's Sales"** | Server runs in UTC while shop runs in local time, causing evening orders to show up on "tomorrow's" sales report. | Explicit `APP_TIMEZONE` configured in `.env` and `config/app.php`, with consistent date queries across Dashboard and Reports. |

---

## 10. Recommendations for Long-Term Maintainability

As Zoi grows from a single kitchen to higher daily order volumes, these practices will keep the codebase clean and stress-free:

1. **Keep Business Logic Out of Controllers and Blade Views:** Always route state changes through `App\Services\*`. If you later add a customer self-ordering website or mobile app API, it calls the exact same `OrderService` and `PaymentService` with zero duplicated rules.
2. **Protect Core Rules With Automated Tests:** Write Laravel Feature tests for every critical rule (payment totals, partial production, fulfillment gate, RBAC denial) *as we build each module*. Running `php artisan test` before any update gives instant confidence nothing broke.
3. **Prevent N+1 Query Slowdowns Early:** Whenever listing orders with customers, items, and deliveries, always eager-load relationships (`Order::with(['customer', 'items', 'delivery'])->paginate(20)`). In local development, we can enable `Model::preventLazyLoading()` so Laravel immediately warns us if we forget!
4. **Never Edit Old Migrations After Sharing/Deploying:** Always create a new migration to add a column or index. This keeps production MySQL upgrades safe and reversible.
5. **Grow Modularly Without Over-Engineering Today:** Our normalized design leaves clean attachment points for future Phase 2.0 features—such as **ingredient/recipe inventory deduction** (attaching a `recipes` table to `product_variants`), **SMS/Email customer notifications** (firing Laravel Events from our Services), **multi-branch support** (adding a `branch_id`), or **thermal receipt printing**—without needing to rebuild the core tables.
6. **Git Discipline:** Use meaningful commit messages per task/module, keep `.env` out of Git forever, and schedule automated daily MySQL backups before going live.

---

## Decisions to Confirm Before Phase 2

Before we set up the Laravel project in **Phase 2**, please review the architecture above and confirm your preferences on these **5 quick business & setup details**:

1. **Currency & Timezone:** What currency (e.g., PHP `₱`, USD `$`, etc.) and local timezone (e.g., `Asia/Manila`) should the business use by default?
2. **Kitchen Auto-Queue Rule:** Should order items appear in the Kitchen Production Queue **immediately when an order is marked Confirmed** (recommended default, configurable in Settings), or **only after a down payment is recorded**?
3. **Staff Roles Structure:** Are you happy with our flexible `role_user` design (a staff member normally has 1 role, but the Owner *can* assign a 2nd role if someone covers two stations), or would you prefer strictly 1 role per staff user?
4. **Unpaid Balance at Pickup/Delivery:** When an order still has an unpaid balance at handoff, should the default setting **warn the staff clearly** (allowing cash-on-delivery / pay-on-pickup), or **strictly block confirmation until fully paid**?
5. **Your Local Development Environment on Windows:** What tools do you already have installed on this PC (e.g., **Laragon**, **XAMPP**, **Laravel Herd**, or standalone **PHP + Composer + MySQL + Node.js**)? Knowing this lets me tailor Phase 2 commands specifically for your machine.
