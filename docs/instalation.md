# Installation

This guide explains how to install Emun for local development or self-hosted deployments.

---

# Requirements

Before installing Emun, make sure your server meets the following requirements:

## PHP

* PHP 8.2 or newer

Required PHP extensions:

```text
intl
mbstring
json
openssl
mysqli
curl
fileinfo
zip
```

---

## Database

Supported databases:

* MySQL 8+
* MariaDB 10.5+

---

## Web Server

Supported web servers:

* Apache
* Nginx
* LiteSpeed

For local development, the built-in CodeIgniter development server is sufficient.

---

# Clone the Repository

Clone the project from GitHub:

```bash
git clone https://github.com/insertapps/emun.git
```

Enter the project directory:

```bash
cd emun
```

---

# Install Dependencies

Install PHP dependencies using Composer:

```bash
composer install
```

---

# Environment Configuration

Create a new environment file:

Linux / macOS:

```bash
cp env .env
```

Windows PowerShell:

```powershell
Copy-Item env .env
```

---

# Configure Application Settings

Open:

```text
.env
```

Configure the application URL:

```ini
app.baseURL = 'http://localhost:8080/'
```

---

# Configure Database

Update the database settings:

```ini
database.default.hostname = localhost
database.default.database = emun
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
```

Example:

```ini
database.default.hostname = localhost
database.default.database = emun
database.default.username = emun_user
database.default.password = strong_password
database.default.DBDriver = MySQLi
```

---

# Create Database

Create a database manually:

```sql
CREATE DATABASE emun
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

---

# Run Migrations

Create all required tables:

```bash
php spark migrate --all
```

If successful, Emun will create the repository schema automatically.

---

# Seed Database (Optional)

Emun includes a modular seeding routine to populate your database with demo content for testing.

Run the master seeder command:

```bash
php spark db:seed DatabaseSeeder
```
Seeding Structure

The process runs in two phases to maintain foreign key constraints:

1. Core Platform Data

- UserSeeder: Creates default admin, editor, and 124 synthetic user accounts.
- CollectionSeeder: Establishes root categories (Thesis, Books, Documents, Media).
- TagSeeder: Generates foundational taxonomy layers.

2. Demo Content & Analytics

- ItemSeeder: Deploys 650 records with unique, collision-free slug paths.
- ItemFileSeeder: Generates 650 attached digital file records.
- ItemCounterSeeder, ItemLikeSeeder, ItemEventSeeder: Populates thousands of mock analytical metrics and activity logs.

---

# Start Development Server

Run the built-in CodeIgniter development server:

```bash
php spark serve
```

Example output:

```text
CodeIgniter development server started on http://localhost:8080
```

---

# Open Emun

Open your browser:

```text
http://localhost:8080
```

You should see the public repository homepage.

---

# First Login

Open:

```text
http://localhost:8080/login
```

Depending on your installation method, create the first administrator account using CodeIgniter Shield.

Example:

```bash
php spark shield:user create
```

Follow the prompts to create an administrator account.

---

# Verify Installation

After installation, verify that the following areas are accessible:

Public repository:

```text
/
```

Dashboard:

```text
/ dash
```

Authentication:

```text
/login
```

Search:

```text
/search
```

If all pages load successfully, your installation is complete.

---

# Default Theme

Emun ships with a bundled default theme.

Location:

```text
app/Views/themes/default/
```

Published assets:

```text
public/themes/default/
```

The default theme is automatically available after installation.

---

# Troubleshooting

## Composer Not Found

If Composer is not installed:

```text
composer: command not found
```

Install Composer first:

https://getcomposer.org/

---

## Database Connection Error

Verify:

* Database server is running
* Database name is correct
* Username and password are correct
* MySQL/MariaDB accepts connections

---

## Migration Errors

Try running:

```bash
php spark migrate:status
```

to inspect migration status.

---

## Permission Errors

Ensure the following directories are writable:

```text
writable/
```

and all subdirectories.

---

# Next Steps

After installation, continue with:

1. Getting Started
2. Repository Architecture
3. Dashboard Overview
4. Theme System
5. Creating Your First Theme

These guides will help you understand how Emun works and how to customize it for your own repository.
