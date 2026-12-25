# StockSense - Inventory & Stock Management System

StockSense is a fast, robust, and responsive Inventory & Stock Management System built with **HTML5, CSS3, Vanilla JavaScript, PHP 8+, and MySQL / MariaDB** for local deployment using **XAMPP and phpMyAdmin**.

---

## 🚀 Key Features

1. **Authentication & Multi-Tenancy**
   - Secure registration, login, logout, and hardened session handling.
   - Secure password hashing using `password_hash()` and verification via `password_verify()`.
   - **1-Click Try Demo Mode**: Pre-seeded with realistic Indian / global store inventory, suppliers, pending dues, customers, and invoices.
   - Complete multi-tenant privacy: each user's store and financial data are strictly isolated (`business_id` scoping).

2. **Executive Dashboard (10 Real-time KPIs)**
   - Total Sales, Total Profit (Gross), Average Sale, Supplier Payments, Operating Expenses, Net Profit.
   - Total Catalog Products, Physical Total Stock Units, Low Stock Alert Count, and Out of Stock Count.
   - Actionable Low Stock table with current balance and minimum reorder threshold.
   - Supplier payment dues table with outstanding balances and dynamic reminder badges (Overdue, Due Today, Upcoming).

3. **Product & Stock Management**
   - Comprehensive product catalog with search, category filters, and stock status filters.
   - Supported unit measurements: **Piece, KG, Gram, Litre, ML, Box, Pack, Plate, and Item**.
   - Stock Movements Hub: Manual Stock In, Stock Out, Adjustments (Count Audits), and Damaged/Expired item tracking.
   - Complete audit trail of all inventory movements with previous &rarr; new stock tracking and user logs.
   - Real-time stock decrements upon sale completion, and increments upon supplier purchase receipt.

4. **Point of Sale (POS), Customers & Tax Invoices**
   - Instant customer mobile lookup via AJAX: auto-fills returning customers and seamlessly registers new customers on first sale without a separate module.
   - Multi-product dynamic line rows with live stock alerts.
   - User-controlled Discount percentage (0–100%) and GST percentage (0%, 5%, 12%, 18%, 28%).
   - Real-time auto-calculation of Subtotal, Discount, GST, Gross Profit, and Final Payable Total.
   - Payment method support: **Cash, UPI / QR, Card, and Other / Cheque**.
   - Clean, professional Tax Invoices with browser print and PDF download support.
   - Complete Customer Purchase Ledger with dates, products, quantities, invoices, discounts, and payments.

5. **Supplier & Purchase Management (Deeply Integrated)**
   - **Vendor Directory (`suppliers.php`)**: Stores vendor company, representative contact, phone, email, address, and payment terms with live search.
   - **Interactive Supplier Profile & Purchase Ledger (`supplier_view.php`)**: Clicking any supplier opens their complete ledger showing vendor details, total orders, total purchased, total paid, combined outstanding balance, complete purchase bill history with itemized product lines (names, quantities, units, purchase prices, line totals), and all disbursement records.
   - **Multi-Product Purchase Orders (`purchase_new.php`)**: Add one or multiple products to inward purchase bills. Automatically computes line subtotals, total bill, paid amount, outstanding dues, and payment status (`Unpaid`, `Partially Paid`, `Paid`).
   - **Automatic Inventory Inward Integration**: Confirming a purchase instantly increases product physical stock and records audit entries in `stock_movements`.
   - **Stock Protection Rule**: Payments made against purchase orders or supplier credit balances update financial balances only; they **never** increase inventory counts again.
   - **Purchase Order & Inward Goods Bill View (`purchase_view.php`)**: Clean, printable purchase order bill with itemized product lines, supplier details, payment history, and one-click print or PDF download.
   - **Payment Settlements (`supplier_payment.php`)**: Disburse supplier payments either to specific bills or auto-allocated FIFO across oldest outstanding credit.
   - **Payment Reminders**: Real-time overdue, due-today, and upcoming payment alerts.

