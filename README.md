# CareerSift (Laravel + Python Hybrid Architecture)

A full-stack job discovery, aggregation, and application tracking system combining a **Laravel** control plane and web UI (`web/`) with a **Python** CLI scraping engine (`scraper/`) for Common Crawl ATS discovery, ATS API checks, and Playwright browser automation.

## Architecture

- **`web/` (Laravel + Inertia.js + React + TypeScript + Tailwind CSS)**: Owns the relational database (`ats_boards`, `job_postings`, `job_applications`, `scrape_runs`, `scraper_settings`), user authentication, Job Feed, Application Tracker, ATS Boards Directory, Scrape Monitor, Filter Settings, Queue Workers, and Scheduler.
- **`scraper/` (Python CLI Workers)**: Runs `discover_ats_slugs.py`, `check_ats_matches.py`, and `main.py` (17 API & Playwright sources). Laravel invokes these scripts via `App\Services\PythonRunner` (`Illuminate\Support\Facades\Process`) using `--config`, `--input`, and `--output`, then ingests and deduplicates results into the database via SHA-256 `url_hash`.

## Local Setup

### 1. Python Scraper Environment

```bash
python3 -m venv scraper/.venv
source scraper/.venv/bin/activate
pip install -r scraper/requirements.txt
playwright install chromium
```

*(If you already have a `.venv/` in the repo root, `web/config/scraper.php` automatically falls back to it.)*

Optional: sign in to authenticated browser portals (`Jobright`, `Wellfound`, `HiringCafe`):

```bash
python scraper/main.py --login
```

### 2. Laravel Web App

```bash
cd web
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan scraper:import-legacy   # Imports existing scraper/data/*.json boards & matches
npm install && npm run build
```

Seeded accounts:

| Email | Password | Access |
| --- | --- | --- |
| `admin@example.com` | `roswell` | Admin — can open Horizon |
| `test@example.com` | `roswell` | Test user — no Horizon tab/access |
| `demo@example.com` | `roswell` | Regular job seeker — no Horizon |

### 3. Run Locally

In `web/`, start the web server, Vite dev server, and queue workers:

```bash
# Terminal 1: Web server
php artisan serve

# Terminal 2: Queue worker (handles default + browser queues locally)
php artisan queue:work --queue=default,browser --timeout=1800

# Terminal 3 (optional): Scheduler
php artisan schedule:work
```

Open `http://127.0.0.1:8000` and sign in.

### Chrome extension companion

The sibling repo `job-application-tracker` is the CareerSift Chrome companion. **Sign in is the Laravel user**: `/extension/connect` (after web login) issues a Sanctum PAT for that account; the extension calls `/api/v1/*` with that Bearer token. **Google Drive OAuth stays on CareerSift** (`user_google_accounts` for the same Laravel user) and is never sent to the extension. Set `GOOGLE_CLIENT_*` and optional `EXTENSION_ORIGIN` in `web/.env`. Do not run production migrations from the companion integration work.

## Standalone Python CLI Usage

All Python scripts remain usable directly from the terminal:

```bash
# List available source modules
python scraper/main.py --list-sources

# Run a single source into a custom JSON output
python scraper/main.py --source hnhiring --output /tmp/hn.json

# Check ATS boards with custom filter config
python scraper/check_ats_matches.py --ats ashby --limit 10 --config /tmp/cfg.json --output /tmp/out.json

# Discover ATS boards
python scraper/discover_ats_slugs.py --ats greenhouse --max-pages 2 --output /tmp/gh_boards.json

# Watch for a new Common Crawl monthly index (intended for days 1–7)
python scraper/watch_common_crawl_index.py
python scraper/watch_common_crawl_index.py --force
python scraper/watch_common_crawl_index.py --loop --interval-hours 6
```

The Laravel scheduler runs `watch_common_crawl_index.py` daily at 06:00 UTC on the 1st–7th. When a new index id appears in `collinfo.json`, it overwrites the stored older index in `scraper/data/common_crawl_index_state.json`, fails any still-queued discovery runs from the previous index, and dispatches a fresh ATS discovery wave for every non-manual provider.

## Production Deployment (Docker Compose / VPS)

Because Playwright requires Chromium alongside the queue worker, deploy on a VPS or container host using the included `docker-compose.yml` and `docker/Dockerfile`:

```bash
docker compose up -d --build
docker compose exec app php artisan migrate --force
```

Playwright jobs automatically route to the dedicated `browser` queue (`browser-worker` service) with single concurrency to prevent Chromium memory spikes and `.pw_profile/` lock contention.

## Testing

```bash
cd web
php artisan test          # PHP feature and unit tests
npm run typecheck         # TypeScript check for resources/js
```
