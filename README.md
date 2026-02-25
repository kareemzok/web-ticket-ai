# Web Ticket AI Workflow (Native PHP + MySQL)

Support ticket intake app that helps reduce poor-quality and duplicate tickets by running a workflow on each submission:

- Classifies ticket `category` + `severity`
- Extracts required fields from ticket text
- Proposes a response draft
- Routes ticket to the proper support team
- Detects likely duplicates

## Stack

- Native PHP (no framework)
- MySQL
- HTML/CSS/JavaScript

## Project structure

```text
public/              # Front controller, assets, Apache rewrite
src/Core/            # Env, app bootstrap, router, view, flash, DB
src/Controllers/     # HTTP request handlers
src/Repositories/    # MySQL data access
src/Services/        # AI workflow + duplicate detection
views/               # PHP templates
database/schema.sql  # Database schema
.env                 # Runtime configuration
.env.example         # Template for env config
```

## Setup

1. Configure `.env` values (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
2. Run SQL in `database/schema.sql`.
3. Serve `public/` as your web root (Apache or PHP built-in server).

Example with PHP built-in server (from project root):

```bash
php -S localhost:8080 -t public
```

## Main flow

1. User submits a ticket from `/`.
2. `TicketWorkflowService` runs:
   - classification
   - extraction
   - quality scoring
   - routing
   - duplicate detection
3. Ticket is persisted to MySQL and shown in `/tickets/{id}` with full workflow output.

