import argparse
import json
import re
import time
from concurrent.futures import ThreadPoolExecutor, as_completed
from dataclasses import asdict, dataclass
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import parse_qs, urlparse

import requests
from bs4 import BeautifulSoup
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
LEGACY_SLUGS_FILE = BASE_DIR / "ats_slugs.json"

COLLINFO_URL = "https://index.commoncrawl.org/collinfo.json"
USER_AGENT = "ATS-Slug-Harvester/1.3 (contact: local-research)"

MAX_CDX_PAGES_PER_PATTERN: int | None = None
CDX_PAGE_DELAY_SECONDS = 0.4
CDX_PAGE_SIZE = 1000
CDX_PAGE_TIMEOUT = 60

# Retries apply only to per-slug board verification (not CDX page fetches)
SLUG_VERIFY_RETRIES = 3
SLUG_VERIFY_BACKOFF_SECONDS = 1.5

ATS_PATTERNS: dict[str, list[str]] = {
    "ashby": ["jobs.ashbyhq.com/*"],
    "greenhouse": ["boards.greenhouse.io/*", "job-boards.greenhouse.io/*"],
    "lever": ["jobs.lever.co/*", "jobs.eu.lever.co/*"],
    "smartrecruiters": ["jobs.smartrecruiters.com/*", "careers.smartrecruiters.com/*"],
    "workday": ["*.myworkdayjobs.com/*"],
    "bamboohr": ["*.bamboohr.com/careers/list"],
    "icims": ["careers-*.icims.com/*", "jobs-*.icims.com/*"],
    "join": ["join.com/companies/*"],
    "paylocity": ["recruiting.paylocity.com/recruiting/jobs/All/*"],
}

ATS_KEYS = tuple(ATS_PATTERNS.keys())

RESERVED_SLUGS = {
    "api",
    "embed",
    "favicon.ico",
    "robots.txt",
    "sitemap.xml",
    "static",
    "assets",
    "v1",
    "v0",
    "non-user-graphql",
    "posting-api",
    "login",
    "signup",
    "wday",
    "cxs",
    "job",
    "jobs",
    "all",
    "list",
    "apply",
    "companies",
    "careers",
    "en-us",
    "en-gb",
    "fr-fr",
    "de-de",
    "es-es",
    "pt-br",
    "ja-jp",
}

WORKDAY_LOCALE_RE = re.compile(r"^[a-z]{2}(-[A-Za-z]{2,4})?$")
BAMBOOHR_IGNORED_SUBDOMAINS = {"www", "app", "api", "help", "support", "resources", "login"}


@dataclass
class VerifiedBoard:
    ats: str
    slug: str
    board_url: str
    api_url: str
    open_jobs: int


def build_session() -> requests.Session:
    session = requests.Session()
    session.headers.update({"User-Agent": USER_AGENT})
    retry = Retry(
        total=5,
        backoff_factor=1.5,
        status_forcelist=[429, 500, 502, 503, 504],
        allowed_methods=["GET", "POST"],
        raise_on_status=False,
    )
    adapter = HTTPAdapter(max_retries=retry, pool_connections=32, pool_maxsize=32)
    session.mount("https://", adapter)
    session.mount("http://", adapter)
    return session


def get_latest_cdx_endpoint(session: requests.Session) -> str:
    resp = session.get(COLLINFO_URL, timeout=20)
    resp.raise_for_status()
    collections = resp.json()
    if not collections:
        raise RuntimeError("Common Crawl collinfo.json returned no collections.")
    latest = collections[0]
    print(f"Using Common Crawl index: {latest['id']} ({latest['name']})")
    return latest["cdx-api"]


def get_cdx_num_pages(session: requests.Session, cdx_api: str, pattern: str) -> int:
    params = {
        "url": pattern,
        "output": "json",
        "filter": "status:200",
        "showNumPages": "true",
        "pageSize": CDX_PAGE_SIZE,
    }
    resp = session.get(cdx_api, params=params, timeout=45)
    if resp.status_code == 404:
        return 0
    resp.raise_for_status()

    for line in resp.text.splitlines():
        line = line.strip()
        if not line:
            continue
        try:
            info = json.loads(line)
            if "pages" in info:
                return int(info["pages"])
        except json.JSONDecodeError:
            continue
    return 0


