# RSmith CRM (Core PHP)

Single-company Ocean-style CRM built in **Core PHP + MySQL** (XAMPP).  
**Not SaaS** — one company registration, Admin has full module rights, staff use Roles & Access.

## Local URL

| Page | URL |
|------|-----|
| Login | http://localhost/RSmith/ |
| Register company | http://localhost/RSmith/register.php |
| Dashboard | http://localhost/RSmith/dashboard.php |
| Staff Users | http://localhost/RSmith/users/index.php |

Requirements: Apache + MySQL (XAMPP). Configure DB in `.env` (`DB_NAME`, `DB_USER`, `DB_PASS`).

## Stack

- Core PHP (no Laravel)
- MySQL via mysqli
- Theme: `assets/css/style.css` (`crm-*` list/DataTable chrome)
- Schema sync: Admin → **DB Sync** (`dbsync.php`) / `includes/dbsync.php`

## Reference vs this project

| | Laravel Ocean CRM (reference) | RSmith |
|--|-------------------------------|--------|
| Product model | Multi-company SaaS (App Key) | **One company** |
| Framework | Laravel + Yajra DataTables | Core PHP pages + AJAX lists |
| Theme | Vuexy-style | RSmith theme only |
| Users | `/software/user` | `/users/` Staff Users |

Live Laravel UI is a **feature reference only** — modules are re-implemented in Core PHP.

## Modules today

- Dashboard, Inquiry, Follow-Ups
- Customers (+ Customer Types)
- Quotation
- Product masters (category / sub / variant / product / tax)
- Region (country / state / city / area)
- Dept / Designation, Transport masters, Terms
- Users (DataTable), Roles & Access, App permissions
- Company Settings, DB Sync
- Integrations: IndiaMart, TradeIndia, Facebook
- Mobile API (`api.php`)

## Roadmap (missing vs full single-company CRM)

| Phase | Focus |
|-------|--------|
| **A (done)** | Users DataTable + email/phone; README; single-company scope |
| **B** | Sales Orders, Dispatch, Price List, Packing |
| **C** | Visit, Complain; Unit / Order Unit / Product Combo |
| **D** | Purchase (Vendor, PO, Inward) + Inventory / Warehouse / Stock |
| **E** | Attendance, Expense, Leave |
| **F (optional)** | Job Work, Accounts, Gate Pass, QR, Expo, Tasks, Imports, Tracking/Reports |

**Excluded on purpose:** App Key login, Plan Master, multi-company Register Company switcher.

## Staff Users (Phase A)

- List: DataTables AJAX (`users/ajax_list.php`), filters, export CSV / print
- Columns: Name, Username, Role, Email, Phone, Emp. Code, Department, Reports To, Status, Actions
- Form: Email + Phone fields; Admin role = full access

## Docs in repo

- `SOP.txt` — operating flows
- `API.txt` / `API.json` — mobile API

Do not commit production passwords or Laravel App Key credentials into this README.
