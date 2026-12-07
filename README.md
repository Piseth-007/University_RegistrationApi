# University Registration System — Backend API

RESTful backend API (`v1`) for the **University Registration System**, built with **Laravel 13**, **Laravel Sanctum** (Hybrid SPA Session Cookie + Bearer Token Authentication), **Laravel Socialite** (Google OAuth 2.0), and **PostgreSQL**.

---

## Tech Stack

- **Framework:** Laravel 13 (`php ^8.3`)
- **API Prefix:** `/api/v1` (configured in `bootstrap/app.php`)
- **Authentication:**
  - Laravel Sanctum 4 (Hybrid SPA Stateful Cookies & Bearer Tokens)
  - Laravel Socialite 5 (Google OAuth 2.0 Sign-In)
- **Database:** PostgreSQL (`pgsql`)
- **Architecture:** FormRequest Validation (with strict password rules), Standardized JSON Exception Handling, Role-Based Access (`admin`, `staff`, `student`)

---

## Prerequisites

- PHP `>= 8.3`
- Composer
- PostgreSQL
- Google Cloud OAuth 2.0 Client Credentials (for Google Sign-In)

---

## Installation & Setup

1. **Install PHP dependencies:**
   ```bash
   composer install
   ```

2. **Configure environment variables:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Update `.env` with your PostgreSQL database, Sanctum, and Google OAuth credentials:
   ```env
   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=university_registration
   DB_USERNAME=postgres
   DB_PASSWORD=your_password

   SANCTUM_STATEFUL_DOMAINS=localhost:3000,127.0.0.1:3000,localhost:8000,127.0.0.1:8000
   SESSION_DRIVER=database

   GOOGLE_CLIENT_ID=your_google_client_id
   GOOGLE_CLIENT_SECRET=your_google_client_secret
   GOOGLE_REDIRECT_URI=http://localhost:8000/api/v1/auth/google/callback
   ```

3. **Run database migrations and seed default roles (`admin`, `staff`, `student`):**
   ```bash
   php artisan migrate --seed
   ```
   *(Or run the role seeder directly: `php artisan db:seed --class=RoleSeeder`)*

4. **Start the development server:**
   ```bash
   php artisan serve
   ```
   The API will be available at `http://localhost:8000/api/v1`.

---

## Default Roles

Seeded via `database/seeders/RoleSeeder.php`:

| Role Name | Description |
| :--- | :--- |
| `admin` | System administrator |
| `staff` | University Staff |
| `student` | University Student *(assigned automatically on registration and Google OAuth sign-up)* |

---

## API Endpoints (`v1`)

Base URL: `http://localhost:8000/api/v1`

