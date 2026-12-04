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

from config_loader import emit_result_json, load_config
from sources.ats_direct import (
    JOIN_FILE,
    JOIN_GRAPHQL_URL,
    JOIN_WORKERS,
    _join_format_location,
    _join_graphql_page,
    _load_join_company_ids,
    _save_join_company_ids,
    harvest_join_sitemap,
    load_icims_sitemap,
    resolve_join_company_id,
    sync_join_company_ids,
)

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
LEGACY_SLUGS_FILE = BASE_DIR / "ats_slugs.json"

COLLINFO_URL = "https://index.commoncrawl.org/collinfo.json"
USER_AGENT = "ATS-Slug-Harvester/1.3 (contact: local-research)"

MAX_CDX_PAGES_PER_PATTERN: int | None = None
CDX_PAGE_DELAY_SECONDS = 0.4
CDX_PAGE_SIZE = 1000
CDX_PAGE_TIMEOUT = 60

# Per-ATS CDX page caps (Greenhouse stays small + recent-only)
ATS_MAX_CDX_PAGES: dict[str, int] = {
    "greenhouse": 5,
}

# Only keep boards that have at least one USA-eligible job posting
USA_ONLY = True

# Retries apply only to per-slug board verification (not CDX page fetches)
SLUG_VERIFY_RETRIES = 3
SLUG_VERIFY_BACKOFF_SECONDS = 1.5

ATS_PATTERNS: dict[str, list[str]] = {
    "ashby": ["jobs.ashbyhq.com/*"],
    "greenhouse": ["boards.greenhouse.io/*", "job-boards.greenhouse.io/*"],
    "lever": ["jobs.lever.co/*", "jobs.eu.lever.co/*"],
    "smartrecruiters": ["jobs.smartrecruiters.com/*", "careers.smartrecruiters.com/*"],
    "workday": ["*.myworkdayjobs.com/*"],
    # /careers/list is often CDX-timeout; broader paths + registry seed fill the gap
    "bamboohr": ["*.bamboohr.com/careers/list", "*.bamboohr.com/careers/*"],
    "icims": [
        "careers-*.icims.com/sitemap.xml",
        "jobs-*.icims.com/sitemap.xml",
        "careers-*.icims.com/*",
        "jobs-*.icims.com/*",
    ],
    "join": ["join.com/companies/*"],
    "paylocity": ["recruiting.paylocity.com/recruiting/jobs/All/*"],
}

NON_US_LOCATION_RE = re.compile(
    r"\b("
    r"canada|toronto|vancouver|montreal|ottawa|calgary|"
    r"united kingdom|uk|england|london|manchester|edinburgh|scotland|ireland|dublin|"
    r"germany|berlin|munich|hamburg|frankfurt|france|paris|lyon|spain|madrid|barcelona|"
    r"netherlands|amsterdam|rotterdam|sweden|stockholm|poland|warsaw|krakow|"
    r"portugal|lisbon|porto|italy|milan|rome|switzerland|zurich|geneva|"
    r"austria|vienna|belgium|brussels|denmark|copenhagen|norway|oslo|finland|helsinki|"
    r"czech|prague|romania|bucharest|ukraine|kyiv|estonia|tallinn|lithuania|vilnius|"
    r"india|bengaluru|bangalore|hyderabad|pune|mumbai|delhi|chennai|gurgaon|noida|"
    r"australia|sydney|melbourne|brisbane|new zealand|auckland|"
    r"singapore|japan|tokyo|south korea|seoul|china|beijing|shanghai|shenzhen|hong kong|taiwan|taipei|"
    r"brazil|sao paulo|são paulo|mexico|mexico city|cdmx|argentina|buenos aires|colombia|bogota|bogotá|chile|santiago|costa rica|"
    r"israel|tel aviv|uae|dubai|abu dhabi|egypt|cairo|south africa|cape town|nigeria|lagos|"
    r"emea|apac|latam|europe|european union|eu only"
    r")\b",
    re.IGNORECASE,
)

US_EXPLICIT_RE = re.compile(
    r"\b(united states|u\.s\.a?\.?|usa|north america|americas|remote\s*[-–—(/]\s*us)\b"
    r"|,\s*(us|usa)\b"
    r"|,\s*(AL|AK|AZ|AR|CA|CO|CT|DE|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY|DC)\b"
    r"|\b(new york|san francisco|seattle|austin|boston|chicago|denver|los angeles|atlanta|"
    r"minneapolis|st\.?\s*paul|portland|miami|dallas|houston|raleigh|durham|"
    r"salt lake city|phoenix|san diego|san jose|palo alto|mountain view|sunnyvale|"
    r"menlo park|bellevue)\b",
    re.IGNORECASE,
)

