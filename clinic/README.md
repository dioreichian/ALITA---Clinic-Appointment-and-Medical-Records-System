# ALITA — Clinic Appointment & Medical Records System
## Developer Guide, Code Map, Architecture, and Study Roadmap

> This README is a learning guide to the project as it currently exists. It explains where the code lives, how requests move through the application, why the main classes exist, and a recommended order for studying the system.
>
> **Important:** This project is a PHP/MySQL academic demonstration. The source currently has CSRF-specific code removed in the cleaned version. Do not deploy this version on a public or untrusted network without restoring an appropriate CSRF defense and completing a security review.

---

# 1. Understand the system first

ALITA is a browser-based clinic application. Staff use it to manage patients, doctors, services, schedules, appointments, and receipts. Doctors use it to manage their consultation workflow and access permitted patient records. Admins manage user accounts, permissions, and audit activity.

The application is built from four cooperating layers:

1. **Browser / presentation layer** — PHP pages render HTML; CSS controls appearance; JavaScript adds interactions and polling.
2. **Request and access layer** — `includes/bootstrap.php` initializes the application; `AccessGuard` identifies the signed-in user and checks access.
3. **Domain / business layer** — classes such as `Appointment`, `Patient`, `Doctor`, `SlotFinder`, and `Receipt` enforce clinic rules.
4. **Persistence layer** — `Database` uses PDO to communicate with MySQL; `sql/` contains the schema, seed data, and migration.

A useful mental model is:

```text
User's browser
    |
    | opens a URL / submits a form / requests an API endpoint
    v
PHP entry point
(index.php, pages/*.php, api/*.php, change_password.php, logout.php)
    |
    v
includes/bootstrap.php
    |-- config/config.php
    |-- exceptions/exceptions.php
    |-- class autoloader
    |-- PHP session setup
    |-- shared helper functions
    |
    v
AccessGuard + page-specific authorization
    |
    v
Business classes
(Appointment, Patient, Doctor, UserManager, SlotFinder, ...)
    |
    v
Database
(config/Database.php -> PDO -> MySQL)
    |
    v
HTML / JSON response
    |
    v
Browser renders page or updates part of the page
```

**The most important distinction:** a page should mainly handle the HTTP request and decide what to display. The domain classes should contain the reusable clinic operations and rules. The database class should handle the connection and SQL execution.

---

# 2. Project folder map

```text
PHP-OOP-Clinic-Appointment-Defense/
│
├── index.php
├── change_password.php
├── logout.php
│
├── api/
│   ├── slots.php
│   ├── next_available.php
│   └── poll_status.php
│
├── pages/
│   ├── dashboard.php
│   ├── admin_dashboard.php
│   ├── book.php
│   ├── patients.php
│   ├── doctors.php
│   ├── schedule.php
│   ├── consult.php
│   ├── medical_records.php
│   ├── receipts.php
│   ├── print_receipt.php
│   ├── accounts.php
│   └── audit_log.php
│
├── includes/
│   ├── bootstrap.php
│   ├── header.php
│   ├── sidebar.php
│   └── footer.php
│
├── config/
│   ├── config.php
│   └── Database.php
│
├── interfaces/
│   └── Manageable.php
│
├── exceptions/
│   └── exceptions.php
│
├── classes/
│   ├── Person.php
│   ├── Patient.php
│   ├── Doctor.php
│   ├── User.php
│   ├── AdminUser.php
│   ├── StaffUser.php
│   ├── DoctorUser.php
│   ├── UserManager.php
│   ├── AccessGuard.php
│   ├── AuditLog.php
│   ├── Appointment.php
│   ├── AppointmentStatus.php
│   ├── SlotFinder.php
│   ├── Schedule.php
│   ├── DayOff.php
│   ├── Service.php
│   ├── Receipt.php
│   ├── Consultation.php
│   └── MedicalProfile.php
│
├── sql/
│   ├── schema.sql
│   ├── seed.sql
│   └── migrations/
│       └── 20261125_staff_medical_records_access.sql
│
└── assets/
    ├── css/
    │   ├── app.css
    │   └── receipt-print.css
    ├── js/
    │   └── app.js
    ├── img/
    │   └── alita-mark.svg
    └── vendor/
        ├── bootstrap/
        ├── bootstrap-icons/
        └── inter/
```

---

# 3. What each file does

## 3.1 Root PHP files

| File | Role | What to study |
|---|---|---|
| `index.php` | Application entry point and login page. It loads the shared bootstrap, processes sign-in, and sends an authenticated user to the correct workspace. | Login flow, form handling, `AccessGuard`, redirects. |
| `change_password.php` | Lets a signed-in user change their password. It is also part of the forced-password-change workflow. | Current-password verification, password validation, session/user checks. |
| `logout.php` | Ends the signed-in session through the access-control layer and redirects the browser. | Session cleanup and logout audit event. |

