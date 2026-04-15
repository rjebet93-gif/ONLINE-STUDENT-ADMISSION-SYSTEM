# ONLINE STUDENT ADMISSION SYSTEM (OSAS)
## Kabarak University | DIT Project | Ruth Jebet | March 2026

## Overview

This is a web-based Online Student Admission System built with:

- PHP
- MySQL
- HTML and CSS
- JavaScript
- XAMPP

## Project Structure

```text
osas/
├── admin/
│   ├── dashboard.php
│   ├── settings_save.php
│   └── view.php
├── css/
│   └── style.css
├── uploads/
│   └── .htaccess
├── apply.php
├── config.php
├── download.php
├── index.php
├── logout.php
├── README.md
├── register.php
├── setup.sql
└── status.php
```

## Default Login Credentials

- Administrator: `admin@osas.ac.ke` / `Admin@123`
- Test Student: `student@test.com` / `Test@123`

## Step-by-Step Setup

1. Install XAMPP from [Apache Friends](https://www.apachefriends.org/).
2. Start `Apache` and `MySQL` from the XAMPP Control Panel.
3. Copy the `osas` folder into `C:\xampp\htdocs\osas\`.
4. Open [http://localhost/phpmyadmin](http://localhost/phpmyadmin).
5. Create a database import by selecting `setup.sql` from this project and running it.
6. Open the system in your browser at [http://localhost/osas/](http://localhost/osas/).

## How the System Works

### Student flow

1. Open the login page.
2. Register a new student account or sign in with the sample student account.
3. Complete the application form.
4. Upload supporting documents.
5. Submit the application.
6. Open the status page to track progress and manage uploaded documents.

### Admin flow

1. Sign in with the administrator account.
2. Open the dashboard to see totals and recent applications.
3. Go to `Applications` to search, filter, and bulk update records.
4. Open `Review` on an individual application.
5. Approve, reject, or return the application to pending.
6. Use `Settings` to update the admin email, password, and default intake.

## Important Notes

- Re-import `setup.sql` if you want a fresh database state.
- Uploaded documents are protected from direct public access and are served through `download.php`.
- The project now supports running from `/osas/` without broken links.