def query_cdx_all_pages(
    session: requests.Session,
    cdx_api: str,
    pattern: str,
    max_pages: int | None = None,
) -> list[str]:
    total_pages = get_cdx_num_pages(session, cdx_api, pattern)
    if total_pages == 0:
        print(f"  0 pages found for {pattern}")
        return []

    target_pages = min(total_pages, max_pages) if max_pages is not None else total_pages
    print(
        f"  {pattern}: {total_pages} CDX pages "
        f"(fetching {target_pages} @ pageSize={CDX_PAGE_SIZE})"
    )

    urls: list[str] = []
    for page_num in range(target_pages):
        params = {
            "url": pattern,
            "output": "json",
            "fl": "url",
            "filter": "status:200",
            "page": page_num,
            "pageSize": CDX_PAGE_SIZE,
        }
        try:
            resp = session.get(cdx_api, params=params, timeout=CDX_PAGE_TIMEOUT)
            if resp.status_code == 404:
                break
            resp.raise_for_status()

            page_count = 0
            for line in resp.text.splitlines():
                line = line.strip()
                if not line:
                    continue
                try:
                    record = json.loads(line)
                    if record.get("url"):
                        urls.append(record["url"])
                        page_count += 1
                except json.JSONDecodeError:
                    continue

            print(f"    Page {page_num + 1}/{target_pages}: +{page_count} URLs")
            if page_num + 1 < target_pages:
                time.sleep(CDX_PAGE_DELAY_SECONDS)

        except Exception as e:
            # No page-level retries — continue; slug verification retries separately
            print(f"    ! Failed page {page_num + 1}/{target_pages} for {pattern}: {e}")

    return urls


def extract_slug_from_url(ats: str, raw_url: str) -> str | None:
    parsed = urlparse(raw_url)
    host = (parsed.hostname or "").lower()
    parts = [p.strip() for p in parsed.path.split("/") if p.strip()]

    # Workday: https://{tenant}.{wdN}.myworkdayjobs.com/[{locale}/]{site_id}/...
    if ats == "workday":
        host_match = re.match(r"^([a-z0-9-]+)\.(wd\d+)\.myworkdayjobs\.com$", host)
        if not host_match or not parts:
            return None
        tenant, wd_instance = host_match.group(1), host_match.group(2)
        idx = 1 if (len(parts) > 1 and WORKDAY_LOCALE_RE.match(parts[0])) else 0
        site_id = parts[idx]
        if site_id.lower() in RESERVED_SLUGS or not re.match(r"^[A-Za-z0-9._-]+$", site_id):
            return None
        return f"{tenant}|{wd_instance}|{site_id}"

    # BambooHR: https://{subdomain}.bamboohr.com/careers/...
    if ats == "bamboohr":
        host_match = re.match(r"^([a-z0-9-]+)\.bamboohr\.com$", host)
        if not host_match:
            return None
        sub = host_match.group(1)
        if sub in BAMBOOHR_IGNORED_SUBDOMAINS:
            return None
        return sub

    # iCIMS: https://{careers-company|jobs-company}.icims.com/...
    if ats == "icims":
        host_match = re.match(r"^((?:careers|jobs)-[a-z0-9-]+)\.icims\.com$", host)
        if not host_match:
            return None
        return host_match.group(1)

    # JOIN: https://join.com/companies/{company_slug}[/{job_slug}]
    if ats == "join":
        if len(parts) >= 2 and parts[0].lower() == "companies":
            slug = parts[1].lower()
            if slug not in RESERVED_SLUGS and re.match(r"^[a-z0-9-]+$", slug):
                return slug
        return None

    # Paylocity: https://recruiting.paylocity.com/recruiting/jobs/All/{company_guid}/...
    #         or https://recruiting.paylocity.com/Recruiting/Jobs/Details/{job_id} (skip individual job IDs without company GUID)
    if ats == "paylocity":
        lower_parts = [p.lower() for p in parts]
        if len(parts) >= 4 and lower_parts[:3] == ["recruiting", "jobs", "all"]:
            company_id = parts[3]
            if re.match(r"^[A-Za-z0-9-]+$", company_id) and company_id.lower() not in RESERVED_SLUGS:
                return company_id
        return None

    if not parts:
        return None

    # Greenhouse embed URLs: /embed/job_board?for=<slug>
    if ats == "greenhouse" and parts[0].lower() == "embed":
        qs = parse_qs(parsed.query)
        token = (qs.get("for") or [None])[0]
        if token and re.match(r"^[A-Za-z0-9._-]+$", token):
            return token.lower()
        return None

    candidate = parts[0]
    if candidate.lower() in RESERVED_SLUGS or not re.match(r"^[A-Za-z0-9._-]+$", candidate):
        return None

    return candidate if ats in ("ashby", "smartrecruiters") else candidate.lower()