## 3.2 Pages

These are the human-facing screens. They generally load `includes/bootstrap.php`, check the current user and permissions, process the page's request, then render a response using the shared layout.

| File | Role | Main concepts / classes to follow |
|---|---|---|
| `pages/dashboard.php` | Main Staff workspace: operational overview and day-to-day clinic information. | `Appointment`, `Patient`, `Doctor`, dashboard queries, polling. |
| `pages/admin_dashboard.php` | Admin overview and administrative workspace. | `AccessGuard`, `UserManager`, audit-related information. |
| `pages/book.php` | Staff-facing appointment booking interface. It presents the booking steps and submits the selected patient, service, doctor, date, and time. | `Patient`, `Service`, `Doctor`, `SlotFinder`, `Appointment`, `Receipt`. |
| `pages/patients.php` | Patient search and patient management. | `Patient`, `Person`, `Manageable`, database filtering. |
| `pages/doctors.php` | Doctor management, including doctor information and related service/schedule management controls shown by the page. | `Doctor`, `Person`, `Service`, `Schedule`, `DayOff`, `Manageable`. |
| `pages/schedule.php` | Schedule view and schedule/day-off management. | `Schedule`, `DayOff`, `SlotFinder`, `Appointment`. |
| `pages/consult.php` | Doctor's daily patient/appointment workflow and consultation entry. | `Appointment`, `AppointmentStatus`, `Consultation`, `MedicalProfile`, `AccessGuard`. |
| `pages/medical_records.php` | Search and review patient medical records, subject to the user's role and permissions. | `MedicalProfile`, `Consultation`, `Patient`, `AccessGuard`. |
| `pages/receipts.php` | Lists receipts and supports the receipt payment workflow. | `Receipt`, `Appointment`, appointment status rules. |
| `pages/print_receipt.php` | Displays a printable receipt for an appointment/receipt. | `Receipt`, `Appointment`, `receipt-print.css`. |
| `pages/accounts.php` | Admin interface for creating and managing user accounts, account activation, password resets, unlocking, and Staff medical-record access. | `UserManager`, `User`, `AdminUser`, `StaffUser`, `DoctorUser`, `AccessGuard`. |
| `pages/audit_log.php` | Admin read-only view of recorded system activity. | `AuditLog`, `AccessGuard`. |

**Study tip:** open a page and identify four things before reading every line:
1. Which bootstrap file does it load?
2. Which user/permission check runs?
3. Which domain classes does it call?
4. Which HTML/layout files does it include?

That gives you the page's position in the architecture.

## 3.3 API endpoints

API files are PHP endpoints called by JavaScript or browser requests. They usually return data rather than a complete HTML page.

| File | Role | Why it exists |
|---|---|---|
| `api/slots.php` | Returns available appointment slots for the selected date/doctor context. | The booking screen can update available times without reloading the whole page. |
| `api/next_available.php` | Finds the next available appointment opportunity. | Helps Staff find an available slot when the requested date/time is unavailable. |
| `api/poll_status.php` | Supplies refreshed status/dashboard/schedule data for live updates. | Allows the interface to refresh selected information periodically. |

The API endpoints still rely on the same bootstrap, access checks, business classes, and database. They are not a separate application.

## 3.4 Shared includes

| File | Role | Why it matters |
|---|---|---|
| `includes/bootstrap.php` | Shared startup file. Loads configuration and exception definitions, registers the class autoloader, starts the session, and defines shared helper functions. | Most PHP pages and APIs begin here. Study this early. |
| `includes/header.php` | Starts the common page layout, outputs the document head, loads local CSS, and starts the application shell. | Keeps the same visual foundation across pages. |
| `includes/sidebar.php` | Builds the navigation based on the signed-in user's role and shows account/navigation controls. | Connects roles to the pages they can navigate to. |
| `includes/footer.php` | Closes the shared layout, outputs flash/toast configuration, and loads Bootstrap JavaScript and `assets/js/app.js`. | Common JavaScript and UI behavior are loaded here. |

### Bootstrap helpers

`includes/bootstrap.php` defines shared functions used by pages:

- `e(...)` — escapes values before placing them in HTML, helping prevent HTML/script injection.
- `formatTime12(...)` — formats a time in 12-hour display.
- `formatDateHuman(...)` — formats a date for display.
- `flash(...)` — stores a one-time message in the session.
- `consumeFlash()` — retrieves and clears that one-time message.
- `renderPill(...)` — renders a status label.
- `alitaBrandMark()` — returns the shared brand mark.
- `renderDoctorAvatar(...)` — creates a doctor initials/avatar element.
- `renderMiniCalendar(...)` — renders the reusable mini calendar.

These are presentation/request helpers. They are not substitutes for the business rules in the domain classes.