# Hand-maintained providers: boards live in data/{ats}.json, written by hand.
# They are valid --ats choices (so check_ats_matches.py can scan them) but
# discovery never harvests them and save_boards() never overwrites their file.
MANUAL_ATS: tuple[str, ...] = ("talentbrew",)

ATS_KEYS = tuple(ATS_PATTERNS.keys()) + MANUAL_ATS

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
}

WORKDAY_LOCALE_RE = re.compile(r"^[a-z]{2}(-[A-Za-z]{2,4})?$")
BAMBOOHR_IGNORED_SUBDOMAINS = {
    "www",
    "app",
    "api",
    "help",
    "support",
    "resources",
    "login",
    "newsroom",
    "documentation",
    "partners",
    "partner-portal",
}

# Public DeriVerge board indexes (used when CDX harvest is thin/empty)
DERIVERGE_REGISTRY_URL = "https://deriverge.com/tools/data/ats/{ats}.json"
# ATS keys that should always merge the DeriVerge registry into CDX harvest
REGISTRY_SEEDED_ATS = ("bamboohr", "greenhouse")

# BambooHR locationType: 0=on-site, 1=remote, 2=hybrid (official ATS API)
BAMBOO_LOCATION_TYPE_REMOTE = {"1", "remote"}
BAMBOO_LOCATION_TYPE_HYBRID = {"2", "hybrid"}
BAMBOO_LOCATION_TYPE_ONSITE = {"0", "onsite", "on-site", "on_site"}


@dataclass
class VerifiedBoard:
    ats: str
    slug: str
    board_url: str
    api_url: str
    open_jobs: int
    company_id: int | None = None


def is_us_location(location: str = "", country_code: str = "") -> bool:
    """True when a job location/country looks USA-eligible (not remote-only gated)."""
    loc = (location or "").strip()
    cc = (country_code or "").strip().upper()

    if cc in ("US", "USA", "UNITED STATES", "UNITED STATES OF AMERICA"):
        return True
    if cc and cc not in ("US", "USA", "UNITED STATES", "UNITED STATES OF AMERICA", ""):
        # Explicit non-US country code
        if len(cc) <= 3 or cc.replace(" ", "") in {
            "CA",
            "CAN",
            "GB",
            "UK",
            "DE",
            "FR",
            "IN",
            "AU",
            "NL",
            "IE",
            "ES",
            "IT",
            "BR",
            "MX",
            "JP",
            "SG",
            "SE",
            "PL",
            "PT",
            "IL",
        }:
            return False

    if loc and NON_US_LOCATION_RE.search(loc) and not US_EXPLICIT_RE.search(loc):
        return False
    if loc and US_EXPLICIT_RE.search(loc):
        return True

    # Unqualified remote / empty — treat as possibly US-hirable when USA_ONLY
    # (company boards without country often still hire US). Prefer explicit US.
    if not loc and not cc:
        return False
    if re.search(
        r"\b(remote|distributed|anywhere)\b", loc, re.IGNORECASE
    ) and not NON_US_LOCATION_RE.search(loc):
        return True
    return False