def harvest_all_slugs(
    session: requests.Session,
    cdx_api: str,
    max_pages_per_pattern: int | None = None,
    ats_filter: list[str] | None = None,
) -> dict[str, list[str]]:
    selected = ats_filter or list(ATS_PATTERNS)
    patterns = {ats: ATS_PATTERNS[ats] for ats in selected if ats in ATS_PATTERNS}

    harvested: dict[str, set[str]] = {ats: set() for ats in patterns}

    for ats, url_patterns in patterns.items():
        print(f"\n[Harvesting {ats.upper()}]")
        for pattern in url_patterns:
            urls = query_cdx_all_pages(
                session,
                cdx_api,
                pattern,
                max_pages=max_pages_per_pattern,
            )
            for u in urls:
                slug = extract_slug_from_url(ats, u)
                if slug:
                    harvested[ats].add(slug)

    return {ats: sorted(slugs) for ats, slugs in harvested.items()}


def verify_single_board(session: requests.Session, ats: str, slug: str) -> VerifiedBoard | None:
    """Verify one board slug; retries transient errors per slug only."""
    last_error: Exception | None = None
    for attempt in range(1, SLUG_VERIFY_RETRIES + 1):
        try:
            return _verify_single_board_once(session, ats, slug)
        except Exception as e:
            last_error = e
            if attempt < SLUG_VERIFY_RETRIES:
                wait = SLUG_VERIFY_BACKOFF_SECONDS * attempt
                time.sleep(wait)
    if last_error:
        print(f"    ! Gave up on {ats}/{slug}: {last_error}")
    return None