## 3.5 Configuration and database

| File | Role | Why it matters |
|---|---|---|
| `config/config.php` | Defines application name, timezone, database connection settings, session timeout, login lockout settings, minimum password length, polling interval, and base URL. | Central place for environment/application constants. |
| `config/Database.php` | Provides the shared PDO database connection and methods for executing prepared SQL, fetching rows, inserts, transactions, commit, and rollback. | All domain classes use this to communicate with MySQL. |

### How database access works

```text
A page or domain class needs data
       |
       v
Database::getInstance()
       |
       v
Database object
       |
       v
PDO connection
       |
       v
Prepared SQL + bound parameters
       |
       v
MySQL database
```

`Database` uses the singleton pattern in this project: `getInstance()` returns the shared database object. Methods such as `fetchOne()`, `fetchAll()`, `insert()`, and `execute()` provide a consistent way to run SQL.

**Why prepared statements?** User-supplied values should be passed as parameters instead of being concatenated into SQL strings. This separates SQL instructions from the values being searched or saved and helps prevent SQL injection.

`Database::transaction(callable $callback)` groups related database operations into one transaction. If the callback succeeds, the transaction commits; if an exception occurs, the transaction rolls back and the exception is rethrown. This is important when a single operation must not be only partly saved.

## 3.6 Interfaces and exceptions

| File | Role |
|---|---|
| `interfaces/Manageable.php` | Defines a common contract for domain objects that support create, update, find-by-ID, and find-all operations. |
| `exceptions/exceptions.php` | Defines the project's named exception types in one place: `ClinicException`, `AuthenticationException`, `InvalidTransitionException`, and `SlotUnavailableException`. |

### What the exceptions communicate

- `ClinicException` — common base exception for clinic-specific errors.
- `AuthenticationException` — authentication-related failure.
- `InvalidTransitionException` — an appointment or workflow state change is not allowed.
- `SlotUnavailableException` — a requested appointment slot cannot be used.

Using different exception types helps code distinguish *what kind of failure happened* rather than treating every failure as the same generic error.

---

# 4. OOP architecture — understand the classes

## 4.1 Person hierarchy

```text
                 Person (abstract)
                 /              \
            Patient            Doctor
```

- `classes/Person.php` — abstract parent for people in the clinic. It stores shared identity/contact information and provides shared methods such as full name and initials. It declares the abstract `getDisplayLabel()` method.
- `classes/Patient.php` — patient-specific data and database operations. It extends `Person`.
- `classes/Doctor.php` — doctor-specific data and database operations, including doctor-related information such as services. It extends `Person`.

**Why use inheritance here?** A Patient and Doctor are both people and share names/contact details. Instead of duplicating those fields and methods, both reuse `Person`. Their specific behavior stays in their own classes.

## 4.2 User hierarchy

```text
                    User (abstract)
                   /       |       \
             AdminUser  StaffUser  DoctorUser
```

- `classes/User.php` — shared account information and behavior: username, password hash, active state, failed login tracking, lockout state, password-change state, and password operations.
- `classes/AdminUser.php` — Admin role behavior and administrative account actions.
- `classes/StaffUser.php` — Staff role behavior and Staff-specific permission checks.
- `classes/DoctorUser.php` — Doctor account behavior and doctor-account linkage.
- `classes/UserManager.php` — creates the correct user subclass from a database row and handles user account management.

`UserManager` is important because database rows are just arrays. The manager converts a row into the correct object:

```text
users table row
     |
     v
UserManager::hydrate(...)
     |
     +-- role = Admin  -> AdminUser
     +-- role = Staff  -> StaffUser
     +-- role = Doctor -> DoctorUser
```

This is an example of polymorphism: pages can work with a `User` reference while the actual object is an `AdminUser`, `StaffUser`, or `DoctorUser`.

## 4.3 Manageable interface

`interfaces/Manageable.php` describes a shared set of methods for entities that can be created, updated, searched by ID, and listed.

The current interface is implemented by:

- `Patient`
- `Doctor`
- `Service`
- `Schedule`
- `DayOff`

The interface is a contract. It does not contain the SQL or the actual implementation. Each class supplies its own implementation because each type saves different fields to different tables.

> The interface in the current source declares `create()`, `update()`, `findById()`, and `findAll()`. Do not assume it declares a `delete()` method.

## 4.4 Other important domain classes

