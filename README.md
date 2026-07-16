# Online Anmeldung System — نظام التسجيل والعقود الإلكتروني

A complete full-stack web application for an educational institute. It handles
online student registration, digital contract signing (with an HTML5 canvas
signature), and provides separate secure dashboards for **Parents** and
**Administrators**.

The **UI text is in Arabic (RTL)**, while all code, variables and comments are
in **English**.

---

## Tech Stack

- **Backend:** Native PHP 8.x with PDO (prepared statements)
- **Frontend:** HTML5, vanilla CSS3, vanilla JavaScript
- **Database:** MySQL 8.x (utf8mb4)

---

## Features

### 1. Registration & Contract page (`index.php`)
- Parent info (name, email, phone, address, DOB) + account password
- Student info (name, DOB, grade)
- Contract details: duration (1 / 6 / 12 / 24 months) and class type (individual / group)
- Payment method: **Bank Transfer** active; PayPal & Credit Card shown as disabled "Coming Soon"
- Legal: mandatory AGB + Widerrufsrecht checkboxes (open in new tab), a binding-contract disclaimer, and a **digital signature canvas**

### 2. Parent dashboard (`/parent`)
- Secure email + hashed-password login
- Overview of children and active course types
- Contract details incl. rendered digital signature
- Billing table split into **Paid** (history) and **Outstanding** (pending)

### 3. Admin dashboard (`/admin`)
- Secure admin login
- Searchable / filterable table of parents & students
- Contract management with captured signatures
- Financial control: mark pending dues as **Paid** once a transfer arrives

### Security
- PDO prepared statements everywhere (no SQL injection)
- `password_hash()` / `password_verify()` for all passwords
- CSRF tokens on every POST form
- Input validation/sanitisation (`filter_var`, date checks, etc.)
- Hardened, regenerated sessions (HttpOnly, SameSite)

---

## Directory structure

```
Online Anmeldung System/
├── setup.sql                # Database schema
├── seed_admin.php           # Creates the default admin (hashed password)
├── README.md
├── index.php                # Registration & contract page
├── register_process.php     # Registration handler (transactional)
├── login.php / logout.php   # Shared auth
├── config/
│   ├── config.php           # DB credentials + business rules (fees, durations)
│   └── database.php         # PDO connection factory
├── includes/
│   ├── bootstrap.php        # Session + config + helpers loader
│   ├── functions.php        # Helpers: CSRF, auth, sanitise, formatting
│   ├── header.php / footer.php
├── legal/
│   ├── terms.php            # AGB
│   └── cancellation.php     # Widerrufsrecht
├── parent/
│   ├── dashboard.php · contract.php · billing.php
├── admin/
│   ├── dashboard.php · parents.php · contracts.php · payments.php
└── assets/
    ├── css/style.css
    └── js/signature.js · registration.js
```

---

## Setup

### 1. Create the database
```bash
mysql -u root -p < setup.sql
```

### 2. Configure credentials
Edit `config/config.php` and set `DB_USER` / `DB_PASS` to match your MySQL setup.
You can also adjust the monthly `FEES` there.

### 3. Create the admin account
```bash
php seed_admin.php
# or with custom credentials:
php seed_admin.php admin@example.com MyStrongPass123
```
Default login: `admin@nour-academy.test` / `Admin@1234` (change it after logging in).

### 4. Run the app
From the project root, start PHP's built-in server:
```bash
php -S localhost:8000
```
Then open <http://localhost:8000/index.php>.

> The app uses **root-relative** URLs (e.g. `/assets/...`, `/parent/...`), so
> serve it from the project root as shown above (or point a virtual host's
> document root at this folder).

---

## How billing works
On registration, the system generates one invoice per month for the chosen
duration (`monthly_fee × duration_months` total). Parents pay by bank transfer;
an admin marks each instalment **Paid** from the Payments page once received.
