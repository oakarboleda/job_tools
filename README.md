# Job Scraper

A Python tool that collects software-engineering job postings from many sources, filters them to US-eligible remote and hybrid roles, and appends new postings to a Google Sheet. Each source gets its own tab. Postings already in a tab are skipped, so runs only add net-new jobs.

It works in three stages:

1. **Discover** company job boards from public ATS directories (`discover_ats_slugs.py`).
2. **Check** those boards for matching roles (`check_ats_matches.py`).
3. **Aggregate** postings from API and browser-based job sites (`main.py`).

## Requirements

- Python 3.10+ (the code uses `X | Y` type hints)
- A Google account with access to Google Sheets
- A Google Cloud OAuth client (desktop app) for the Sheets API

Python packages used by the code:

```bash
python -m venv .venv
source .venv/bin/activate
pip install requests beautifulsoup4 playwright python-dotenv gspread
playwright install chromium
```

There is no `requirements.txt` yet. Add one with the packages above if you want a reproducible install.

## Setup

### 1. Google Sheets access

1. In Google Cloud Console, create a project and enable the **Google Sheets API** and **Google Drive API**.
2. Create an OAuth client ID of type **Desktop app** and download the JSON file.
3. Save it as `credentials.json` in the project root. Do not commit this file.
4. On the first run, `gspread` opens a browser window for sign-in and writes `authorized_user.json`. Do not commit this file either.

The script opens or creates a spreadsheet named **Job Board Aggregator**.

`authorized_user.example.json` shows the shape of the credentials file. It is a template only.

### 2. Environment variables

Create a `.env` file in the project root:

```bash
JOBSPIPE_API_KEY=your-key-here   # only needed for the JobsPipe API source
```

`.env` is loaded by `main.py`. It is listed in `.gitignore`.

### 3. Browser sessions (optional)

Some sources need a logged-in browser session. Run this once and sign in to the portals in the window that opens:

```bash
python main.py --login
```

Sessions are saved to `.pw_profile/`, which is git-ignored.

## Usage

### Step 1: Discover ATS boards

```bash
python discover_ats_slugs.py                 # all providers
python discover_ats_slugs.py --ats join      # one provider
python discover_ats_slugs.py --include-global  # keep non-US boards
```

This writes one file per provider to `data/{ats}.json` with the board slug, URL, and count of US-eligible open jobs.

Supported providers: `ashby`, `greenhouse`, `lever`, `smartrecruiters`, `workday`, `bamboohr`, `icims`, `join`, `paylocity`.

- Most providers are found by harvesting job URLs from Common Crawl's CDX index.
- Greenhouse and BambooHR also merge in DeriVerge's public board registries.
- JOIN uses its company sitemap (`https://join.com/companies/sitemap.xml`). Company IDs are cached in `data/join_company_ids.json`, so only new companies need a lookup. JOIN requests share one rate limiter, and the GraphQL endpoint is queried with `publicJobs`.

### Step 2: Check boards for matching roles

```bash
python check_ats_matches.py                  # all providers with data files
python check_ats_matches.py --ats ashby lever
python check_ats_matches.py --no-sheets      # write local files only
python check_ats_matches.py --all-ages       # ignore the recency filter
```

This writes `data/{ats}_matches.json` and, unless `--no-sheets` is set, appends matches to the sheet tab for that provider. `check_ashby_matches.py` is a shortcut for the Ashby provider.

### Step 3: Aggregate job boards

```bash
python main.py                # headless browser
python main.py --headed       # show browser windows
python main.py --login        # sign in to gated portals, then exit
```

`main.py` loads every module in `sources/` that defines `fetch()` and `SOURCE_NAME`. Sources run in three groups:

- **API sources** run first: ATS Direct, Workable, HN Who is Hiring, The Muse, JobsPipe.
- **Public browser sources** run in a clean Playwright context: HiringCafe, Dynamite Jobs, Totaljobs, 4-Day Week Jobs, React Jobs, BeBee US, Forward Deployed Engineer Jobs.
- **Authenticated browser sources** run in the saved profile (`REQUIRES_AUTH = True`): Jobright. Run `--login` first to sign in to Jobright, Wellfound, and HiringCafe.

Results go to the Google Sheet. Rows are deduplicated by job URL and external ID within each tab.

## Filters

Filters live in `sources/ats_direct.py` and `discover_ats_slugs.py`:

- **Role titles**: included when they match software, full-stack, backend, frontend, platform, or systems engineering terms. Titles with intern, QA, sales, support, manager, director, or VP are excluded.
- **Location**: US explicit markers and major US cities are accepted. Non-US countries and cities are rejected. Remote roles with no country are accepted.
- **Work arrangement**: `REMOTE_ONLY = True` keeps only remote roles in ATS Direct.
- **Age**: `MAX_POST_AGE_DAYS = 3` in `sources/ats_direct.py`. Pass `--all-ages` to `check_ats_matches.py` to ignore it.

## Project layout

```text
main.py                  Aggregator entry point; writes to Google Sheets
discover_ats_slugs.py    Finds ATS boards and writes data/{ats}.json
check_ats_matches.py     Scans boards for matching roles
check_ashby_matches.py   Ashby-only wrapper around check_ats_matches.py
sheets_sync.py           Google Sheets reads and appends, with dedupe
models.py                JobPost dataclass, sheet headers, date normalization
browser_base.py          Playwright helper for browser-based sources
sources/                 One module per job source; auto-loaded by main.py
data/                    Generated board lists and matches
```

## Adding a source

Create `sources/your_source.py` with:

```python
from models import JobPost

SOURCE_NAME = "Your Source"      # becomes the sheet tab name
REQUIRES_BROWSER = False         # True to receive a Playwright context
REQUIRES_AUTH = False            # True to run in the logged-in profile

def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    # seen_urls: URLs already in the sheet tab; skip these
    ...
    return [JobPost(source=SOURCE_NAME, title=..., company=..., url=...)]
```

`main.py` picks it up automatically. Errors in one source are logged and do not stop the run.

## Git-ignored files

These contain credentials or generated state and should not be committed:

- `credentials.json`, `authorized_user.json`, `.env`
- `.pw_profile/` (browser session cookies)
- `.venv/`, `__pycache__/`, `.idea/`

`data/` holds generated board lists and matches. It is currently committed to git, so review it before pushing.