def count_us_jobs(ats: str, jobs: list) -> int:
    """Count jobs on a board that look USA-based."""
    if not jobs:
        return 0
    n = 0
    for j in jobs:
        if not isinstance(j, dict):
            continue
        loc = ""
        country = ""

        if ats == "ashby":
            loc = j.get("location") or ""
            addr = (j.get("address") or {}).get("postalAddress") or {}
            country = addr.get("addressCountry") or ""
            if j.get("isRemote") and not loc and not country:
                # Remote with no country — include (US-hirable remote boards)
                n += 1
                continue
        elif ats == "greenhouse":
            # offices: [{name, location: {name}}] or location.name
            offices = j.get("offices") or []
            parts = []
            for off in offices:
                if not isinstance(off, dict):
                    continue
                parts.append(str(off.get("name") or ""))
                oloc = off.get("location")
                if isinstance(oloc, dict):
                    parts.append(str(oloc.get("name") or ""))
                elif isinstance(oloc, str):
                    parts.append(oloc)
            loc_obj = j.get("location")
            if isinstance(loc_obj, dict):
                parts.append(str(loc_obj.get("name") or ""))
            elif isinstance(loc_obj, str):
                parts.append(loc_obj)
            loc = ", ".join(p for p in parts if p)
        elif ats == "lever":
            # categories.location, country, workplaceType
            cats = j.get("categories") or {}
            loc = cats.get("location") or j.get("location") or ""
            country = j.get("country") or cats.get("commitment") or ""
            # Lever country is often like "US" / "United States"
            if isinstance(country, str) and country.lower() in ("us", "usa", "united states"):
                n += 1
                continue
            country = j.get("country") or ""
        elif ats == "smartrecruiters":
            loc_obj = j.get("location") or {}
            if isinstance(loc_obj, dict):
                country = loc_obj.get("country") or loc_obj.get("countryCode") or ""
                parts = [
                    loc_obj.get("city") or "",
                    loc_obj.get("region") or "",
                    country,
                ]
                loc = ", ".join(p for p in parts if p)
            else:
                loc = str(loc_obj or "")
        elif ats == "bamboohr":
            loc_obj = j.get("location") if isinstance(j.get("location"), dict) else {}
            ats_loc = j.get("atsLocation") if isinstance(j.get("atsLocation"), dict) else {}
            country = (
                loc_obj.get("country")
                or loc_obj.get("addressCountry")
                or ats_loc.get("country")
                or ""
            )
            parts = [
                loc_obj.get("city") or ats_loc.get("city") or "",
                loc_obj.get("state") or ats_loc.get("state") or "",
                country,
            ]
            loc = ", ".join(p for p in parts if p)
            emp = str(j.get("employmentStatusLabel") or "")
            if re.search(r"\b(US|USA|United States)\b", emp, re.IGNORECASE):
                n += 1
                continue
            lt = str(j.get("locationType") or "").strip().lower()
            is_remote = (
                j.get("isRemote") in (True, 1, "1", "true", "True")
                or lt in BAMBOO_LOCATION_TYPE_REMOTE
            )
            if is_remote and not loc and not country:
                # Remote with no country — include (US-hirable remote boards)
                n += 1
                continue
        elif ats == "workday":
            loc = j.get("locationsText") or ""
        elif ats == "join":
            # GraphQL publicJobs shape (preferred)
            if isinstance(j.get("city"), dict) or j.get("workplaceType"):
                loc, country, is_remote = _join_format_location(j)
                if is_remote and not loc and not country:
                    n += 1
                    continue
            else:
                # Legacy __NEXT_DATA__ shape
                loc = j.get("location") or j.get("city") or ""
                workplace = j.get("workplace")
                if not loc and isinstance(workplace, dict):
                    loc = workplace.get("location") or ""
                if isinstance(loc, dict):
                    country = loc.get("country") or loc.get("countryCode") or ""
                    loc = ", ".join(
                        filter(None, [loc.get("city"), loc.get("state"), country])
                    )
        elif ats == "paylocity":
            loc = j.get("LocationName") or j.get("Location") or ""
            country = j.get("Country") or ""
        else:
            loc = str(j.get("location") or j.get("locationsText") or "")

        if is_us_location(str(loc or ""), str(country or "")):
            n += 1
    return n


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


def get_latest_cdx_collection(session: requests.Session) -> dict:
    resp = session.get(COLLINFO_URL, timeout=20)
    resp.raise_for_status()
    collections = resp.json()
    if not collections:
        raise RuntimeError("Common Crawl collinfo.json returned no collections.")
    latest = collections[0]
    print(f"Using Common Crawl index: {latest['id']} ({latest['name']})")
    return latest


def _cdx_from_timestamp(collection: dict) -> str | None:
    """Convert collection 'from' ISO time → CDX from=YYYYMMDDhhmmss (most recent crawl)."""
    raw = (collection.get("from") or "").strip()
    if not raw:
        return None
    try:
        dt = datetime.fromisoformat(raw.replace("Z", "+00:00"))
        return dt.strftime("%Y%m%d%H%M%S")
    except ValueError:
        digits = re.sub(r"\D", "", raw)
        return digits[:14] if len(digits) >= 8 else None


def get_cdx_num_pages(
    session: requests.Session,
    cdx_api: str,
    pattern: str,
    from_ts: str | None = None,
) -> int:
    params = {
        "url": pattern,
        "output": "json",
        "filter": "status:200",
        "showNumPages": "true",
        "pageSize": CDX_PAGE_SIZE,
    }
    if from_ts:
        params["from"] = from_ts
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
    from_ts: str | None = None,
    most_recent: bool = False,
) -> list[str]:
    try:
        total_pages = get_cdx_num_pages(session, cdx_api, pattern, from_ts=from_ts)
    except Exception as e:
        # Common Crawl 504s after the session's retries; skip this pattern
        # instead of aborting the whole harvest (matches per-page handling).
        print(f"  ! Page count failed for {pattern}: {e}")
        return []
    if total_pages == 0:
        print(f"  0 pages found for {pattern}")
        return []

    target_pages = min(total_pages, max_pages) if max_pages is not None else total_pages

    # For "most recent" caps: take the last N pages of the index window
    if most_recent and max_pages is not None and total_pages > target_pages:
        page_start = total_pages - target_pages
    else:
        page_start = 0
    page_numbers = list(range(page_start, page_start + target_pages))

    print(
        f"  {pattern}: {total_pages} CDX pages "
        f"(fetching {target_pages} @ pageSize={CDX_PAGE_SIZE}"
        f"{', most-recent pages' if page_start else ''}"
        f"{', from=' + from_ts if from_ts else ''})"
    )

    # url -> newest timestamp seen (when most_recent)
    best: dict[str, str] = {}
    urls: list[str] = []

    for i, page_num in enumerate(page_numbers):
        params = {
            "url": pattern,
            "output": "json",
            "fl": "url,timestamp" if most_recent else "url",
            "filter": "status:200",
            "page": page_num,
            "pageSize": CDX_PAGE_SIZE,
        }
        if from_ts:
            params["from"] = from_ts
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
                except json.JSONDecodeError:
                    continue
                url = record.get("url")
                if not url:
                    continue
                page_count += 1
                if most_recent:
                    ts = str(record.get("timestamp") or "")
                    prev = best.get(url)
                    if prev is None or ts > prev:
                        best[url] = ts
                else:
                    urls.append(url)

            print(
                f"    Page {page_num + 1}/{total_pages} "
                f"({i + 1}/{target_pages}): +{page_count} URLs"
            )
            if i + 1 < target_pages:
                time.sleep(CDX_PAGE_DELAY_SECONDS)

        except Exception as e:
            # No page-level retries — continue; slug verification retries separately
            print(f"    ! Failed page {page_num + 1}/{total_pages} for {pattern}: {e}")

    if most_recent:
        # Newest timestamps first
        return [u for u, _ in sorted(best.items(), key=lambda kv: kv[1], reverse=True)]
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


