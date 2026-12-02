# MAT AEMS Web

The standalone browser application for the School Admission and Enrollment Management System. The web client, PHP API, and database schema are independent copies kept in this folder. Its PHP database configuration uses the same `school_admission_db` as the mobile app, so both clients see the same admissions records.

## How It Works

```text
Browser (React / Vite)
   |
   | JSON requests to this folder's backend/api
   v
schoolAdmissionWeb/backend (PHP REST API)
   |
   | PDO / MySQL
   v
school_admission_db
```

There is a second, independent copy of the backend and schema in `schoolAdmissionApp`. They are not linked by imports or deployment aliases. Keep both copies synchronized manually when changing API behavior or database structure. Both `backend/config/database.php` files should continue to name `school_admission_db`.

## Requirements and Setup

- XAMPP Apache and MySQL/MariaDB running locally.
- PHP with PDO and PDO MySQL enabled.
- Node.js and npm.
- The existing `school_admission_db` imported once from `database/schema.sql` in either app folder.

From this directory:

```powershell
npm install
npm run dev
```

Open the Vite URL printed in the terminal. The development server proxies `/backend` to the PHP backend in this folder under Apache. The proxy uses the containing project folder name when constructing the Apache path. If Apache uses a different host or path, set `VITE_API_BASE_URL` to the complete API base URL before building, for example:

```text
VITE_API_BASE_URL=http://localhost/<xampp-project-folder>/schoolAdmissionWeb/backend/api
```

`VITE_API_BASE_URL` is optional. Without it, the app derives its API path from the browser URL and targets `/schoolAdmissionWeb/backend/api` within the current XAMPP project directory.

## Build and Deployment

```powershell
npm run build
npm run preview
```

The production files are written to `dist/`. Deploy those static files at the `schoolAdmissionWeb` URL path while retaining the sibling `backend/` and `database/` folders at that same path. The app uses relative asset URLs so it can be mounted below the site root. PHP requests must be handled by Apache; a static-only server cannot run this backend.

## Sign-In

Use an existing system username or email and password. The login form sends credentials to this copy's `backend/api/login.php`. A successful login is remembered in browser `localStorage` on that device; signing out clears it. Student accounts with a linked applicant record open the student portal. Staff accounts open the admissions workspace.

The seeded `student` account (password `admin123`) is linked to applicant 1 and can be used to view the student portal. The web login screen does not provide self-registration or password recovery. An administrator can create staff accounts through the Staff Accounts area; the mobile app's login screen and the API also support registration/recovery.

## Web Areas and Actions

- **Overview**: applicant, assessment, offer, vacancy, and capacity summaries; recent applications; CSV export is available on data tables.
- **Applicants**: search by applicant or application number, filter by application status, view record details, create/edit/delete applicant records, and add an applicant to the waiting list.
- **Assessments**: review assessments and record scores, type, date, assessor, and comments.
- **Offers**: issue admission offers and accept or decline pending offers.
- **Payments**: record application, admission, or assessment fees and review receipts.
- **Enrolled students**: view the official enrollment register.
- **Waiting list**: review the queue and remove entries.
- **Classes and capacity**: view and maintain classes.
- **Intakes**: view and maintain intake windows.
- **Staff accounts**: create and maintain staff account records.
- **Audit trail**: search and review recent recorded system activity.
- **Student portal**: linked students can review their application status and offer information.

The web UI is intentionally not a complete mirror of every mobile screen. Parent/guardian and document management, direct vacancy allocation, and term maintenance remain available through the PHP API and mobile app, but are not separate web navigation areas.

## Admission Lifecycle

The web UI uses the same PHP endpoints and rules as the mobile app. The normal process is to configure terms, classes, and an open intake; register applicants; assess shortlisted candidates; issue and respond to offers; record fees; and enroll eligible students. The API requires an accepted offer and an admission-fee payment before enrollment, checks vacancy rules when issuing offers, and logs supported changes to `audit_log`.

## API Endpoints

The PHP API is in `backend/api/`: `login.php`, `dashboard.php`, `terms.php`, `classes.php`, `intakes.php`, `vacancies.php`, `applicants.php`, `parents.php`, `documents.php`, `assessments.php`, `offers.php`, `payments.php`, `enrolled_students.php`, `enrollment.php`, `waiting_list.php`, `users.php`, and `audit_log.php`. `backend/index.php` reports API health and the configured database.

## Troubleshooting

- **Browser says API unavailable**: Start Apache and MySQL, confirm the API path contains `/schoolAdmissionWeb/backend/api`, and inspect the PHP endpoint directly in a browser.
- **Database error**: Confirm `school_admission_db` exists and both API copies use the correct MySQL credentials.
- **Vite proxy 404/502**: Confirm this folder is under the XAMPP document root, Apache is running, and the development proxy can reach `/<xampp-project-folder>/schoolAdmissionWeb/backend`.
- **Changes from the mobile app do not appear**: Refresh the web page and verify the mobile and web database configs both name `school_admission_db`.
- **API or schema changed**: Synchronize the copies under `schoolAdmissionWeb/backend` and `schoolAdmissionWeb/database` with the corresponding `schoolAdmissionApp` copies.

The current PHP API allows broad CORS access and does not issue a server-side token-based session to the browser. Review server-side access control before exposing it beyond a trusted local network.