# Web Ticket AI - Technical Documentation

## 1. Purpose

`Web Ticket AI` is a native PHP web application for intake and triage of support tickets.
For each submitted ticket, the system:

1. Classifies category
2. Assigns severity
3. Extracts structured fields from free text
4. Scores input quality
5. Suggests a response draft
6. Routes to a support team
7. Detects likely duplicates against recent tickets

The final enriched ticket record is persisted in MySQL and displayed in the UI.

## 2. Technology Stack

- Language: PHP 8+ (strict types, `match`, `str_starts_with`)
- Database: MySQL 8+ (JSON fields, foreign key, timestamp defaults)
- Frontend: Server-rendered PHP templates + vanilla CSS + vanilla JS
- Routing: Custom lightweight router
- Data access: PDO (prepared statements)

No framework or package manager is used in this repository.

## 3. Repository Structure

```text
public/
  index.php                 # Front controller and autoloader bootstrap
  .htaccess                 # Apache rewrite to front controller
  assets/
    css/style.css           # UI styling
    js/app.js               # Description character counter

src/
  Core/
    App.php                 # Route registration + request dispatch + top-level error handling
    Router.php              # Pattern-based router with {param} support
    Env.php                 # .env loader + runtime APP_URL auto-detection
    Database.php            # Shared PDO connection
    View.php                # Template rendering and escaping helpers
    Flash.php               # Session-based flash messages
  Controllers/
    HomeController.php      # Dashboard/form page
    TicketController.php    # Create + detail endpoints
  Repositories/
    TicketRepository.php    # SQL persistence + retrieval
  Services/
    TicketWorkflowService.php   # Orchestration: AI analysis + duplicate detection + save
    TicketAiService.php         # Local heuristic classifier/extractor/scorer
    DuplicateDetector.php       # Hash and similarity duplicate detection
    OpenAiTicketAnalyzer.php    # Optional OpenAI-based analyzer (currently not wired)

views/
  layout.php               # Shared shell template
  home.php                 # Ticket form + recent ticket list
  ticket_detail.php        # Enriched ticket detail page

database/
  schema.sql               # Database + tickets table DDL

.env / .env.example        # Runtime configuration
README.md                  # Short project summary
```

## 4. Runtime Architecture

### 4.1 Entry Point

- `public/index.php` starts the session, sets `BASE_PATH`, registers an autoloader for `App\*`, loads `.env`, sets timezone, and executes `App::run()`.

### 4.2 Request Dispatch

- `App` registers these routes:
  - `GET /` -> `HomeController::index`
  - `POST /tickets` -> `TicketController::store`
  - `GET /tickets/{id}` -> `TicketController::show`
- Path normalization removes base path when app is hosted in a subdirectory.
- `Router` resolves `{id}` style route parameters via regex conversion.

### 4.3 Error Handling

- Unhandled exceptions in `App::run()` return HTTP 500.
- If `APP_DEBUG=true`, response includes exception message.
- Otherwise, generic `500 Internal Server Error` is returned.

## 5. End-to-End Processing Flow

### 5.1 Ticket Creation (`POST /tickets`)

1. `TicketController::store` reads `requester_name`, `requester_email`, `subject`, `description`.
2. If `subject` or `description` is empty:
   - set flash error + old form data
   - redirect to `/`
3. `TicketWorkflowService::process` orchestrates enrichment:
   - local AI analysis (`TicketAiService`)
   - hash generation + duplicate detection (`DuplicateDetector`)
   - persist via `TicketRepository::create`
   - reload persisted record with `findById`
4. Flash success message is set and user is redirected to `/tickets/{id}`.

### 5.2 Ticket Detail (`GET /tickets/{id}`)

1. `TicketController::show` validates `{id}` is numeric.
2. Repository loads ticket by id.
3. If missing -> `404 Ticket Not Found`.
4. On success, `views/ticket_detail.php` renders complete workflow output.

### 5.3 Dashboard (`GET /`)

1. `HomeController::index` loads up to 100 recent tickets.
2. Renders form, flash messages, and ticket table in `views/home.php`.

## 6. Service Logic Details

### 6.1 `TicketWorkflowService`