def harvest_deriverge_registry(
    session: requests.Session,
    ats: str,
    usa_only: bool = True,
) -> list[str]:
    """
    Seed board tokens from DeriVerge's public ATS index.
    columns: company, key, country, openJobs [, website]
    """
    url = DERIVERGE_REGISTRY_URL.format(ats=ats)
    r = session.get(url, timeout=60)
    r.raise_for_status()
    payload = r.json()
    rows = payload.get("rows") or []
    ignored = BAMBOOHR_IGNORED_SUBDOMAINS if ats == "bamboohr" else set()
    # Greenhouse tokens allow digits / underscores (e.g. 1800contacts, 1stdibscom)
    key_re = re.compile(r"^[a-z0-9][a-z0-9_-]*$", re.IGNORECASE)

    slugs: set[str] = set()
    for row in rows:
        if not isinstance(row, (list, tuple)) or len(row) < 2:
            continue
        key = str(row[1] or "").strip()
        if not key:
            continue
        key_l = key.lower()
        if key_l in ignored or key_l in RESERVED_SLUGS:
            continue
        if not key_re.match(key):
            continue
        country = str(row[2] or "").strip().upper() if len(row) > 2 else ""
        if usa_only and country and country not in ("US", "USA", "UNITED STATES"):
            continue
        # Keep Greenhouse token casing as listed; API is case-insensitive in practice
        # but discovery stores lowercase elsewhere — normalize to lower for consistency.
        slugs.add(key_l)
    return sorted(slugs)


def harvest_bamboohr_registry(
    session: requests.Session,
    usa_only: bool = True,
) -> list[str]:
    """Backward-compatible alias — prefer harvest_deriverge_registry('bamboohr'). """
    return harvest_deriverge_registry(session, "bamboohr", usa_only=usa_only)


def harvest_all_slugs(
    session: requests.Session,
    cdx_api: str,
    max_pages_per_pattern: int | None = None,
    ats_filter: list[str] | None = None,
    from_ts: str | None = None,
    usa_only: bool = True,
) -> dict[str, list[str]]:
    selected = ats_filter or list(ATS_PATTERNS)
    patterns = {ats: list(ATS_PATTERNS[ats]) for ats in selected if ats in ATS_PATTERNS}

    # Skip EU Lever crawl when USA-only
    if usa_only and "lever" in patterns:
        patterns["lever"] = [p for p in patterns["lever"] if "eu.lever" not in p]

    harvested: dict[str, set[str]] = {ats: set() for ats in patterns}

    for ats, url_patterns in patterns.items():
        print(f"\n[Harvesting {ats.upper()}]")

        # JOIN: company directory comes from Join's own sitemap, not CDX
        if ats == "join":
            try:
                slugs = harvest_join_sitemap(session)
                harvested[ats].update(slugs)
                print(f"  Sitemap: {len(slugs)} company slug(s)")
                sync_join_company_ids(session, slugs=slugs, workers=JOIN_WORKERS)
            except Exception as e:
                print(f"  ! JOIN sitemap harvest failed: {e}")
            continue

        ats_cap = ATS_MAX_CDX_PAGES.get(ats)
        if max_pages_per_pattern is not None and ats_cap is not None:
            page_limit: int | None = min(max_pages_per_pattern, ats_cap)
        elif ats_cap is not None:
            page_limit = ats_cap
        else:
            page_limit = max_pages_per_pattern

        most_recent = ats == "greenhouse"
        if page_limit is not None:
            print(
                f"  Cap: {page_limit} CDX page(s)"
                f"{' (most recent)' if most_recent else ''}"
            )

        for pattern in url_patterns:
            urls = query_cdx_all_pages(
                session,
                cdx_api,
                pattern,
                max_pages=page_limit,
                from_ts=from_ts if most_recent else None,
                most_recent=most_recent,
            )
            for u in urls:
                slug = extract_slug_from_url(ats, u)
                if slug:
                    harvested[ats].add(slug)

        # BambooHR / Greenhouse: CDX alone is often empty or severely capped
        if ats in REGISTRY_SEEDED_ATS:
            print(f"  Seeding from public {ats} registry…")
            try:
                seeded = harvest_deriverge_registry(session, ats, usa_only=usa_only)
                before = len(harvested[ats])
                harvested[ats].update(seeded)
                print(
                    f"  Registry: +{len(harvested[ats]) - before} slugs "
                    f"({len(seeded)} candidates, {len(harvested[ats])} total)"
                )
            except Exception as e:
                print(f"  ! Registry seed failed: {e}")

    return {ats: sorted(slugs) for ats, slugs in harvested.items()}