6. **Expenses, Daily Closing & True Profit Calculation**
   - Record operating expenses: Rent, Electricity, Salaries, Transport, Maintenance, and Other.
   - **Daily Closing Register**: Reconciles sales by payment method (Cash, UPI, Card, Other), cash expenses, supplier cash disbursements, and expected cash drawer closing balance.
   - **Accurate Profit Calculations**:
     - **Gross Profit** = `(Sales Revenue after Discounts - Collected GST) - Cost of Goods Sold (COGS)`.
     - **Net Profit** = `Gross Profit - Operating Expenses`.
     - Supplier payments are inventory capital outflows, not operating expenses, ensuring zero double-counting.

7. **Reports & Analytics Center**
   - 8 distinct reports with date range filtering and CSV export:
     1. Sales Report
     2. Stock Valuation & Inventory Report
     3. Profit & Loss Financial Statement
     4. Customer Ranking & Lifetime Value Report
     5. Supplier Volume & Balance Report
     6. Supplier Dues & Overdue Report
     7. Expense Breakdown by Category Report
     8. Daily Closing & Reconciliation Report

8. **Settings & Security**
   - Store profile (name, proprietor, address, phone, GSTIN, currency symbol `₹`/`$`, invoice note).
   - Account settings and password change.
   - **Clear Business Data**: Easily wipe all catalog products, inventory stock counts, suppliers, purchases, sales invoices, customer ledgers, and operating expenses when changing business lines or starting fresh. Opens a confirmation modal requiring typing `CLEAR DATA` in exact capital letters. Preserves the user's account, login credentials, and store configuration while isolating other users' data.
   - **Danger Zone**: Requires explicitly typing `DELETE` before performing store data reset or permanent account termination.

---

## 🛠️ Installation & Setup (XAMPP & phpMyAdmin)