Responsibilities:

- Normalize input (`subject`, `description`, requester fields)
- Invoke AI analysis
- Run duplicate detection against recent candidates (last 90 days; up to 180 rows)
- Build final `suggested_response` (appends duplicate note when matched)
- Persist enriched ticket
- Return fresh DB row as canonical result

Status assignment:

- `duplicate` when duplicate id is detected
- `new` otherwise

### 6.2 `TicketAiService` (Heuristic Engine)

This is the active analysis engine.

### Category classification

Keyword scoring over normalized text for:

- `Billing`
- `Access`
- `Bug`
- `Feature Request`
- `Infrastructure`
- `Security`
- `Account`

If all scores are zero -> `Other`.

### Severity classification

- `Critical` if critical incident/security keywords are present
- `High` if urgent/blocking keywords are present
- `Low` for minor/question keywords
- default `Medium`

### Routing

Category-to-team mapping:

- Billing -> Finance Support
- Access -> Identity & Access Team
- Bug -> Application Engineering
- Feature Request -> Product Management
- Infrastructure -> SRE Team
- Security -> Security Operations
- Account -> Customer Success
- Other -> General Support

### Field extraction

Extraction sources:

- Form context (requester fields)
- Regex matches (email, invoice id, user id, URL, timestamp)
- Label-line parsing (for lines like `environment: prod`, `steps: ...`)
- Environment keywords (`prod`, `staging`, `qa`, `dev`)

### Required fields by category

The service computes missing fields from category-specific required sets.

### Quality score

Starts at `100`, then:

- description too short: penalty (`-30` if <50 chars, `-10` if <120 chars)
- missing required fields: penalty up to `-40` (`8` per missing field)
- no punctuation: `-5`
- process-signaling words present (`step`, `expected`, `actual`, `when`, `after`): `+5`

Final clamp: `0..100`.

### Response draft

Generated plain-text response includes:

- greeting
- category + severity statement
- severity-specific triage sentence
- routing destination
- missing field request (if needed)

### 6.3 `DuplicateDetector`

Two-stage strategy:

1. Exact duplicate by SHA-1 of normalized `subject + description`
2. If no exact match, Jaccard similarity on token sets against recent candidates

Behavior:

- tokens shorter than 3 chars are dropped
- non-alphanumeric characters are stripped
- duplicate threshold is `>= 0.82`
- returned score is rounded to 2 decimals

Return shape:

- `{ duplicate_of: int|null, duplicate_score: float|null }`

### 6.4 `OpenAiTicketAnalyzer` (Optional, currently inactive)

This service can call OpenAI `/chat/completions` with JSON-only output constraints and configurable model/base URL.

Current state in code:

- Implemented and configurable via `OPENAI_*` env vars
- Not integrated into `TicketWorkflowService` or `TicketAiService`
- Returning `null` on network/format/API failures (graceful fallback style)

## 7. Data Layer

### 7.1 Database Schema

The system uses one main table: `tickets`.

Key columns:

- Identity: `id`
- Request input: `requester_name`, `requester_email`, `subject`, `description`
- Derived artifacts: `raw_text`, `normalized_hash`
- AI outputs: `category`, `severity`, `routing_team`, `suggested_response`
- Structured extraction: `extracted_fields` (JSON), `missing_fields` (JSON)
- Quality and duplicate metadata: `quality_score`, `duplicate_of`, `duplicate_score`
- Workflow status: `status` (`new` or `duplicate` in current implementation)
- Audit timestamps: `created_at`, `updated_at`

Constraints and indexes:

- self-referencing FK on `duplicate_of` (`ON DELETE SET NULL`)
- indexes on `created_at`, `category`, `severity`, `status`, `normalized_hash`

### 7.2 Repository Contract (`TicketRepository`)

- `create(array $data): int`
  - inserts ticket and returns new id
- `findAll(int $limit = 100): array`
  - recent-first list for dashboard
- `findById(int $id): ?array`
  - single ticket retrieval
- `findRecentCandidates(int $limit = 150): array`
  - for duplicate detection, only last 90 days

Mapping behavior:

- JSON columns are decoded into arrays
- scalar casts are normalized (`id`, `quality_score`, `duplicate_of`, `duplicate_score`)

## 8. Frontend/UI Notes

- `layout.php` provides app shell and loads static assets under detected base path.
- `home.php` contains:
  - ticket submission form
  - error/success flash alerts
  - recent tickets table with severity badges
- `ticket_detail.php` displays:
  - original ticket content
  - AI classification output
  - extracted + missing fields
  - response draft
- `public/assets/js/app.js` adds live character count for description field.

## 9. Configuration

### 9.1 Core Environment Variables

- `APP_NAME` (default title/header)
- `APP_ENV` (environment label, currently informational)
- `APP_DEBUG` (controls detailed 500 output)
- `APP_TIMEZONE` (PHP default timezone)
- `APP_URL` (optional; if absent, runtime auto-detected from request host/scheme/base path)

Database:

- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

Optional OpenAI (unused unless wired):

- `OPENAI_API_KEY`
- `OPENAI_API_BASE`
- `OPENAI_MODEL`
- `OPENAI_TIMEOUT`
- `OPENAI_ORGANIZATION`
- `OPENAI_PROJECT`

### 9.2 Env Loader Behavior

`Env::load()`:

- reads `.env` once
- ignores blank lines and `#` comments
- strips matching single or double quotes
- populates `$_ENV`, `$_SERVER`, and process env (`putenv`)

## 10. Deployment and Execution

### 10.1 Local Setup

1. Create MySQL database/tables using `database/schema.sql`.
2. Configure `.env` with DB credentials.
3. Serve `public/` as web root.

Built-in server example:

```bash
php -S localhost:8080 -t public
```

Apache note:

- `public/.htaccess` rewrites non-file/non-directory requests to `index.php`.

### 10.2 Runtime Requirements

- PHP 8+ with:
  - PDO MySQL extension
  - session support
  - `curl` only needed if OpenAI analyzer is integrated
- MySQL 8+ recommended

## 11. Security and Reliability Considerations

Current positives:

- SQL uses prepared statements
- output is HTML-escaped through `View::escape()`
- strict typing enabled project-wide
- duplicate detection avoids expensive full-history scanning (90-day window)

Current gaps/risk areas:

- no CSRF protection on ticket submission form
- no authentication/authorization
- no rate limiting or abuse controls
- no centralized logging or error tracking
- no automated tests in repository
- no migration/versioning system for schema changes
- OpenAI analyzer has no request retry/backoff or explicit timeout observability

## 12. Extension Points

Recommended integration path for real AI model:

1. Inject `OpenAiTicketAnalyzer` into `TicketWorkflowService`.
2. Call OpenAI analyzer first when API key is configured.
3. Validate response shape before persistence.
4. Fallback to `TicketAiService` when remote inference fails.
5. Add telemetry fields (provider, model, latency, fallback reason).

Other practical enhancements:

- add unit tests for classifier, scorer, and duplicate detector
- add feature tests for route flows
- add CSRF token handling
- add ticket lifecycle states beyond `new/duplicate` (e.g., triaged, in_progress, resolved)
- add pagination for dashboard list

## 13. Route and Data Contracts (Quick Reference)

### Routes

- `GET /`
  - returns dashboard HTML
- `POST /tickets`
  - form fields:
    - `requester_name` optional
    - `requester_email` optional
    - `subject` required
    - `description` required
  - redirects to `GET /tickets/{id}` on success
- `GET /tickets/{id}`
  - `{id}` must be numeric
  - returns ticket detail HTML or 404

### Ticket status values in current code

- `new`
- `duplicate`

## 14. Known Inconsistencies to Track

- `.env.example` sets `DB_NAME=web_ticket` while current `.env` uses `DB_NAME=ai-ticket`.
- `OpenAiTicketAnalyzer.php` exists but is not part of active workflow orchestration.

## 15. Summary

The project is a clean, framework-free PHP ticket triage system with deterministic local analysis and duplicate detection. The implementation is production-directional in structure (routing, service/repository separation, indexed persistence), but still at an early operational maturity stage due to missing security controls, observability, and automated tests.