def _verify_single_board_once(
    session: requests.Session, ats: str, slug: str
) -> VerifiedBoard | None:
    try:
        if ats == "ashby":
            api_url = f"https://api.ashbyhq.com/posting-api/job-board/{slug}"
            board_url = f"https://jobs.ashbyhq.com/{slug}"
            r = session.get(api_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                jobs = r.json().get("jobs", [])
                if jobs:
                    return VerifiedBoard(ats, slug, board_url, api_url, len(jobs))

        elif ats == "greenhouse":
            api_url = f"https://boards-api.greenhouse.io/v1/boards/{slug}/jobs"
            board_url = f"https://boards.greenhouse.io/{slug}"
            r = session.get(api_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                jobs = r.json().get("jobs", [])
                if jobs:
                    return VerifiedBoard(ats, slug, board_url, api_url, len(jobs))

        elif ats == "lever":
            for region_host, web_host in [
                ("api.lever.co", "jobs.lever.co"),
                ("api.eu.lever.co", "jobs.eu.lever.co"),
            ]:
                api_url = f"https://{region_host}/v0/postings/{slug}?mode=json"
                board_url = f"https://{web_host}/{slug}"
                r = session.get(api_url, timeout=12)
                if r.status_code in (429, 500, 502, 503, 504):
                    r.raise_for_status()
                if r.status_code == 200:
                    jobs = r.json()
                    if isinstance(jobs, list) and jobs:
                        return VerifiedBoard(ats, slug, board_url, api_url, len(jobs))

        elif ats == "smartrecruiters":
            api_url = f"https://api.smartrecruiters.com/v1/companies/{slug}/postings?limit=1"
            board_url = f"https://jobs.smartrecruiters.com/{slug}"
            r = session.get(api_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                total = r.json().get("totalFound", 0)
                if total and total > 0:
                    return VerifiedBoard(ats, slug, board_url, api_url, int(total))

        elif ats == "workday":
            tenant, wd_instance, site_id = slug.split("|", 2)
            api_url = f"https://{tenant}.{wd_instance}.myworkdayjobs.com/wday/cxs/{tenant}/{site_id}/jobs"
            board_url = f"https://{tenant}.{wd_instance}.myworkdayjobs.com/{site_id}"
            r = session.post(
                api_url,
                headers={"Content-Type": "application/json", "Accept": "application/json"},
                json={"limit": 1, "offset": 0},
                timeout=12,
            )
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                total = r.json().get("total", 0)
                if total and total > 0:
                    return VerifiedBoard(ats, slug, board_url, api_url, int(total))

        elif ats == "bamboohr":
            api_url = f"https://{slug}.bamboohr.com/careers/list"
            board_url = f"https://{slug}.bamboohr.com/careers"
            r = session.get(api_url, headers={"Accept": "application/json"}, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200 and "json" in r.headers.get("content-type", ""):
                jobs = r.json().get("result", [])
                if jobs:
                    return VerifiedBoard(ats, slug, board_url, api_url, len(jobs))

        elif ats == "icims":
            board_url = f"https://{slug}.icims.com/jobs/search"
            api_url = f"https://{slug}.icims.com/jobs/search?ss=1&in_iframe=1"
            r = session.get(api_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                soup = BeautifulSoup(r.text, "html.parser")
                job_links = {
                    a["href"]
                    for a in soup.find_all("a", href=True)
                    if re.search(r"/jobs/\d+/", a["href"])
                }
                if job_links:
                    return VerifiedBoard(ats, slug, board_url, api_url, len(job_links))

        elif ats == "join":
            board_url = f"https://join.com/companies/{slug}"
            r = session.get(board_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                soup = BeautifulSoup(r.text, "html.parser")
                next_script = soup.find("script", id="__NEXT_DATA__")
                if next_script and next_script.string:
                    data = json.loads(next_script.string)
                    page_props = data.get("props", {}).get("pageProps", {})
                    jobs = (
                        page_props.get("jobs")
                        or (page_props.get("company") or {}).get("jobs")
                        or []
                    )
                    if isinstance(jobs, dict):
                        jobs = jobs.get("items") or jobs.get("data") or []
                    if jobs:
                        return VerifiedBoard(ats, slug, board_url, board_url, len(jobs))

        elif ats == "paylocity":
            board_url = f"https://recruiting.paylocity.com/recruiting/jobs/All/{slug}"
            r = session.get(board_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                match = re.search(r"window\.pageData\s*=\s*(\{.*?\});", r.text, re.DOTALL)
                if match:
                    page_data = json.loads(match.group(1))
                    jobs = page_data.get("Jobs") or []
                    if jobs:
                        return VerifiedBoard(ats, slug, board_url, board_url, len(jobs))

    except requests.HTTPError:
        raise  # let per-slug retry handle transient HTTP errors
    except Exception:
        pass
    return None


def verify_all_boards(
    session: requests.Session,
    slugs_by_ats: dict[str, list[str]],
    max_per_ats: int | None = None,
    workers: int = 20,
) -> list[VerifiedBoard]:
    tasks: list[tuple[str, str]] = []
    for ats, slugs in slugs_by_ats.items():
        subset = slugs[:max_per_ats] if max_per_ats else slugs
        tasks.extend((ats, slug) for slug in subset)

    print(f"\nVerifying {len(tasks)} candidate boards across {workers} threads...")
    verified: list[VerifiedBoard] = []

    with ThreadPoolExecutor(max_workers=workers) as pool:
        futures = {
            pool.submit(verify_single_board, session, ats, slug): (ats, slug)
            for ats, slug in tasks
        }
        for future in as_completed(futures):
            result = future.result()
            if result:
                verified.append(result)

    return sorted(verified, key=lambda b: (b.ats, -b.open_jobs, b.slug))


def slug_filename(slug: str) -> str:
    """Filesystem-safe `{slug}.json` (Workday pipes, etc.)."""
    safe = re.sub(r"[^\w.\-]+", "_", slug.strip(), flags=re.UNICODE).strip("._")
    return f"{safe or 'unknown'}.json"


def board_file_path(ats: str, slug: str) -> Path:
    return DATA_DIR / ats / slug_filename(slug)


def load_all_boards(ats_filter: list[str] | None = None) -> list[dict]:
    """Load board records from data/{ats}/{slug}.json."""
    if not DATA_DIR.exists():
        return []

    boards: list[dict] = []
    ats_dirs = (
        [DATA_DIR / a for a in ats_filter]
        if ats_filter
        else [p for p in DATA_DIR.iterdir() if p.is_dir()]
    )
    for ats_dir in ats_dirs:
        if not ats_dir.is_dir():
            continue
        for path in ats_dir.glob("*.json"):
            try:
                data = json.loads(path.read_text(encoding="utf-8"))
            except (json.JSONDecodeError, OSError):
                continue
            if isinstance(data, dict) and data.get("slug"):
                boards.append(data)
    return boards


def clear_ats_dir(ats: str) -> None:
    ats_dir = DATA_DIR / ats
    if not ats_dir.exists():
        return
    for path in ats_dir.glob("*.json"):
        path.unlink(missing_ok=True)


def save_boards(boards: list[dict], ats_filter: list[str] | None = None) -> dict[str, int]:
    """
    Write each board to data/{ats}/{slug}.json.
    When ats_filter is set, only those ATS folders are replaced; others are left alone.
    """
    DATA_DIR.mkdir(parents=True, exist_ok=True)
    targets = set(ats_filter) if ats_filter else set(ATS_KEYS)

    for ats in targets:
        clear_ats_dir(ats)
        (DATA_DIR / ats).mkdir(parents=True, exist_ok=True)

    counts: dict[str, int] = {ats: 0 for ats in ATS_KEYS}
    for board in boards:
        ats = board.get("ats") or ""
        slug = board.get("slug") or ""
        if ats not in targets or not slug:
            continue
        path = board_file_path(ats, slug)
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(json.dumps(board, indent=2) + "\n", encoding="utf-8")
        counts[ats] = counts.get(ats, 0) + 1

    return counts


def migrate_legacy_slugs_file() -> int:
    """One-time split of root ats_slugs.json into data/{ats}/{slug}.json."""
    if not LEGACY_SLUGS_FILE.exists():
        return 0
    try:
        payload = json.loads(LEGACY_SLUGS_FILE.read_text(encoding="utf-8"))
    except (json.JSONDecodeError, OSError):
        return 0

    boards = payload.get("boards") or []
    if not boards:
        return 0

    print(f"Migrating {len(boards)} boards from {LEGACY_SLUGS_FILE.name} → {DATA_DIR}/")
    save_boards(boards, ats_filter=None)
    legacy_bak = LEGACY_SLUGS_FILE.with_suffix(".json.bak")
    LEGACY_SLUGS_FILE.rename(legacy_bak)
    print(f"  Moved legacy file to {legacy_bak.name}")
    return len(boards)


def main():
    parser = argparse.ArgumentParser(
        description="Discover and verify ATS job board slugs via Common Crawl + public APIs"
    )
    parser.add_argument(
        "--ats",
        nargs="+",
        choices=list(ATS_KEYS),
        metavar="ATS",
        help=(
            "Only discover these ATS providers (default: all). "
            f"Choices: {', '.join(ATS_KEYS)}"
        ),
    )
    parser.add_argument(
        "--max-pages",
        type=int,
        default=None,
        help="Cap CDX pages fetched per URL pattern (default: all)",
    )
    parser.add_argument(
        "--migrate-only",
        action="store_true",
        help="Only split existing ats_slugs.json into data/{ats}/{slug}.json, then exit",
    )
    args = parser.parse_args()

    migrated = migrate_legacy_slugs_file()
    if args.migrate_only:
        if not migrated:
            # Still useful if data/ already exists
            existing = load_all_boards()
            print(f"Nothing to migrate. data/ already has {len(existing)} board files.")
        return

    ats_filter = args.ats  # None = all
    max_pages = args.max_pages if args.max_pages is not None else MAX_CDX_PAGES_PER_PATTERN

    if ats_filter:
        print(f"Discovering only: {', '.join(ats_filter)}")
    else:
        print(f"Discovering all ATS: {', '.join(ATS_KEYS)}")

    session = build_session()
    cdx_api = get_latest_cdx_endpoint(session)

    raw_slugs = harvest_all_slugs(
        session,
        cdx_api,
        max_pages_per_pattern=max_pages,
        ats_filter=ats_filter,
    )

    print("\nHarvest summary:")
    for ats, slugs in raw_slugs.items():
        print(f"  - {ats}: {len(slugs)} unique board identifiers")

    verified_boards = verify_all_boards(session, raw_slugs, max_per_ats=None, workers=20)
    new_boards = [asdict(b) for b in verified_boards]

    counts = save_boards(new_boards, ats_filter=ats_filter)
    total_on_disk = len(load_all_boards())

    print(f"\nSaved board files under {DATA_DIR}/ (one {{slug}}.json per board):")
    for ats in ATS_KEYS:
        if ats_filter and ats not in ats_filter:
            continue
        print(f"  - {ats}: {counts.get(ats, 0)} → {DATA_DIR / ats}/")
    print(f"  Total board files on disk: {total_on_disk}")


if __name__ == "__main__":
    main()