| Class file | Responsibility | Questions to ask while studying |
|---|---|---|
| `classes/Appointment.php` | Main appointment operations: booking, lookup, rescheduling, and appointment status actions. Coordinates doctors, patients, services, slots, receipts, and audit events. | What must be checked before an appointment is saved? Which operations use transactions? |
| `classes/AppointmentStatus.php` | PHP backed enum for `Booked`, `Arrived`, `Completed`, `Cancelled`, and `No-Show`; defines valid transitions and whether a status holds a slot. | Which transitions are allowed? Which statuses release the slot? |
| `classes/SlotFinder.php` | Finds and evaluates appointment slots using doctor schedules, day-offs, existing appointments, and date/time rules. | How does it decide a slot is open? How are past slots excluded? |
| `classes/Schedule.php` | Represents a doctor's recurring weekly schedule blocks and validates time ranges/overlaps. | How are weekday and time ranges validated? |
| `classes/DayOff.php` | Represents a doctor's day off and its database operations. | How does a day off affect slot availability? |
| `classes/Service.php` | Represents a clinic service, including its name, price, and active state. | How are services validated and linked to doctors? |
| `classes/Receipt.php` | Handles receipt records and payment/void behavior associated with appointments. | When is a receipt created? When can it become paid or void? |
| `classes/Consultation.php` | Handles consultation records/notes connected to a patient and appointment. | Which doctor/appointment is the consultation associated with? |
| `classes/MedicalProfile.php` | Handles the patient's medical profile and its saved information/version history behavior. | How are profile changes saved and previous versions retained? |
| `classes/AccessGuard.php` | Handles login, logout, current-user/session retrieval, authentication requirements, role/permission checks, and patient-record access rules. | How is the current user established? Where are permissions checked? |
| `classes/AuditLog.php` | Writes and retrieves audit events. | Which actions are logged, and which user performed them? |

---

# 5. Four OOP pillars in this project

## Encapsulation

A class keeps its data and the rules for changing that data together. For example, `Person` stores its properties and uses setters to validate names. `User` manages password and account state through methods rather than asking every page to update those fields directly.

**Study:** `Person.php`, `User.php`, `Service.php`, `Schedule.php`.

## Inheritance

A child class reuses and extends a parent class.

- `Patient extends Person`
- `Doctor extends Person`
- `AdminUser extends User`
- `StaffUser extends User`
- `DoctorUser extends User`

**Study:** the parent first, then each child.

## Polymorphism

Different classes can be used through a shared parent type or interface, while each class provides its own behavior.

Examples:
- `UserManager` returns different subclasses depending on the role in the database.
- `User::can($action)` is implemented according to each role.
- `Person` requires child classes to provide their own `getDisplayLabel()`.
- Classes implementing `Manageable` provide their own create/update/find behavior.

**Study:** `User.php`, all three user subclasses, `Person.php`, `Patient.php`, `Doctor.php`, and `Manageable.php`.

## Abstraction

An abstract class or interface describes what related objects have in common without requiring every detail to live in one class.

Examples:
- `Person` is abstract because the application uses concrete Patients and Doctors, not a generic Person record.
- `User` is abstract because the application uses role-specific user objects.
- `Manageable` defines a shared contract.
- `AppointmentStatus` provides a limited, known set of valid status values.

---

# 6. How the main workflows connect

## 6.1 Login workflow

```text
Browser submits username + password
             |
             v
         index.php
             |
             v
     AccessGuard::login()
             |
             +--> UserManager::findByUsername()
             |          |
             |          v
             |     Database / users table
             |
             +--> User::verifyPassword()
             |
             +--> lockout / active-account checks
             |
             +--> User::registerSuccessfulLogin()
             |
             +--> AuditLog::record()
             |
             v
      Session identifies user
             |
             v
 AccessGuard::getHomeUrl()
             |
             v
 Role-specific dashboard
```

Important files to read in order:
1. `index.php`
2. `classes/AccessGuard.php`
3. `classes/UserManager.php`
4. `classes/User.php`
5. `classes/AdminUser.php`, `StaffUser.php`, `DoctorUser.php`
6. `classes/AuditLog.php`

Things to understand:
- A password should be verified against a stored password hash, not compared as plain text.
- Failed attempts and lockout state belong to the account workflow.
- `UserManager` hydrates the correct role-specific class.
- `AccessGuard` keeps track of the current authenticated user.
- The audit log records important security events.

## 6.2 Appointment booking workflow

```text
Staff opens pages/book.php
          |
          v
Select patient, service, doctor, date and time
          |
          +--> Patient::findById()
          +--> Service::findById()
          +--> Doctor::findById()
          |
          v
api/slots.php <---- SlotFinder
          |
          v
Show available times in the browser
          |
          v
Staff confirms booking
          |
          v
Appointment booking method
          |
          +--> validate patient / doctor / service
          +--> validate service offered by doctor
          +--> validate date and time
          +--> SlotFinder checks schedule, day-off and availability
          +--> database unique slot constraints provide final protection
          |
          v
Database transaction
          |
          +--> insert appointment
          +--> create initial receipt
          |
          v
Commit transaction
          |
          +--> AuditLog records the event
          |
          v
Show success / receipt information
```