def verify_single_board(
    session: requests.Session,
    ats: str,
    slug: str,
    usa_only: bool = True,
) -> VerifiedBoard | None:
    """Verify one board slug; retries transient errors per slug only."""
    last_error: Exception | None = None
    for attempt in range(1, SLUG_VERIFY_RETRIES + 1):
        try:
            return _verify_single_board_once(session, ats, slug, usa_only=usa_only)
        except Exception as e:
            last_error = e
            if attempt < SLUG_VERIFY_RETRIES:
                wait = SLUG_VERIFY_BACKOFF_SECONDS * attempt
                time.sleep(wait)
    if last_error:
        print(f"    ! Gave up on {ats}/{slug}: {last_error}")
    return None


def _maybe_us_board(
    ats: str,
    slug: str,
    board_url: str,
    api_url: str,
    jobs: list,
    usa_only: bool,
    fallback_total: int | None = None,
    company_id: int | None = None,
) -> VerifiedBoard | None:
    if not jobs and not fallback_total:
        return None
    if not usa_only:
        total = fallback_total if fallback_total is not None else len(jobs)
        if not total:
            return None
        return VerifiedBoard(ats, slug, board_url, api_url, total, company_id=company_id)

    us_count = count_us_jobs(ats, jobs) if jobs else 0
    if us_count <= 0:
        return None
    return VerifiedBoard(ats, slug, board_url, api_url, us_count, company_id=company_id)


