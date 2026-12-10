---
name: RSmith Full Module PRD
overview: Single-company (NOT SaaS) Core PHP CRM — one company full module rights. Gap analysis vs Laravel Ocean CRM + phased build plan using RSmith theme.
todos:
  - id: approve-roadmap
    content: User approves single-company scope + phase order (A→F) before coding starts
    status: completed
  - id: phase-a-foundation
    content: "Phase A: README + Users DataTable + email/phone + roles polish (existing modules)"
    status: completed
  - id: phase-b-sales
    content: "Phase B: Sales Orders, Dispatch, Price List, Packing (after Quotation)"
    status: completed
  - id: phase-c-customer-ops
    content: "Phase C: Visit, Complain Type/Complain; product Unit/Order Unit/Combo gaps"
    status: completed
  - id: phase-d-purchase-inventory
    content: "Phase D: Vendor, PO, Inward, Stock, Stock Transfer, Warehouse"
    status: completed
  - id: phase-e-team-hr
    content: "Phase E: Team Attendance, Expense, Leave (Team Person maps to Users)"
    status: completed
  - id: phase-f-optional
    content: "Phase F (optional): SKIPPED for now — Job Work, Accounts, Gate Pass, QR, Expo, Tasks, Reports, Tracking"
    status: cancelled
---

# PRD + Full Module Plan: Single Company CRM (NOT SaaS)

## Business decision (locked)

- **NOT SaaS / multi-tenant:** No App Key, no Register Company / Plan Master / multi-company switcher.
- **Target:** **One individual company** gets **full CRM rights** (all business modules) in **RSmith Core PHP** with **RSmith theme**.
- **Reference:** Laravel live CRM at `https://ocean-crm.oceaninfotechcrm.com/software/*` — feature/UX reference only; rewrite in Core PHP, not Laravel port.
- **Auth in RSmith:** Single company via `register.php` + Admin users/roles. Company Admin = full access (`requireAdmin` / role_id 0). Staff = role permissions.

---

## Local access

| | |
|--|--|
| Login URL | http://localhost/RSmith/ |
| Admin (local) | Username `ADMIN` — password as set in DB (dev reset: `Admin@123`) |

Do **not** commit live Laravel / production passwords into this file.

---

## What RSmith already has (today)

| Area | Present |
|------|---------|
| Auth / company | Login, register company + admin, session roles |
| Dashboard | Basic KPIs |
| Marketing | Inquiry, Follow-Ups + masters (status/source/reason/through) |
| Customers | Customers + Customer Types |
| Sales | Quotation (+ print/view) |
| Products | Category, Subcategory, Variant, Product, Tax |
| Region | Country, State, City, Area |
| Org masters | Department, Designation |
| Logistics masters | Transport By, Transporter Details, Terms & Conditions |
| Users / Roles | Staff Users (DataTable), Roles & permissions, App permissions |
| Settings | Company Settings, DB Sync |
| Integrations | IndiaMart, TradeIndia, Facebook |
| Mobile API | `api.php` + docs |

**Stack:** Core PHP + MySQL (XAMPP), folder `htdocs/RSmith`, theme `assets/css/style.css` (`crm-*`, DataTables on many lists).

---

## Gap matrix — Laravel menu vs RSmith

Legend: **OK** = exists | **Partial** = exists but thinner | **Missing** = not in project

### Keep / improve (already in RSmith)

| Laravel module | RSmith | Gap |
|----------------|--------|-----|
| Dashboard | OK | Partial — fewer KPI cards, no map/company filter (SaaS filter skip) |
| Inquiry / Follow Up | OK | Partial — deepen UX/parity later if needed |
| Source / Follow Up Reason / Marketing Status | OK | Masters exist |
| Customer / Customer Type | OK | Partial — Visit/Complain missing |
| Quotation / Terms | OK | OK |
| Product Category / Sub / Variant / Product / Tax | OK | Missing Unit, Order Unit, Product Combo |
| Country / State / City / Area | OK | OK |
| Designation / Department | OK | OK |
| Transport By / Transport Details | OK | OK |
| Team Role ≈ Roles | OK | OK |
| Team Person / Admin User ≈ Users | OK | Phase A done — DataTable + email/phone |
| Company Setting | OK | OK |
| IndiaMart / TradeIndia / Facebook | OK | OK |
| Website integration | Partial | Settings stub vs full website lead pipeline |
| Notification | Partial | Header bell exists; not full notification center |

### Explicitly EXCLUDED (SaaS-only — will NOT build)

| Laravel item | Why skip |
|--------------|----------|
| App Key login | Multi-tenant SaaS |
| Plan Master | SaaS billing plans |
| Register Company (multi) | SaaS onboarding of many companies |
| Company switcher / Total Company KPIs | Multi-company admin |
| Only Office (if tenant tooling) | Skip unless you later ask |

### MISSING — must build for full single-company rights