Why is `SlotFinder` not the only protection? Availability can change between the time the browser displays a slot and the time Staff confirms it. Two users could try to book the same slot at nearly the same time. The database's unique constraints are the final concurrency guard. Application checks improve the user experience; database constraints protect the stored data.

**Study:** `pages/book.php` → `api/slots.php` → `classes/SlotFinder.php` → `classes/Appointment.php` → `classes/Receipt.php` → `config/Database.php` → `sql/schema.sql`.

## 6.3 Appointment status workflow

```text
                 Booked
                /  |   \
               /   |    \
          Arrived  |   Cancelled
             |     |
         Completed No-Show
                       |
                same-day undo
                       |
                    Arrived
```

The diagram is a learning overview, not a replacement for the exact rules in `AppointmentStatus::canTransitionTo()` and the checks inside `Appointment`.

The enum is useful because it centralizes the allowed status names and transition logic. The `Appointment` class performs the actual database updates and checks the context for each operation.

**Study:** `AppointmentStatus.php` first, then the status-changing methods in `Appointment.php`, then the page that invokes each action.

## 6.4 Schedule and slot-finding workflow

```text
Doctor
  |
  +--> Schedule (weekly working-time blocks)
  |
  +--> DayOff (dates/times unavailable)
  |
  +--> Appointments already occupying slots
             |
             v
         SlotFinder
             |
             +--> checks date/time rules
             +--> checks schedule coverage
             +--> checks day-off conflicts
             +--> checks existing appointments
             |
             v
        Available slot list
             |
             +--> api/slots.php
             +--> api/next_available.php
             +--> booking page
```

A schedule describes when a doctor normally works. A day-off describes an exception to that availability. Existing appointments occupy otherwise valid times. `SlotFinder` combines these sources to determine which slots can be offered.

**Study:** `Schedule.php` → `DayOff.php` → `AppointmentStatus.php` → `SlotFinder.php` → `api/slots.php` → `api/next_available.php`.

## 6.5 Consultation and medical records workflow

```text
Doctor signs in
      |
      v
pages/consult.php
      |
      v
Appointment list for the doctor / day
      |
      v
Doctor opens a patient visit
      |
      +--> Appointment
      +--> Consultation
      +--> MedicalProfile
      |
      v
Save consultation / profile changes
      |
      v
Database records current information
and preserves supported history snapshots
      |
      v
pages/medical_records.php
      |
      v
AccessGuard checks who may view the record
```

Medical records are sensitive. Do not assume that being signed in automatically grants access to every patient's history. Read the permission checks in `AccessGuard.php` and the checks in the relevant page before changing record-related code.

**Study:** `pages/consult.php` → `classes/AccessGuard.php` → `classes/Consultation.php` → `classes/MedicalProfile.php` → `pages/medical_records.php` → relevant tables in `schema.sql`.

## 6.6 Receipt workflow

```text
Appointment is booked
       |
       v
Receipt is created with the booking
       |
       v
Visit is completed
       |
       v
Staff can mark receipt as Paid
       |
       v
pages/receipts.php
       |
       v
pages/print_receipt.php
```

The receipt is connected to the appointment. Read the validation in `Receipt.php` and the appointment status rules before changing payment behavior. A receipt should not be treated as an unrelated standalone record.

## 6.7 Admin account and audit workflow

```text
Admin signs in
     |
     +--> pages/accounts.php
     |       |
     |       v
     |    UserManager
     |       |
     |       +--> create / update / deactivate accounts
     |       +--> reset password / unlock account
     |       +--> manage Staff medical-record access
     |
     +--> pages/audit_log.php
             |
             v
          AuditLog
             |
             v
          audit_log table
```

The Admin page is the interface. `UserManager` performs account-management operations. `AuditLog` records and retrieves audit events. `AccessGuard` ensures the current user has the required access.

## 6.8 Live refresh / browser interaction

```text
pages/dashboard.php or pages/schedule.php
                 |
                 v
             footer.php
                 |
                 +--> assets/js/app.js
                 +--> LC_CONFIG.pollInterval
                 |
                 v
        JavaScript periodically requests
             api/poll_status.php
                 |
                 v
          PHP reads current data
                 |
                 v
       Browser updates selected UI areas
```

The configured polling interval is `POLL_INTERVAL_MS` in `config/config.php`. The shared footer passes it to JavaScript as `LC_CONFIG.pollInterval`. Keep the API endpoint, configuration value, and JavaScript behavior in sync if you change polling.

---

# 7. Database map

The database is defined in `sql/schema.sql`. The current schema creates these 13 tables:

| Table | Purpose | Related PHP classes |
|---|---|---|
| `doctors` | Doctor profiles and doctor-specific data. | `Doctor`, `Person` |
| `services` | Clinic services and their prices/active state. | `Service` |
| `patients` | Patient demographic/contact data. | `Patient`, `Person` |
| `users` | Login accounts, roles, password/security state, and account-related fields. | `User`, role subclasses, `UserManager`, `AccessGuard` |
| `doctor_services` | Many-to-many relationship between doctors and services they provide. | `Doctor`, `Service` |
| `doctor_schedules` | Doctors' recurring schedule blocks. | `Schedule`, `SlotFinder` |
| `day_offs` | Doctor day-off/unavailable periods. | `DayOff`, `SlotFinder` |
| `appointments` | Booked clinic visits and their status/date/time relationships. | `Appointment`, `AppointmentStatus`, `SlotFinder` |
| `receipts` | Payment/receipt records associated with appointments. | `Receipt` |
| `consultations` | Consultation notes and visit-related clinical information. | `Consultation` |
| `medical_profiles` | Current patient medical profile information. | `MedicalProfile` |
| `medical_record_history` | Historical snapshots of medical-record changes. | `MedicalProfile` |
| `audit_log` | Recorded security and operational events. | `AuditLog`, `AccessGuard`, other domain classes |

### Learn the relationships, not just the table names

A simplified conceptual relationship map:

```text
doctors --------< doctor_services >-------- services
   |
   +-----------< doctor_schedules
   |
   +-----------< day_offs
   |
   +-----------< appointments >----------- patients
                       |
                       +------------------ services (selected service)
                       |
                       +------------------ receipts
                       |
                       +------------------ consultations

patients -------- medical_profiles
    |
    +------------ medical_record_history

users ----------- audit_log (actor / user who performed an event)
```

The arrows indicate conceptual relationships. For exact foreign keys, indexes, unique constraints, generated columns, and column names, inspect `sql/schema.sql` itself.

### Important database concepts in this project

- **Primary key:** uniquely identifies a row.
- **Foreign key:** links a row to a related row in another table.
- **Many-to-many relationship:** `doctor_services` connects doctors and services.
- **Prepared statement:** SQL with separately bound values.
- **Transaction:** a group of database operations that should succeed or fail together.
- **Unique constraint/index:** prevents duplicate values or conflicting records at the database level.
- **Generated column:** a database-computed value; the appointment slot logic uses the schema's generated/indexed slot design to help prevent double booking.

Do not change table or column names without reviewing every SQL query and every relationship that depends on them.

---

# 8. Frontend assets — how the design is connected

| File / folder | Role |
|---|---|
| `assets/css/app.css` | Main application stylesheet: layout, colors, components, responsive behavior, themes, and visual effects. |
| `assets/css/receipt-print.css` | Print-specific receipt styling. |
| `assets/js/app.js` | Browser-side interactions, UI behavior, theme/sidebar controls, toast behavior, and live refresh logic. |
| `assets/img/alita-mark.svg` | Application logo/brand mark. |
| `assets/vendor/bootstrap/bootstrap.min.css` | Bundled Bootstrap CSS framework. |
| `assets/vendor/bootstrap/bootstrap.bundle.min.js` | Bootstrap JavaScript components. |
| `assets/vendor/bootstrap-icons/bootstrap-icons.min.css` | Icon font stylesheet. |
| `assets/vendor/bootstrap-icons/fonts/` | Actual Bootstrap Icons font files. |
| `assets/vendor/inter/` | Bundled Inter font files. |

### How CSS and JavaScript are loaded

`includes/header.php` loads the favicon, Bootstrap CSS, Bootstrap Icons, and `app.css`.

`includes/footer.php` loads Bootstrap's JavaScript bundle and `app.js`. It also exposes a small `LC_CONFIG` object to the browser, including the base URL, polling interval, and flash message.

This means a visual or interactive feature may involve several files:
- PHP outputs the HTML element.
- CSS gives the element its appearance.
- JavaScript finds the element and adds behavior.
- An API endpoint may provide data to that JavaScript.

When a button appears to do nothing, inspect all four places before deciding where the bug is.

---

# 9. Security and access-control map

| Concern | Main implementation to inspect |
|---|---|
| Password hashing and verification | `classes/User.php` |
| Login and logout | `classes/AccessGuard.php`, `index.php`, `logout.php` |
| Failed login tracking and lockout | `classes/User.php`, `classes/AccessGuard.php`, `config/config.php` |
| Session initialization | `includes/bootstrap.php` |
| Session inactivity timeout | `classes/AccessGuard.php`, `config/config.php` |
| Forced password change | `classes/User.php`, `classes/AccessGuard.php`, `change_password.php` |
| Role and permission decisions | `classes/User.php`, `AdminUser.php`, `StaffUser.php`, `DoctorUser.php`, `AccessGuard.php` |
| Patient-record access | `classes/AccessGuard.php`, `pages/medical_records.php`, `pages/consult.php` |
| Audit events | `classes/AuditLog.php` and calls from other classes |
| SQL injection defense | `config/Database.php` and parameterized SQL in callers |
| HTML output escaping | `e()` in `includes/bootstrap.php` |

