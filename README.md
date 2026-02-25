# Web Ticket AI Workflow (Native PHP + MySQL)

Support ticket intake app that helps reduce poor-quality and duplicate tickets by running a workflow on each submission:

- Classifies ticket `category` + `severity`
- Extracts required fields from ticket text
- Scores ticket quality (`0-100`)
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
src/Services/        # Ticket AI workflow + OpenAI integration + duplicate detection
views/               # PHP templates
database/schema.sql  # Database schema
.env                 # Runtime configuration
.env.example         # Template for env config
```

## Setup

1. Copy `.env.example` to `.env`.
2. Configure database values in `.env` (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
3. Configure AI mode in `.env` (see section below).
4. Run SQL in `database/schema.sql`.
5. Serve `public/` as your web root (Apache or PHP built-in server).

Example with PHP built-in server (from project root):

```bash
php -S localhost:8080 -t public
```

## AI Analyzer Modes

`TicketAiService` supports two modes:

- Default mode: built-in heuristic analyzer only.
- OpenAI mode: call OpenAI first, then automatically fallback to heuristic analyzer if API/config fails.

Set these in `.env`:

```dotenv
OPENAI_TICKET_ENABLED=false
OPENAI_API_KEY=
OPENAI_MODEL=gpt-4.1-mini
OPENAI_API_BASE=https://api.openai.com/v1
OPENAI_ORGANIZATION=
OPENAI_PROJECT=
OPENAI_TIMEOUT=20
```

Notes:

- Keep `OPENAI_TICKET_ENABLED=false` to use only default local logic.
- To enable OpenAI, set `OPENAI_TICKET_ENABLED=true` and provide `OPENAI_API_KEY`.
- `OPENAI_ORGANIZATION` and `OPENAI_PROJECT` are optional.

## Main flow

1. User submits a ticket from `/`.
2. `TicketWorkflowService` runs:
   - category + severity classification
   - field extraction + missing field detection
   - quality scoring
   - routing
   - duplicate detection
3. Ticket is persisted to MySQL and shown in `/tickets/{id}` with full workflow output.