| Method | Endpoint | Auth Required | Description |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/register` | No | Register a new student account |
| `POST` | `/api/v1/auth/login` | No | Authenticate user and issue session + Bearer token |
| `GET` | `/api/v1/auth/google` | No | Get Google OAuth 2.0 authorization URL |
| `GET` | `/api/v1/auth/google/callback` | No | Handle Google OAuth callback, create/link user, and issue token |
| `GET` | `/api/v1/auth/user` | Yes (`auth:sanctum`) | Get the currently authenticated user and role |
| `POST` | `/api/v1/auth/logout` | Yes (`auth:sanctum`) | Revoke current Bearer token and invalidate session |
| `GET` | `/api/v1/faculties` | No | List active faculties (supports `?search=`, `?include_inactive=1`) |
| `GET` | `/api/v1/faculties/{faculty}` | No | Get faculty details with majors |
| `GET` | `/api/v1/majors` | No | List active majors (supports `?faculty_id=`, `?degree_level=`, `?study_mode=`, `?search=`) |
| `GET` | `/api/v1/majors/{major}` | No | Get major details with faculty |
| `POST/PUT/DELETE` | `/api/v1/admin/faculties` | Yes (`admin,staff`) | Create, update, or delete faculties |
| `POST/PUT/DELETE` | `/api/v1/admin/majors` | Yes (`admin,staff`) | Create, update, or delete majors |
| `GET` | `/api/v1/applications` | Yes (`student`) | List the authenticated student's applications |
| `POST` | `/api/v1/applications` | Yes (`student`) | Initialize a new draft application for an academic year |
| `GET` | `/api/v1/applications/current` | Yes (`student`) | Get the student's latest application with progress & timeline |
| `GET` | `/api/v1/applications/{application}` | Yes (`student`) | Get full details of a student's application |
| `PUT` | `/api/v1/applications/{application}/personal-info` | Yes (`student`) | Save/update Step 1 Personal Information (supports `save_as_draft: true`) |
| `PUT` | `/api/v1/applications/{application}/academic-background` | Yes (`student`) | Save/update Step 2 Academic Background (supports `save_as_draft: true`) |
| `PUT` | `/api/v1/applications/{application}/program` | Yes (`student`) | Save/update Step 3 Faculty & Major selection |
| `POST` | `/api/v1/applications/{application}/submit` | Yes (`student`) | Validate completion, accept declaration, and submit/resubmit application |
| `GET` | `/api/v1/applications/{application}/status` | Yes (`student`) | Get status summary, 5-step timeline, officer feedback, and history logs |
| `GET` | `/api/v1/applications/{application}/documents` | Yes (`student`) | List uploaded documents, slot checklist, and completion progress |
| `POST` | `/api/v1/applications/{application}/documents` | Yes (`student`) | Upload or replace a document (`multipart/form-data`: `document_type`, `file`) |
| `GET` | `/api/v1/applications/{application}/documents/{document}/download` | Yes (`student`) | Download student's own uploaded document |
| `DELETE` | `/api/v1/applications/{application}/documents/{document}` | Yes (`student`) | Delete an unverified document while application is editable |
| `GET` | `/api/v1/admin/documents` | Yes (`admin,staff`) | List & filter documents across applications with summary counts |
| `GET` | `/api/v1/admin/documents/{document}` | Yes (`admin,staff`) | View document details, applicant summary, and verification history |
| `GET` | `/api/v1/admin/documents/{document}/download` | Yes (`admin,staff`) | Download document for officer review |
| `PATCH` | `/api/v1/admin/documents/{document}/verify` | Yes (`admin,staff`) | Verify, reject, or request replacement (optionally flag application for correction) |

---

### 1. Register (`POST /api/v1/auth/register`)

**Validation Rules:**
- `name`: required, string, max 255 characters
- `email`: required, valid email, max 255 characters, unique in `users`
- `password`: required, string, min 8 characters, uppercase + lowercase (`mixedCase`), numbers, symbols, and must match `password_confirmation`

**Request Body:**
```json
{
    "name": "Student One",
    "email": "student1@example.com",
    "password": "Student@123",
    "password_confirmation": "Student@123"
}
```

**Success Response (`201 Created`):**
```json
{
    "message": "Registration successful.",
    "user": {
        "id": 1,
        "name": "Student One",
        "email": "student1@example.com",
        "role_id": 3,
        "role": {
            "id": 3,
            "name": "student",
            "description": "University Student"
        }
    },
    "token": "1|aBcDeFgHiJkLmNoPqRsTuVwXyZ..."
}
```

---

### 2. Login (`POST /api/v1/auth/login`)

**Request Body:**
```json
{
    "email": "student1@example.com",
    "password": "Student@123"
}
```

**Success Response (`200 OK`):**
```json
{
    "message": "Login successful.",
    "user": {
        "id": 1,
        "name": "Student One",
        "email": "student1@example.com",
        "role_id": 3,
        "role": {
            "id": 3,
            "name": "student",
            "description": "University Student"
        }
    },
    "token": "2|xYzAbCdEfGhIjKlMnOpQrStUvW..."
}
```

---

### 3. Google OAuth Redirect (`GET /api/v1/auth/google`)

Returns the Google OAuth consent screen URL.

**Success Response (`200 OK`):**
```json
{
    "url": "https://accounts.google.com/o/oauth2/auth?client_id=..."
}
```

---

### 4. Google OAuth Callback (`GET /api/v1/auth/google/callback`)

Handles the callback from Google, creates a new `student` user (or links `google_id` and `avatar` to an existing user with the same email), logs the user in, and returns a Sanctum Bearer token.

**Success Response (`200 OK`):**
```json
{
    "message": "Google login successful.",
    "user": {
        "id": 1,
        "name": "Student One",
        "email": "student1@gmail.com",
        "google_id": "109876543210123456789",
        "avatar": "https://lh3.googleusercontent.com/...",
        "role_id": 3,
        "role": {
            "id": 3,
            "name": "student",
            "description": "University Student"
        }
    },
    "token": "3|gOoGlEtOkEnExAmPlE..."
}
```

---

### 5. Get Current User (`GET /api/v1/auth/user`)

**Headers (Postman / Bearer Token):**
```http
Accept: application/json
Authorization: Bearer <your_token>
```

**Success Response (`200 OK`):**
```json
{
    "message": "User retrieved successfully.",
    "user": {
        "id": 1,
        "name": "Student One",
        "email": "student1@example.com",
        "role_id": 3,
        "role": {
            "id": 3,
            "name": "student",
            "description": "University Student"
        }
    }
}
```

---

### 6. Logout (`POST /api/v1/auth/logout`)

**Headers (Postman / Bearer Token):**
```http
Accept: application/json
Authorization: Bearer <your_token>
```

**Success Response (`200 OK`):**
```json
{
    "message": "Logout successful."
}
```

---

## Academic Catalog API (Faculties & Majors)

Public catalog listing endpoints cache default active queries for 5 minutes and automatically invalidate cache on admin/staff updates.

- `GET /api/v1/faculties` — List active faculties (`?search=`, `?include_inactive=1`)
- `GET /api/v1/faculties/{faculty}` — Get faculty details with its majors
- `GET /api/v1/majors` — List active majors (`?faculty_id=` ID or slug, `?degree_level=`, `?study_mode=`, `?search=`, `?include_inactive=1`)
- `GET /api/v1/majors/{major}` — Get major details with its faculty
- `POST|PUT|DELETE /api/v1/admin/faculties` — Admin/Staff faculty CRUD (`auth:sanctum`, `role:admin,staff`)
- `POST|PUT|DELETE /api/v1/admin/majors` — Admin/Staff major CRUD (`auth:sanctum`, `role:admin,staff`)

---

## Student Applications API (`auth:sanctum`, `role:student`)

All application endpoints require a `student` Bearer token and enforce ownership (`403` if accessing another student's application). Applications are editable while in `draft` or `need_correction` status.

### 1. Create Draft Application (`POST /api/v1/applications`)

Generates a unique reference number (e.g., `APP-2026-00001`), prefills the student's email, and logs an initial history entry. Returns `409 Conflict` if an active (non-rejected) application already exists for the same academic year.

**Request Body (optional):**
```json
{
    "academic_year": "2026-2027"
}
```

### 2. Step 1 — Personal Information (`PUT /api/v1/applications/{application}/personal-info`)

Pass `"save_as_draft": true` to save partial progress without required-field errors. Omit it (or set `false`) to validate all required personal, contact, address, and emergency contact fields.

### 3. Step 2 — Academic Background (`PUT /api/v1/applications/{application}/academic-background`)

Pass `"save_as_draft": true` for partial draft saves. When `examination_status` is `"Passed"`, `examination_year` and `grade_result` (`Grade A`–`Grade E`) are required.

### 4. Step 3 — Faculty & Major Selection (`PUT /api/v1/applications/{application}/program`)

Validates that both faculty and major are active and that the major belongs to the selected faculty. `degree_level` and `study_mode` default to the selected major's values if omitted.

```json
{
    "faculty_id": 1,
    "major_id": 2
}
```

### 5. Step 5 — Review & Submit (`POST /api/v1/applications/{application}/submit`)

Verifies that Personal Info, Academic Background, Program Selection, and all 4 required documents are complete, then transitions `draft` -> `submitted` (or `need_correction` -> `resubmitted`).

```json
{
    "declaration_accepted": true
}
```

### 6. Application Status Tracking (`GET /api/v1/applications/{application}/status`)

Returns `summary`, `progress` (5-step completion flags & percentage), 5-step `timeline`, `officer_feedback` (correction reason, required document, deadline), and newest-first `history_logs`.

---

## Document Upload & Officer Verification API

### Supported Document Slots

| `document_type` | Required | Accepted Formats | Max Size |
| :--- | :---: | :--- | :---: |
| `portrait_photo` | Yes | `jpg`, `jpeg`, `png` | 2 MB |
| `national_id` | Yes | `pdf`, `jpg`, `jpeg`, `png` | 5 MB |
| `high_school_certificate` | Yes | `pdf`, `jpg`, `jpeg`, `png` | 5 MB |
| `high_school_exam_result` | Yes | `pdf`, `jpg`, `jpeg`, `png` | 5 MB |
| `birth_certificate` | No | `pdf`, `jpg`, `jpeg`, `png` | 5 MB |
| `other` | No | `pdf`, `jpg`, `jpeg`, `png` | 5 MB |

### Student Document Endpoints (`auth:sanctum`, `role:student`)

- `GET /api/v1/applications/{application}/documents` — Returns uploaded documents, standard slot checklist (`missing` vs status), and application `progress`.
- `POST /api/v1/applications/{application}/documents` — `multipart/form-data` with `document_type` and `file`. Re-uploading a standard slot replaces the previous file and resets status to `pending`. Also allowed when replacing a `rejected` or `needs_replacement` document.
- `GET /api/v1/applications/{application}/documents/{document}/download` — Streams the uploaded file from private storage.
- `DELETE /api/v1/applications/{application}/documents/{document}` — Deletes an unverified document while the application is editable.

### Officer / Admin Verification Endpoints (`auth:sanctum`, `role:admin,staff`)

- `GET /api/v1/admin/documents` — Paginated list with summary counts (`total`, `pending`, `verified`, `rejected`, `needs_replacement`). Supports `?status=`, `?document_type=`, `?faculty_id=`, `?application_id=`, `?search=`, `?per_page=`.
- `GET /api/v1/admin/documents/{document}` — Full document metadata, applicant summary, and audit `histories`.
- `GET /api/v1/admin/documents/{document}/download` — Streams the document file for officer review.
- `PATCH /api/v1/admin/documents/{document}/verify` — Verifies, rejects, or requests replacement for a document:

```json
{
    "status": "needs_replacement",
    "review_note": "Low-resolution scan",
    "rejection_reason": "Ministry stamp at the bottom is blurry.",
    "flag_application_for_correction": true,
    "correction_deadline": "2026-12-20"
}
```
*(Valid `status` values: `verified`, `rejected`, `needs_replacement`. `rejection_reason` is required when `status` is `rejected` or `needs_replacement`.)*

---

## Running Tests

```bash
php artisan test
```

---

## Error Responses

All `/api/*` endpoints return standardized JSON error responses (configured in `bootstrap/app.php`):

- **`422 Unprocessable Entity` (Validation Error):**
  ```json
  {
      "message": "This email address is already registered.",
      "errors": {
          "email": [
              "This email address is already registered."
          ]
      }
  }
  ```
- **`401 Unauthorized`:**
  ```json
  {
      "message": "Unauthenticated. Please log in first."
  }
  ```
- **`403 Forbidden`:**
  ```json
  {
      "message": "You are not authorized to perform this action."
  }
  ```
- **`404 Not Found`:**
  ```json
  {
      "message": "The requested resource or endpoint was not found."
  }
  ```
- **`405 Method Not Allowed`:**
  ```json
  {
      "message": "HTTP method not allowed for this endpoint."
  }
  ```
- **`500 Internal Server Error`:**
  ```json
  {
      "message": "An unexpected server error occurred."
  }
  ```