| Group | Modules missing in RSmith |
|-------|---------------------------|
| **Sales Management** | Sales Orders, Dispatch, Price List, Sales Status, Packing Slip, Packing Type |
| **Customer ops** | Visit, Complain Type, Complain |
| **Purchase** | Vendor, Purchase Order, Inward |
| **Inventory** | Warehouse, Product Stock, Share Stock to Customer, Stock Transfer Request, Product Stock History |
| **Product extras** | Product Combo, Unit, Order Unit |
| **Team / HR** | Team Attendance, Expense Category/Sub, Expense, Leave Type, Leave Application |
| **Job Work** | Job Work Type, Job Work Vendor, Job Work |
| **Accounts** | Account Ledger, Payment Receipt, Outstanding Report |
| **Gate Pass** | Purpose Of Visit, Visitor Type, Visitor Gatepass |
| **QR** | Set Point=Rupees, Quick QR Generator, QR withdrawal, QR Link Generate |
| **Visitor / Expo** | Expo Category, Expo Management, Expo Visitor, Expo Marketing Slider |
| **Tasks** | Task, Task Status |
| **Import** | Import Inquiry/Product/Stock/Customer/Team Person |
| **Reports / Tracking** | SalesOrder/Customer/ProductSales/EOD reports, Tracking Dashboard, Team Live Location, Recording List |
| **Other** | Document Type/Details, Manage Email, Application Version, Hrms Connections |

---

## Architecture (single company)

```mermaid
flowchart TB
  subgraph company [One Company RSmith]
    Admin[Company Admin full rights]
    Roles[Custom Roles permissions]
    Staff[Staff Users]
    Mods[Business Modules]
  end
  Admin --> Roles
  Admin --> Staff
  Roles --> Staff
  Staff --> Mods
  Mods --> Inquiry
  Mods --> Customers
  Mods --> Sales
  Mods --> Purchase
  Mods --> Inventory
  Mods --> TeamHR
```

- One DB (`rsmith_kitchen` / company DB).
- Admin = all modules.
- Non-admin = `role_permissions` + team scope (`reports_to`) — already started for Inquiry/Users.

---

## Phased delivery plan

### Phase A — Foundation — DONE
1. README (no secrets): single-company Core PHP CRM, local URL, module map, Laravel vs PHP diff.
2. Users → DataTable (RSmith pattern) + Email/Phone on form/list.
3. Admin = full module rights; role matrix ready for new modules.

**Files:** `users/index.php`, `users/ajax_list.php`, `assets/js/user_list.js`, `includes/permission_helper.php`, `includes/dbsync.php`, `users/edit.php`, `users/save.php`, `README.md`

### Phase B — Complete Sales chain ✅
Sales Orders → Dispatch → Price List → Sales Status → Packing Type/Slip.  
Reuse Quotation patterns (`quotation/`). Schema **v46**; sidebar Sales Management; company numbering SO/DSP/PK/PL.

**Files:** `sales_orders/`, `dispatch/`, `price_list/`, `packing_slips/`, `masters/sales_statuses/`, `masters/packing_types/`, helpers, `includes/dbsync.php`, `includes/sidebar.php`, `company_settings.php`, `includes/settings.php`

### Phase C — Customer ops + product gaps ✅
Visit, Complain Type/Complain; Unit, Order Unit, Product Combo masters. Schema **v47**; numbering VT/CMP.

**Files:** `visits/`, `complains/`, `masters/units|order_units|complain_types|product_combos/`, helpers, sidebar Customers submenu

### Phase D — Purchase + Inventory ✅
Warehouse; Vendor; Purchase Order; Inward; Product Stock + history; Stock Transfer. Schema **v48**; numbering PO/INW/ST. Share Stock skipped.

**Files:** `vendors/`, `purchase_orders/`, `inwards/`, `product_stock/`, `stock_transfers/`, `masters/warehouses/`, helpers, Purchase + Inventory sidebars

### Phase E — Team / HR ✅
Team Person → Users; Attendance, Expense (+ masters), Leave Type/Application. Schema **v49**; numbering EXP/LV.

**Files:** `attendance/`, `expenses/`, `leave_applications/`, `masters/expense_categories|expense_subcategories|leave_types/`, helpers, Team/HR sidebar

### Phase F — Optional / SKIPPED (for now)
Job Work, Accounts, Gate Pass, QR, Expo/Visitor Book, Tasks, Imports, advanced Reports, Live Tracking/Recording, HRMS link — **not building unless re-approved**.

**Default build order:** A–E **done**; F skipped.

---

## Laravel vs Core PHP — how we build each module

| Step | Laravel | RSmith |
|------|---------|--------|
| Route | `routes/web.php` | Folder `module/index.php` |
| List | Yajra serverSide DataTables | PHP ajax_list + client DataTables (`crm-dt-*`) |
| Form | Blade + Eloquent | `edit.php` / `save.php` + helpers |
| Schema | migrations | `includes/dbsync.php` |
| Permissions | Spatie/gates | `canAccess(module, action)` + Admin bypass |
| Theme | Vuexy | Existing RSmith CSS — no Vuexy clone |

---

## Next action

Core single-company modules **A–E complete** (schema **v49**). Say **“Approve — start Phase F”** only if you want Job Work / Accounts / Gate Pass / QR / Expo / etc.