def _verify_single_board_once(
    session: requests.Session,
    ats: str,
    slug: str,
    usa_only: bool = True,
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
                return _maybe_us_board(ats, slug, board_url, api_url, jobs, usa_only)

        elif ats == "greenhouse":
            api_url = f"https://boards-api.greenhouse.io/v1/boards/{slug}/jobs"
            board_url = f"https://boards.greenhouse.io/{slug}"
            r = session.get(api_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                jobs = r.json().get("jobs", [])
                return _maybe_us_board(ats, slug, board_url, api_url, jobs, usa_only)

        elif ats == "lever":
            hosts = [("api.lever.co", "jobs.lever.co")]
            if not usa_only:
                hosts.append(("api.eu.lever.co", "jobs.eu.lever.co"))
            for region_host, web_host in hosts:
                api_url = f"https://{region_host}/v0/postings/{slug}?mode=json"
                board_url = f"https://{web_host}/{slug}"
                r = session.get(api_url, timeout=12)
                if r.status_code in (429, 500, 502, 503, 504):
                    r.raise_for_status()
                if r.status_code == 200:
                    jobs = r.json()
                    if isinstance(jobs, list) and jobs:
                        return _maybe_us_board(
                            ats, slug, board_url, api_url, jobs, usa_only
                        )

        elif ats == "smartrecruiters":
            board_url = f"https://jobs.smartrecruiters.com/{slug}"
            if usa_only:
                # Country-filtered total is the strongest USA signal
                api_url = (
                    f"https://api.smartrecruiters.com/v1/companies/{slug}"
                    f"/postings?country=us&limit=100"
                )
                r = session.get(api_url, timeout=12)
                if r.status_code in (429, 500, 502, 503, 504):
                    r.raise_for_status()
                if r.status_code == 200:
                    data = r.json()
                    total = int(data.get("totalFound") or 0)
                    jobs = data.get("content") or []
                    us_count = count_us_jobs(ats, jobs) if jobs else total
                    if us_count > 0 or total > 0:
                        return VerifiedBoard(
                            ats, slug, board_url, api_url, us_count or total
                        )
            else:
                api_url = (
                    f"https://api.smartrecruiters.com/v1/companies/{slug}"
                    f"/postings?limit=1"
                )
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
                json={"limit": 20, "offset": 0},
                timeout=12,
            )
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                data = r.json()
                jobs = data.get("jobPostings") or []
                total = int(data.get("total") or 0)
                if usa_only:
                    us_count = count_us_jobs(ats, jobs)
                    if us_count <= 0:
                        return None
                    return VerifiedBoard(ats, slug, board_url, api_url, us_count)
                if total > 0:
                    return VerifiedBoard(ats, slug, board_url, api_url, total)

        elif ats == "bamboohr":
            api_url = f"https://{slug}.bamboohr.com/careers/list"
            board_url = f"https://{slug}.bamboohr.com/careers"
            r = session.get(
                api_url,
                headers={"Accept": "application/json"},
                timeout=12,
                allow_redirects=False,
            )
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            # Dead/unknown subdomains 302 → www.bamboohr.com (or expired.php)
            if r.status_code == 200 and "json" in r.headers.get("content-type", ""):
                jobs = r.json().get("result", [])
                return _maybe_us_board(ats, slug, board_url, api_url, jobs, usa_only)

        elif ats == "icims":
            # Prefer sitemap.xml (complete job list + lastmod). Location is not in
            # the sitemap, so USA filtering is weak / best-effort from URL slugs.
            host_slug = slug
            if not re.match(r"^(careers|jobs)-", slug, re.IGNORECASE):
                host_slug = f"careers-{slug}"
            board_url = f"https://{host_slug}.icims.com/jobs/search"
            api_url = f"https://{host_slug}.icims.com/sitemap.xml"
            jobs = load_icims_sitemap(session, slug)
            if not jobs:
                return None
            if usa_only:
                # Count jobs whose path slug looks US / remote; if none have a
                # location signal, keep the board when it has open jobs (sitemap
                # limitation — no country field).
                us_ish = 0
                for j in jobs:
                    loc = j.get("location") or ""
                    title = j.get("title") or ""
                    blob = f"{loc} {title}"
                    if NON_US_LOCATION_RE.search(blob) and not US_EXPLICIT_RE.search(blob):
                        continue
                    if (
                        US_EXPLICIT_RE.search(blob)
                        or re.search(r"\b(remote|united states|usa)\b", blob, re.I)
                        or not loc
                    ):
                        us_ish += 1
                if us_ish <= 0:
                    return None
                return VerifiedBoard(ats, host_slug, board_url, api_url, us_ish)
            return VerifiedBoard(ats, host_slug, board_url, api_url, len(jobs))

        elif ats == "join":
            board_url = f"https://join.com/companies/{slug}"
            company_id = resolve_join_company_id(session, slug)
            if not company_id:
                return None
            payload = _join_graphql_page(session, company_id, page=1)
            public_jobs = ((payload.get("data") or {}).get("publicJobs")) or {}
            jobs = public_jobs.get("items") or []
            if not isinstance(jobs, list):
                jobs = []
            return _maybe_us_board(
                ats,
                slug,
                board_url,
                JOIN_GRAPHQL_URL,
                jobs,
                usa_only,
                company_id=company_id,
            )

        elif ats == "paylocity":
            # Paylocity recruiting is predominantly US payroll customers
            board_url = f"https://recruiting.paylocity.com/recruiting/jobs/All/{slug}"
            r = session.get(board_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                match = re.search(r"window\.pageData\s*=\s*(\{.*?\});", r.text, re.DOTALL)
                if match:
                    page_data = json.loads(match.group(1))
                    jobs = page_data.get("Jobs") or []
                    return _maybe_us_board(
                        ats, slug, board_url, board_url, jobs, usa_only
                    )

        elif ats == "workable":
            board_url = f"https://{slug}.workable.com/jobs"
            r = session.get(board_url, timeout=12)
            if r.status_code in (429, 500, 502, 503, 504):
                r.raise_for_status()
            if r.status_code == 200:
                soup = BeautifulSoup(r.text, "html.parser")
                jobs = soup.find_all("div", class_="job-listing")
                return _maybe_us_board(ats, slug, board_url, board_url, jobs, usa_only)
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
    usa_only: bool = True,
) -> list[VerifiedBoard]:
    tasks: list[tuple[str, str]] = []
    for ats, slugs in slugs_by_ats.items():
        subset = slugs[:max_per_ats] if max_per_ats else slugs
        tasks.extend((ats, slug) for slug in subset)

    # JOIN shares one GraphQL rate limit; keep its pool smaller.
    only_join = bool(tasks) and all(ats == "join" for ats, _ in tasks)
    effective_workers = JOIN_WORKERS if only_join else workers

    scope = "USA-only" if usa_only else "global"
    print(
        f"\nVerifying {len(tasks)} candidate boards ({scope}) "
        f"across {effective_workers} threads..."
    )
    verified: list[VerifiedBoard] = []

    with ThreadPoolExecutor(max_workers=effective_workers) as pool:
        futures = {
            pool.submit(verify_single_board, session, ats, slug, usa_only): (ats, slug)
            for ats, slug in tasks
        }
        for future in as_completed(futures):
            result = future.result()
            if result:
                verified.append(result)

    return sorted(verified, key=lambda b: (b.ats, -b.open_jobs, b.slug))


def _board_dict(board: VerifiedBoard) -> dict:
    data = asdict(board)
    if data.get("company_id") is None:
        data.pop("company_id", None)
    return data


def _refresh_join_id_cache_from_boards(boards: list[dict]) -> None:
    """Merge verified JOIN company_ids into JOIN_FILE (keep other cached slugs)."""
    cache = _load_join_company_ids()
    changed = False
    for board in boards:
        if board.get("ats") != "join":
            continue
        slug = board.get("slug")
        company_id = board.get("company_id")
        if isinstance(slug, str) and isinstance(company_id, int) and company_id > 0:
            if cache.get(slug) != company_id:
                cache[slug] = company_id
                changed = True
    if changed or not JOIN_FILE.exists():
        rows = [{"slug": slug, "id": cid} for slug, cid in cache.items()]
        _save_join_company_ids(rows)


def ats_file_path(ats: str) -> Path:
    """One JSON file per ATS: data/{ats}.json"""
    return DATA_DIR / f"{ats}.json"


def load_ats_boards(ats: str) -> list[dict]:
    path = ats_file_path(ats)
    if not path.exists():
        return []
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (json.JSONDecodeError, OSError):
        return []

    if isinstance(data, list):
        return [b for b in data if isinstance(b, dict) and b.get("slug")]
    if isinstance(data, dict):
        boards = data.get("boards")
        if isinstance(boards, list):
            return [b for b in boards if isinstance(b, dict) and b.get("slug")]
    return []


def load_all_boards(ats_filter: list[str] | None = None) -> list[dict]:
    """Load board records from data/{ats}.json files."""
    boards: list[dict] = []
    for ats in ats_filter or list(ATS_KEYS):
        boards.extend(load_ats_boards(ats))
    return boards


def save_boards(
    boards: list[dict],
    ats_filter: list[str] | None = None,
    usa_only: bool = True,
) -> dict[str, int]:
    """
    Write one file per ATS: data/{ats}.json
    When ats_filter is set, only those ATS files are replaced; others are left alone.
    """
    DATA_DIR.mkdir(parents=True, exist_ok=True)
    targets = (set(ats_filter) if ats_filter else set(ATS_KEYS)) - set(MANUAL_ATS)

    by_ats: dict[str, list[dict]] = {ats: [] for ats in targets}
    for board in boards:
        ats = board.get("ats") or ""
        if ats in targets and board.get("slug"):
            by_ats[ats].append(board)

    counts: dict[str, int] = {ats: 0 for ats in ATS_KEYS}
    generated_at = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")

    for ats, ats_boards in by_ats.items():
        ats_boards = sorted(
            ats_boards,
            key=lambda b: (-int(b.get("open_jobs") or 0), b.get("slug") or ""),
        )
        payload = {
            "ats": ats,
            "generated_at_utc": generated_at,
            "usa_only": usa_only,
            "count": len(ats_boards),
            "boards": ats_boards,
        }
        ats_file_path(ats).write_text(
            json.dumps(payload, indent=2) + "\n", encoding="utf-8"
        )
        counts[ats] = len(ats_boards)

    return counts


def consolidate_slug_dirs_into_ats_files() -> int:
    """Collapse legacy data/{ats}/{slug}.json dirs into data/{ats}.json."""
    if not DATA_DIR.exists():
        return 0

    moved = 0
    for ats in ATS_KEYS:
        ats_dir = DATA_DIR / ats
        if not ats_dir.is_dir():
            continue

        boards: list[dict] = []
        for path in ats_dir.glob("*.json"):
            try:
                data = json.loads(path.read_text(encoding="utf-8"))
            except (json.JSONDecodeError, OSError):
                continue
            if isinstance(data, dict) and data.get("slug"):
                data.setdefault("ats", ats)
                boards.append(data)

        if boards:
            save_boards(boards, ats_filter=[ats])
            moved += len(boards)
            print(f"  Consolidated {len(boards)} boards → {ats_file_path(ats).name}")

        # Remove per-slug directory
        for path in ats_dir.glob("*.json"):
            path.unlink(missing_ok=True)
        try:
            ats_dir.rmdir()
        except OSError:
            pass

    return moved


def migrate_legacy_slugs_file() -> int:
    """One-time split of root ats_slugs.json into data/{ats}.json."""
    # Prefer .bak if original already renamed
    sources = [LEGACY_SLUGS_FILE, LEGACY_SLUGS_FILE.with_suffix(".json.bak")]
    source = next((p for p in sources if p.exists()), None)
    if source is None:
        return 0

    # Skip if we already have per-ATS files and no monolithic left to import
    if source.suffix == ".bak" and any(ats_file_path(a).exists() for a in ATS_KEYS):
        return 0
    if source.name.endswith(".bak") and all(
        not (DATA_DIR / a).is_dir() for a in ATS_KEYS
    ):
        # Already consolidated; don't re-import bak unless no ats files exist
        if any(ats_file_path(a).exists() for a in ATS_KEYS):
            return 0

    try:
        payload = json.loads(source.read_text(encoding="utf-8"))
    except (json.JSONDecodeError, OSError):
        return 0

    boards = payload.get("boards") or []
    if not boards:
        return 0

    print(f"Migrating {len(boards)} boards from {source.name} → data/{{ats}}.json")
    save_boards(boards, ats_filter=None)
    if source == LEGACY_SLUGS_FILE:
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
        help="Only consolidate existing slug data into data/{ats}.json, then exit",
    )
    parser.add_argument(
        "--include-global",
        action="store_true",
        help="Disable USA-only filtering (keep non-US boards too)",
    )
    parser.add_argument(
        "--config",
        type=Path,
        default=None,
        help="Optional JSON filter/settings file (used by Laravel PythonRunner)",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=None,
        help="Write discovered boards JSON to a dedicated output file",
    )
    args = parser.parse_args()

    config = load_config(args.config)

    consolidated = consolidate_slug_dirs_into_ats_files()
    migrated = migrate_legacy_slugs_file()
    if args.migrate_only:
        total = len(load_all_boards())
        print(
            f"Done. Consolidated {consolidated} per-slug files, "
            f"migrated {migrated} from legacy. data/ has {total} boards."
        )
        return

    ats_filter = args.ats  # None = all
    max_pages = args.max_pages if args.max_pages is not None else MAX_CDX_PAGES_PER_PATTERN
    cfg_usa_only = config.get("usa_only")
    usa_only = (bool(cfg_usa_only) if cfg_usa_only is not None else USA_ONLY) and not args.include_global
    workers = int(config.get("max_workers") or 20)

    if ats_filter:
        print(f"Discovering only: {', '.join(ats_filter)}")
    else:
        print(f"Discovering all ATS: {', '.join(ATS_KEYS)}")
    print(f"Region filter: {'USA only' if usa_only else 'global (no country filter)'}")

    session = build_session()
    collection = get_latest_cdx_collection(session)
    cdx_api = collection["cdx-api"]
    from_ts = _cdx_from_timestamp(collection)

    raw_slugs = harvest_all_slugs(
        session,
        cdx_api,
        max_pages_per_pattern=max_pages,
        ats_filter=ats_filter,
        from_ts=from_ts,
        usa_only=usa_only,
    )

    print("\nHarvest summary:")
    for ats, slugs in raw_slugs.items():
        print(f"  - {ats}: {len(slugs)} unique board identifiers")

    verified_boards = verify_all_boards(
        session, raw_slugs, max_per_ats=None, workers=workers, usa_only=usa_only
    )
    new_boards = [_board_dict(b) for b in verified_boards]
    _refresh_join_id_cache_from_boards(new_boards)

    if args.output is not None:
        sorted_boards = sorted(
            new_boards,
            key=lambda b: (b.get("ats") or "", -int(b.get("open_jobs") or 0), b.get("slug") or ""),
        )
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(
            json.dumps(
                {
                    "ats": ats_filter[0] if ats_filter and len(ats_filter) == 1 else "multiple",
                    "generated_at_utc": datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S"),
                    "usa_only": usa_only,
                    "count": len(sorted_boards),
                    "boards": sorted_boards,
                },
                indent=2,
            )
            + "\n",
            encoding="utf-8",
        )
        print(f"\nWrote {len(sorted_boards)} boards to {args.output}")
        output_paths = [str(args.output)]
    else:
        counts = save_boards(new_boards, ats_filter=ats_filter, usa_only=usa_only)
        print(f"\nSaved one JSON per ATS under {DATA_DIR}/:")
        output_paths = []
        for ats in ATS_KEYS:
            if ats in MANUAL_ATS or (ats_filter and ats not in ats_filter):
                continue
            print(f"  - {ats_file_path(ats).name}: {counts.get(ats, 0)} boards")
            output_paths.append(str(ats_file_path(ats)))

    emit_result_json(
        {
            "type": "discover_ats",
            "ats": ats_filter or list(ATS_KEYS),
            "items_scanned": sum(len(s) for s in raw_slugs.values()),
            "boards_discovered": len(new_boards),
            "jobs_found": 0,
            "output_paths": output_paths,
            "errors": [],
        }
    )


if __name__ == "__main__":
    main()