### Prerequisites
- [XAMPP](https://www.apachefriends.org/) (PHP 7.4+ or PHP 8.0+ with MySQL / MariaDB and Apache).

### Step 1: Place Project Files in XAMPP `htdocs`
Ensure the project is located at:
```
C:\xampp\New folder\htdocs\StockSense\
```
*(or your standard `C:\xampp\htdocs\StockSense\` directory)*

### Step 2: Start Apache and MySQL
1. Open the **XAMPP Control Panel**.
2. Start both **Apache** and **MySQL** services.
3. Ensure both show green running status.

### Step 3: Database Setup via phpMyAdmin
1. Open your web browser and navigate to:
   ```
   http://localhost/phpmyadmin/
   ```
2. Click on **Databases** tab.
3. In the "Create database" field, type:
   ```
   stocksense_db
   ```
   Select collation `utf8mb4_unicode_ci` and click **Create**.
4. Click on the newly created `stocksense_db` database in the left sidebar.
5. Go to the **Import** tab at the top.
6. Click **Choose File** and browse to:
   ```
   C:\xampp\New folder\htdocs\StockSense\database.sql
   ```
7. Scroll down and click **Import** (or **Go**).
8. phpMyAdmin will execute the schema and populate initial tables.

*(Alternatively, you can run `php setup_db.php` from your command line inside the project folder).*

#### Upgrading an Existing Installation
If you already have an earlier version of `stocksense_db` installed, run the upgrade migration:
1. In phpMyAdmin, select `stocksense_db` and click the **SQL** tab.
2. Open and paste the contents of `migration_suppliers_purchases.sql` (or import the file).
3. Click **Go** to ensure `product_name` and `unit` columns exist on `purchase_items` with automated historical backfilling.

### Step 4: Access the Application
Open your browser and visit:
```
http://localhost/StockSense/
```

---

## 🔑 Demo & Test Credentials

You can log in instantly using the **Try Demo Mode (1-Click)** button on the login screen, or enter the credentials below:

- **Login URL**: `http://localhost/StockSense/login.php`
- **Email**: `demo@stocksense.local`
- **Password**: `password123`

The Demo Store comes preloaded with:
- Multi-unit catalog items (Basmati Rice, Wheat Flour, Pure Ghee, Wireless Earbuds, Bath Towels, etc.)
- Low stock and out-of-stock items for alert testing
- Multi-supplier credit purchases with overdue, due-today, and upcoming due reminders
- Past customer sales, itemized invoices, and customer purchase ledger
- Recorded monthly operating expenses (Rent, Electricity, Salaries, Transport)
- Reconciled daily closings log

---

## 📁 Directory Structure

```
StockSense/
├── api/
│   └── customer_lookup.php     # AJAX customer mobile auto-lookup endpoint
├── assets/
│   ├── css/
│   │   ├── style.css           # Modern responsive design system
│   │   └── print.css           # Invoice & report print stylesheet
│   └── js/
│       ├── app.js              # Sidebar toggle, table search, alerts
│       └── pos.js              # Point of sale dynamic calculations
├── config/
│   ├── db.php                  # PDO database connection
│   └── config.php              # Constants, helpers, CSRF, flash messages
├── includes/
│   ├── auth_check.php          # Session security & business loader
│   ├── header.php              # Topbar & HTML head
│   ├── sidebar.php             # Responsive navigation sidebar
│   └── footer.php              # App footer & JS loader
├── customer_history.php        # Customer purchase ledger
├── customers.php               # Customer list & LTV directory
├── daily_closing.php           # Daily register closing & cash audit
├── dashboard.php               # 10 KPIs, low stock, supplier dues
├── database.sql                # Complete SQL database schema
├── demo_login.php              # 1-Click demo portal
├── expenses.php                # Operating expenses tracker
├── index.php                   # Entry router
├── invoice.php                 # Tax invoice view & print/PDF
├── login.php                   # Authentication portal
├── logout.php                  # Session termination
├── product_add.php             # Add new product form
├── product_delete.php          # Safe archiving of products
├── product_edit.php            # Edit product form
├── products.php                # Product catalog & inventory
├── purchase_new.php            # New multi-product supplier purchase bill
├── purchase_view.php           # Purchase order bill & payment history
├── purchases.php               # Supplier purchases & credit dues
├── migration_suppliers_purchases.sql # SQL migration for suppliers & purchases upgrade
├── README.md                   # Installation & usage documentation
├── register.php                # Store registration portal
├── reports.php                 # 8 Reports & CSV export center
├── seed_demo.php               # Demo seeder script
├── settings.php                # Account, store, and danger zone
├── setup_db.php                # Database schema sync script
├── supplier_add.php            # Vendor registration form
├── supplier_edit.php           # Edit vendor contact & terms
├── supplier_payment.php        # Supplier credit payment & FIFO allocation
├── supplier_view.php           # Complete supplier profile, purchase ledger & payments
└── test_suite.php              # Automated test suite (70 checks)
```

---

## 🔒 Security Best Practices Implemented
- **SQL Injection Prevention**: 100% prepared statements via PHP Data Objects (PDO).
- **Cross-Site Request Forgery (CSRF)**: Cryptographic token validation on all mutating POST/GET actions.
- **Cross-Site Scripting (XSS)**: Strict output sanitization with `htmlspecialchars()` on all dynamic outputs.
- **Session Security**: Session fixation protection using `session_regenerate_id(true)` and `HttpOnly` cookie flags.
- **Data Integrity**: Database transactions (`beginTransaction`, `commit`, `rollBack`) for sales, purchases, and payments.
- **Audit Preservation**: Historical sales and purchase records are preserved when archiving products.
- **Danger Zone Verification**: Dual confirmation requiring explicit capital letter `DELETE` typing before destructive actions.

---
Developed for **StockSense Inventory & Stock Management System**.