### CSRF status — read this before deployment

The cleaned project version supplied for this README has had its CSRF-specific implementation removed at the user's request. Therefore, do not describe the current version as CSRF-protected. Ordinary session handling, password verification, role checks, and prepared SQL are separate controls; they do not replace CSRF protection.

For a real deployment, restore a suitable CSRF token mechanism for state-changing browser requests and test it across all forms and AJAX requests. Keep this academic/demo build off public networks unless it has been secured and reviewed.

---

# 10. SQL files and installation

| File | Role |
|---|---|
| `sql/schema.sql` | Creates the database structure, constraints, indexes, and database account/grants used by the project. |
| `sql/seed.sql` | Inserts sample/demo records. Treat it as setup data, not as a routine update script. |
| `sql/migrations/20261125_staff_medical_records_access.sql` | Adds the Staff medical-record access capability for an existing database installation. Review and run it only when the database needs that upgrade. |

## Basic local setup

1. Install and start a local PHP/MySQL environment such as XAMPP.
2. Put the project folder under the web server's document root.
3. Start Apache and MySQL.
4. Create/import the database using `sql/schema.sql`.
5. Import `sql/seed.sql` only when you want the supplied demo data. It can reset or replace demo data, so do not run it against records you need to keep.
6. Check the database connection values in `config/config.php`.
7. Open the project through the local web server, for example `http://localhost/PHP-OOP-Clinic-Appointment-Defense/`.

The actual database name, username, password, and privileges must agree between `config/config.php` and the database setup in `schema.sql`. Change demo credentials before any non-demo use.

---

# 11. Recommended study roadmap

Do not try to memorize all files at once. Follow the dependencies: start with the shared foundation, then learn one complete feature from browser to database.

## Stage 1 — Understand how a request starts

1. `index.php`
2. `includes/bootstrap.php`
3. `config/config.php`
4. `config/Database.php`
5. `includes/header.php`
6. `includes/sidebar.php`
7. `includes/footer.php`

Goal: explain what happens when a user opens the application and how a page gets its configuration, session, database access, and layout.

## Stage 2 — Learn the OOP foundations

1. `interfaces/Manageable.php`
2. `classes/Person.php`
3. `classes/Patient.php`
4. `classes/Doctor.php`
5. `classes/User.php`
6. `classes/AdminUser.php`
7. `classes/StaffUser.php`
8. `classes/DoctorUser.php`
9. `classes/UserManager.php`

Goal: explain inheritance, encapsulation, abstraction, polymorphism, and why the application has separate role classes.

## Stage 3 — Learn authentication and permissions

1. `classes/AccessGuard.php`
2. `classes/AuditLog.php`
3. `change_password.php`
4. `logout.php`
5. `pages/accounts.php`
6. `pages/audit_log.php`

Goal: trace a login, explain how the current user is stored/retrieved, and identify where authorization is enforced.

## Stage 4 — Learn the most important clinic workflow: booking

1. `pages/book.php`
2. `api/slots.php`
3. `classes/SlotFinder.php`
4. `classes/AppointmentStatus.php`
5. `classes/Appointment.php`
6. `classes/Receipt.php`
7. `sql/schema.sql`

Goal: explain every validation before booking, how an open slot is found, how a booking is saved, and how duplicate booking is prevented.

## Stage 5 — Learn schedules and doctor management

1. `pages/doctors.php`
2. `classes/Doctor.php`
3. `classes/Service.php`
4. `classes/Schedule.php`
5. `classes/DayOff.php`
6. `pages/schedule.php`
7. `api/next_available.php`

Goal: explain how doctor services and working hours affect the slots that can be booked.

## Stage 6 — Learn clinical records

1. `pages/consult.php`
2. `classes/Consultation.php`
3. `classes/MedicalProfile.php`
4. `pages/medical_records.php`
5. `classes/AccessGuard.php`
6. `sql/schema.sql`

Goal: explain how a visit is connected to consultation notes and a patient's medical profile, and how access is restricted.

## Stage 7 — Learn payments and the user interface

1. `pages/receipts.php`
2. `pages/print_receipt.php`
3. `assets/css/receipt-print.css`
4. `includes/header.php`
5. `includes/footer.php`
6. `assets/css/app.css`
7. `assets/js/app.js`
8. `api/poll_status.php`

Goal: explain how a receipt is displayed/printed and how the browser's styling and JavaScript connect to PHP.

---

# 12. How to read a PHP feature without getting lost

For any feature, use this checklist:

1. **Find the screen.** Which file does the user open?
2. **Find the request handler.** Is the action submitted to the same page or an API endpoint?
3. **Find the access check.** Which roles are allowed to perform it?
4. **Find the domain method.** Which class actually performs the operation?
5. **Find the SQL.** Which table is read or changed?
6. **Find the response.** Does PHP render HTML, redirect, set a flash message, or return JSON?
7. **Find the browser behavior.** Does `app.js` update the screen or call an API?
8. **Check failure paths.** What happens when the record is missing, the input is invalid, permission is denied, or the database rejects the operation?

When you find a method call such as:

```php
Appointment::findById($id);
```

search for the method definition, read its SQL, identify the table it queries, then return to the page to see how the result is used. This is how you build a reliable mental map of the code.

---

# 13. Important design decisions — and why they exist

## Why separate pages from classes?

Pages deal with HTTP requests and HTML. Domain classes represent clinic concepts and operations. This separation reduces duplicated business rules and makes the same operation reusable from more than one page or API endpoint.

## Why use `UserManager`?

The database stores a role value, but the PHP application needs a matching object. `UserManager` centralizes the conversion from a database row to the correct subclass instead of repeating role-switching code in every page.

## Why use `AppointmentStatus`?

A status is not just arbitrary text. It controls what can happen next and whether the appointment continues to occupy its time slot. The enum makes the allowed values and transition rules easier to find and maintain.

## Why use `SlotFinder`?

Slot availability depends on multiple sources: the doctor's schedule, day-offs, existing appointments, and date/time restrictions. Putting this logic in one class avoids making every page independently calculate availability.

## Why use transactions for booking?

Booking can require more than one database write. If the appointment is saved but its required receipt is not, the system may be left in an inconsistent state. A transaction makes the related operations succeed together or roll back together.

## Why keep a database unique constraint if PHP already checks availability?

A PHP check can become outdated between checking and inserting. The database constraint protects against two simultaneous requests taking the same slot. Application validation and database constraints solve different parts of the same problem.

## Why keep an audit log?

Some actions are important to trace later, especially authentication and changes to accounts or clinical information. The audit log records events and the actor associated with them.

## Why keep medical record history?

A current medical profile only tells you the latest state. Version history helps preserve previous snapshots so changes can be reviewed.

---

# 14. Testing and safe-change checklist

Before considering a code change complete:

- [ ] PHP syntax checks pass for every modified PHP file.
- [ ] Every changed class can still be autoloaded.
- [ ] Every `require` / `require_once` path still points to a real file.
- [ ] Interface implementations still match the interface signatures.
- [ ] Role permissions still allow the intended actions and deny the others.
- [ ] Prepared statements and parameter binding remain in place.
- [ ] Transactions commit on success and roll back on exceptions.
- [ ] Booking still rejects past, off-schedule, day-off, and occupied slots.
- [ ] Concurrent attempts cannot create duplicate doctor/patient slots.
- [ ] Appointment status transitions still follow the enum and business rules.
- [ ] Receipt payment/void rules still match appointment status.
- [ ] Medical-record access and version history still work.
- [ ] Audit events are still recorded for important actions.
- [ ] Polling and next-available-slot behavior still work.
- [ ] CSS, JavaScript, Bootstrap, icons, and fonts still load.
- [ ] The database schema and existing records remain compatible.

A PHP syntax check is not a functional test. It proves that PHP can parse a file, not that a booking, payment, permission check, or database query works correctly. Test important workflows in a local copy of the database.

---

# 15. Suggested practice questions

Use these to check whether you understand the system:

1. What happens after a user submits the login form?
2. Why does `index.php` load `bootstrap.php`?
3. What is the difference between `AccessGuard` and `UserManager`?
4. Why does `Patient` extend `Person`?
5. What does the `Manageable` interface require?
6. How does `UserManager` know whether to create an `AdminUser`, `StaffUser`, or `DoctorUser`?
7. Why is appointment status represented by an enum?
8. What is the difference between a doctor's schedule and a day off?
9. Why does the booking page need `SlotFinder`?
10. Why is a database unique index still necessary if PHP checks for an available slot?
11. Why should appointment creation and receipt creation use a transaction?
12. What does `poll_status.php` do that a normal page does not?
13. How are consultation notes different from the medical profile?
14. Where is medical-record access checked?
15. Which file records audit events?
16. What is the difference between `app.css` and `app.js`?
17. Why is removing CSRF protection a deployment risk?
18. What could break if a database column is renamed?

Try answering each question by pointing to the exact file and method, not only by giving a general definition.

---

# 16. Final advice: learn one complete path at a time

The best way to understand ALITA is not to read every PHP file from top to bottom. Pick one user action—such as logging in, booking an appointment, checking in a patient, or printing a receipt—and trace it all the way through:

**Browser → Page/API → Bootstrap and access checks → Domain class → Database → Response → Browser.**

Once you can explain one workflow without guessing, repeat the same method with another feature. After a few workflows, the connections between the files will become much easier to understand.
