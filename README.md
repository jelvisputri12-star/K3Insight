# K3 Insight

**English** | [Bahasa Indonesia](README.id.md)

K3 Insight is a prototype Enterprise Safety Management System (ESMS) for recording and monitoring occupational safety activities. It covers accident records, analytics, risk assessments, investigations, inspections, CAPA, training, and reporting.

> **Data transparency:** The 30 accident records in the development database are simulated for the prototype. They are not official company data. Database migrations do not automatically insert these records.

## Features

- Dashboard with summaries and charts based on accident records.
- Accident record management with search, filters, validation, and audit logs.
- Accident analysis by period, severity, sector, and region.
- Risk assessment using `Likelihood × Impact` and a 5×5 risk matrix.
- Incident investigations, 5 Why analysis, and cause documentation.
- CAPA priorities, due dates, progress, status history, and links to investigations, risk assessments, or inspection findings.
- Inspection schedules, reusable checklists, and safe or unsafe findings.
- Training schedules, participants, attendance, completion, and participant update history.
- Reports with date and category filters and PDF, Excel `.xlsx`, and CSV exports.
- Actual accident trends. The three month moving average baseline appears when at least 24 complete calendar months and 30 cases in those months are available.
- User roles for Administrator, HSE Manager, HSE Officer, and Viewer. Public registrations create Viewer accounts awaiting Administrator approval.

## Technology

- Native PHP and PDO
- MySQL/MariaDB
- HTML5, CSS3, and JavaScript
- Chart.js via CDN
- XAMPP for local development

Excel `.xlsx` export requires the PHP `ZipArchive` extension. Charts require an internet connection to load Chart.js from the CDN.

## Requirements

- XAMPP with Apache, MySQL/MariaDB, and PHP 8.0 or later with `PDO MySQL`, `mbstring`, and `ZipArchive` support.
- A modern browser.
- Internet access to load Chart.js from the CDN.

## Local installation with XAMPP

1. Copy or clone the project to `C:\xampp\htdocs\K3Insight`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin` and create a database named `k3_insight_db` with the `utf8mb4` charset.
4. Import each migration individually using the **Import** tab, following the order below. Start with `000_core_schema.sql` for a new database.
5. Review `config/database.php`. The local XAMPP defaults are host `localhost`, database `k3_insight_db`, username `root`, and an empty password. Adjust these values for your local environment.
6. Open `http://localhost/K3Insight/`. On the first installation, create the initial Administrator account on the setup page.
7. Sign in and add records through the application. Accounts created through public registration await Administrator approval.

## Migration order

Run the files one at a time in numerical order.

| File | Contents |
| --- | --- |
| `database/migrations/000_core_schema.sql` | Sectors, regions, accidents, recommendations, and sector and region reference data |
| `database/migrations/001_phase1_security.sql` | Roles, users, and audit logs |
| `database/migrations/002_risk_assessments.sql` | Risk assessments |
| `database/migrations/003_incident_management.sql` | Investigations, 5 Why, CAPA, and CAPA history |
| `database/migrations/004_capa_risk_assessment_link.sql` | CAPA links to risk assessments |
| `database/migrations/005_safety_monitoring.sql` | Inspections, checklists, findings, training, participants, and participant history |
| `database/migrations/006_capa_inspection_link.sql` | CAPA links to inspection findings |
| `database/migrations/007_auth_rate_limits.sql` | Login and registration attempt records |

> Migrations create the schema and sector and region reference data. They do not populate simulated accidents or employee records.

## Module flowchart

```mermaid
flowchart LR
    D[Dashboard and analytics] --> A[Accident records]
    A --> I[Investigations]
    A --> R[Risk assessment and matrix]
    C[Checklists] --> S[Inspections]
    S --> F[Inspection findings]
    I --> P[CAPA]
    R --> P
    F --> P
    T[Training and participants] --> L[Reports]
    P --> L
    S --> L
    A --> L
    L --> X[PDF / Excel / CSV]
```

The interface uses a green and white sidebar, yellow accents, summary cards, tables, filters, and charts. The dashboard and reports display data from the database.

## Project structure

```text
K3Insight/
├── assets/                 # CSS and JavaScript/Chart.js
├── config/                 # PDO connection, application and risk configuration
├── database/migrations/    # Numbered SQL migrations
├── includes/               # Shared layout and report queries
├── pages/                  # Application module pages
├── index.php               # Router and application entry point
├── login.php
├── register.php
├── report-export.php       # PDF, XLSX, and CSV export endpoint
└── setup.php               # Initial Administrator setup
```

## Manual Testing
No automated test suite is currently available. To perform basic checks after installation
1. Log in as an Administrator and create an accident record.
2. Test search and filters, view the details, edit the record, and delete the test record.
3. Create a risk assessment and verify its score and category in the risk matrix.
4. Create an inspection, add an unsafe finding, and generate a CAPA from the finding.
5. Create a training schedule and test participant attendance recording.
6. Test report filters and open the exported PDF, .xlsx, and CSV files.
7. Register a test account, approve it as an Administrator, and verify that Viewers cannot modify data.
Use test data that contains no real personal information. Remove the test data after verification.

## Development Notes
- Risk category thresholds are centrally configured in config/risk.php.
- The initial Administrator account can only be created when the users table is empty.
- Public registration does not grant immediate access. An Administrator must activate the account.
- Predictions are intentionally withheld when historical data is insufficient. Baseline estimates do not guarantee future events.
- For deployment beyond localhost, configure secure database credentials, HTTPS, database backup and recovery, and server access restrictions.

## Project Status

Personal web development project and independent healthcare queue simulation.

## Developer

Developed by Jelviska Azania Putri as a personal web development project.
