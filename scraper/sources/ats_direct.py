import html as html_lib
import json
import re
import threading
import time
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any
from urllib.parse import unquote

import requests
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

from models import JobPost

# iCIMS job URLs in sitemap.xml:
#   https://careers-{slug}.icims.com/jobs/9620/financial-service-representative/job
ICIMS_JOB_URL_RE = re.compile(
    r"^https?://(?P<host>[^/]+)/jobs/(?P<id>\d+)(?:/(?P<path>[^/]+))?/job/?$",
    re.IGNORECASE,
)

# ============================================================
# JOIN (company list from Join's own sitemap)
# ============================================================
#
# Join publishes its company directory:
#   https://join.com/companies/sitemap.xml  (listed in robots.txt)
# so the company list is read fresh on every run, not from a file.
#
# The jobs come from the public GraphQL endpoint that the careers page itself
# calls (query publicJobs). It needs the numeric company id, which only the
# careers page shows (__NEXT_DATA__). The id does not change, so it is kept in
# JOIN_FILE and read again only for companies that are new in the sitemap. A
# failed lookup is not stored and is tried again on the next run. Companies
# that left the sitemap are dropped from it. The company name comes with the
# jobs, so it is always current.
#
# JOIN_FILE is a JSON array with one {"slug", "id"} object per line, sorted by
# slug, so a daily diff shows only the companies that came or went.
#
# The GraphQL endpoint rate-limits all clients together: about 100 requests in
# a burst, then every request is refused for a few seconds; about ten requests
# a second hold. A refusal is an HTTP 200 with a GraphQL error whose
# extensions.code is TOO_MANY_REQUESTS. All join.com requests (sitemap,
# careers pages, GraphQL) go through one shared limiter, and a refusal pauses
# every worker, not only the one that got it.

JOIN_SITEMAP_URL = "https://join.com/companies/sitemap.xml"
JOIN_GRAPHQL_URL = "https://join.com/candidate-api/graphql"
JOIN_WORKERS = 4
JOIN_REQUESTS_PER_SECOND = 10
# Backoff after a refusal: 2, 4, 8, 16, 16 seconds. It outlasts the refusal
# window even when several workers wait on it at once.
JOIN_RETRIES = 5
JOIN_BACKOFF_BASE = 2.0
JOIN_BACKOFF_MAX = 16.0
# The server caps pageSize at 100.
JOIN_PAGE_SIZE = 100
# Safety cap on pagination, whatever pageInfo.pageCount says.
JOIN_MAX_PAGES = 50
JOIN_RATE_LIMIT_CODE = "TOO_MANY_REQUESTS"
JOIN_INTER_PAGE_DELAY = 0.25

JOIN_PUBLIC_JOBS_QUERY = """query PublicJobsList($input: PublicJobsQueryInput!) {
  publicJobs(input: $input) {
    items {
      id
      title
      createdAt
      workplaceType
      remoteType
      remoteRegion { name }
      city { cityName countryName }
      country { name }
      company { name }
    }
    pageInfo { pageCount }
  }
}"""

_JOIN_SLUG_RE = re.compile(r"^https://join\.com/companies/([^/?#]+)/?$")
_JOIN_NEXT_DATA_RE = re.compile(
    r"<script[^>]+__NEXT_DATA__[^>]*>([\s\S]*?)</script>", re.IGNORECASE
)
_JOIN_URLSET_RE = re.compile(r"<urlset\b[^>]*/>|<urlset\b[^>]*>[\s\S]*</urlset\s*>", re.IGNORECASE)
_JOIN_LOC_RE = re.compile(r"<loc>\s*([^<]+?)\s*</loc>", re.IGNORECASE)
_JOIN_RATE_LIMIT_RE = re.compile(r"too many requests", re.IGNORECASE)
_JOIN_WORKPLACE = {"ONSITE": "On-site", "HYBRID": "Hybrid", "REMOTE": "Remote"}

SOURCE_NAME = "ATS Direct (Ashby/GH/Lever/SR/Workday)"
REQUIRES_BROWSER = False

BASE_DIR = Path(__file__).resolve().parent.parent
DATA_DIR = BASE_DIR / "data"
LEGACY_SLUGS_FILE = BASE_DIR / "ats_slugs.json"
JOIN_FILE = DATA_DIR / "join_company_ids.json"

# --- TUNING & FILTERING CONFIGURATION ---
MAX_BOARDS_PER_ATS: int | None = None
MAX_POST_AGE_DAYS = 3
MAX_WORKERS = 20
REMOTE_ONLY = True  # Set True to drop hybrid/on-site roles and keep only Remote roles
USA_ONLY = True     # Set True to drop non-US roles and keep only US-eligible roles

TITLE_INCLUDE_RE = re.compile(
    r"\b(software|full[- ]?stack|back[- ]?end|front[- ]?end|platform|systems|infrastructure|distributed|web|product|staff|principal|founding)\b.*\b(engineer|developer|architect)\b"
    r"|\b(swe|sde)\b",
    re.IGNORECASE,
)
TITLE_EXCLUDE_RE = re.compile(
    r"\b(intern|internship|qa|quality assurance|test engineer|sales engineer|solutions engineer|customer|support|recruiter|manager|director|vp)\b",
    re.IGNORECASE,
)

# Non-US countries, regions, and major tech hubs to exclude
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

# Explicit US country markers, major hubs, and 2-letter state postal codes
US_EXPLICIT_RE = re.compile(
    r"\b(united states|u\.s\.a?\.?|usa|north america|americas|remote\s*[-–—(/]\s*us)\b"
    r"|,\s*(us|usa)\b"
    r"|,\s*(AL|AK|AZ|AR|CA|CO|CT|DE|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY|DC)\b"
    r"|\b(new york|san francisco|seattle|austin|boston|chicago|denver|los angeles|atlanta|minneapolis|st\.?\s*paul|portland|miami|dallas|houston|raleigh|durham|salt lake city|phoenix|san diego|san jose|palo alto|mountain view|sunnyvale|menlo park|bellevue)\b",
    re.IGNORECASE,
)


def _build_session() -> requests.Session:
    session = requests.Session()
    session.headers.update({"User-Agent": "ATS-Direct-Fetcher/1.1"})
    retry = Retry(
        total=3,
        backoff_factor=1.0,
        status_forcelist=[429, 500, 502, 503, 504],
        allowed_methods=["GET", "POST"],
        raise_on_status=False,
    )
    adapter = HTTPAdapter(max_retries=retry, pool_connections=32, pool_maxsize=32)
    session.mount("https://", adapter)
    session.mount("http://", adapter)
    return session


def _matches_role_filter(title: str) -> bool:
    if not title:
        return False
    if TITLE_EXCLUDE_RE.search(title):
        return False
    return bool(TITLE_INCLUDE_RE.search(title))


def _infer_work_mode(location: str, is_remote: bool | None = None) -> str:
    if is_remote is True:
        return "Remote"
    loc_lower = (location or "").lower()
    if "remote" in loc_lower or "distributed" in loc_lower or "anywhere" in loc_lower:
        return "Remote"
    if "hybrid" in loc_lower:
        return "Hybrid"
    return "On-site" if location else ""


def _is_us_eligible(location: str, country_code: str = "", is_remote: bool | None = None) -> bool:
    """Applies REMOTE_ONLY and (when enabled) USA_ONLY location eligibility checks."""
    loc = (location or "").strip()
    cc = (country_code or "").strip().upper()

    work_mode = _infer_work_mode(loc, is_remote)
    if REMOTE_ONLY and work_mode != "Remote":
        return False

    if not USA_ONLY:
        return True

    if cc and cc not in ("US", "USA", "UNITED STATES"):
        return False

    # Reject non-US strings unless the listing explicitly includes a US option (e.g., "Remote - US / Canada")
    if loc and NON_US_LOCATION_RE.search(loc) and not US_EXPLICIT_RE.search(loc):
        return False

    if cc in ("US", "USA", "UNITED STATES"):
        return True
    if US_EXPLICIT_RE.search(loc):
        return True

    # Remote / Distributed with no non-US markers (already cleared NON_US_LOCATION_RE above).
    # Greenhouse often uses bare "Distributed" / "Hybrid; Distributed" with no country.
    if work_mode == "Remote":
        return True

    return False


def _is_recent(raw_ts: Any, cutoff: datetime) -> bool:
    if not raw_ts:
        return True

    if isinstance(raw_ts, (int, float)):
        ts_sec = raw_ts / 1000.0 if raw_ts > 1e11 else float(raw_ts)
        dt = datetime.fromtimestamp(ts_sec, tz=timezone.utc)
        return dt >= cutoff

    text = str(raw_ts).strip()
    lower = text.lower()

    if "today" in lower or "just posted" in lower or "yesterday" in lower:
        return True
    days_match = re.search(r"(\d+)\+?\s+day", lower)
    if days_match:
        return int(days_match.group(1)) <= MAX_POST_AGE_DAYS

    try:
        normalized = text.replace("Z", "+00:00")
        dt = datetime.fromisoformat(normalized)
        if dt.tzinfo is None:
            dt = dt.replace(tzinfo=timezone.utc)
        return dt >= cutoff
    except ValueError:
        return True


def _format_iso(raw_ts: Any) -> str:
    if isinstance(raw_ts, (int, float)):
        ts_sec = raw_ts / 1000.0 if raw_ts > 1e11 else float(raw_ts)
        return datetime.fromtimestamp(ts_sec, tz=timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
    return str(raw_ts or "")


# --- PER-ATS FETCHERS ---

def _fetch_ashby_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    slug = board["slug"]
    r = session.get(f"https://api.ashbyhq.com/posting-api/job-board/{slug}", timeout=15)
    if r.status_code != 200:
        return []

    posts: list[JobPost] = []
    for j in r.json().get("jobs", []):
        url = j.get("jobUrl") or ""
        title = j.get("title") or ""
        published = j.get("publishedAt") or ""
        location = j.get("location") or ""
        is_remote = j.get("isRemote")
        addr = (j.get("address") or {}).get("postalAddress") or {}
        country = addr.get("addressCountry") or ""

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(published, cutoff)
            or not _is_us_eligible(location, country_code=country, is_remote=is_remote)
        ):
            continue

        comp = (j.get("compensation") or {}).get("compensationTierSummary", "")
        posts.append(
            JobPost(
                source="Ashby Direct",
                external_id=f"ashby:{j.get('id', '')}",
                title=title,
                company=slug,
                url=url,
                location=location,
                work_arrangement=_infer_work_mode(location, is_remote),
                employment_type=j.get("employmentType") or "",
                posted_at=_format_iso(published),
                compensation=comp,
                tags=j.get("department") or "",
                description=j.get("descriptionPlain") or j.get("descriptionHtml") or "",
            )
        )
    return posts


def _fetch_greenhouse_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    """Fetch all jobs for a Greenhouse board token via the public boards API."""
    slug = board["slug"]
    # content=true includes HTML description; list fields work without it too
    api_url = board.get("api_url") or f"https://boards-api.greenhouse.io/v1/boards/{slug}/jobs"
    if "content=" not in api_url:
        sep = "&" if "?" in api_url else "?"
        api_url = f"{api_url}{sep}content=true"

    r = session.get(api_url, timeout=30)
    if r.status_code != 200:
        return []

    posts: list[JobPost] = []
    for j in r.json().get("jobs", []):
        url = j.get("absolute_url") or ""
        title = j.get("title") or ""
        updated = j.get("updated_at") or ""
        loc_obj = j.get("location") or {}
        location = loc_obj.get("name", "") if isinstance(loc_obj, dict) else str(loc_obj)
        is_remote = bool(
            re.search(r"\b(remote|distributed|anywhere)\b", location, re.IGNORECASE)
        ) or None

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(updated, cutoff)
            or not _is_us_eligible(location, is_remote=is_remote)
        ):
            continue

        depts = [d.get("name", "") for d in (j.get("departments") or []) if isinstance(d, dict)]
        posts.append(
            JobPost(
                source="Greenhouse Direct",
                external_id=f"gh:{j.get('id', '')}",
                title=title,
                company=slug,
                url=url,
                location=location,
                work_arrangement=_infer_work_mode(location, is_remote),
                posted_at=_format_iso(updated),
                tags=", ".join(filter(None, depts)),
                description=j.get("content") or "",
            )
        )
    return posts


def _fetch_lever_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    slug = board["slug"]
    api_url = board.get("api_url") or f"https://api.lever.co/v0/postings/{slug}?mode=json"
    if "api.eu.lever.co" in api_url:
        return []  # Skip EU-hosted Lever boards

    r = session.get(api_url, timeout=15)
    if r.status_code != 200:
        return []

    items = r.json()
    if not isinstance(items, list):
        return []

    posts: list[JobPost] = []
    for j in items:
        url = j.get("hostedUrl") or ""
        title = j.get("text") or ""
        created = j.get("createdAt")
        cats = j.get("categories") or {}
        location = cats.get("location") or ""
        country = j.get("country") or ""
        workplace = j.get("workplaceType") or ""
        is_remote = workplace.lower() == "remote"

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(created, cutoff)
            or not _is_us_eligible(location, country_code=country, is_remote=is_remote)
        ):
            continue

        sal = j.get("salaryRange") or {}
        comp = ""
        if isinstance(sal, dict) and (sal.get("min") or sal.get("max")):
            comp = f"{sal.get('currency', '')} {sal.get('min', '')}-{sal.get('max', '')} {sal.get('interval', '')}".strip()

        posts.append(
            JobPost(
                source="Lever Direct",
                external_id=f"lever:{j.get('id', '')}",
                title=title,
                company=slug,
                url=url,
                location=location,
                work_arrangement=workplace.capitalize() if workplace else _infer_work_mode(location, is_remote),
                employment_type=cats.get("commitment") or "",
                posted_at=_format_iso(created),
                compensation=comp,
                tags=", ".join(filter(None, [cats.get("team", ""), cats.get("department", "")])),
                description=j.get("descriptionPlain") or j.get("description") or "",
            )
        )
    return posts


def _fetch_smartrecruiters_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    slug = board["slug"]
    r = session.get(
        f"https://api.smartrecruiters.com/v1/companies/{slug}/postings",
        params={"limit": 50, "q": "software engineer", "country": "us"},
        timeout=15,
    )
    if r.status_code != 200:
        return []

    posts: list[JobPost] = []
    for j in r.json().get("content", []):
        job_id = str(j.get("id") or "")
        url = f"https://jobs.smartrecruiters.com/{slug}/{job_id}" if job_id else ""
        title = j.get("name") or ""
        released = j.get("releasedDate") or ""
        loc = j.get("location") or {}
        country = loc.get("country") or ""
        is_remote = loc.get("remote")
        location = ", ".join(filter(None, [loc.get("city", ""), loc.get("region", ""), country]))

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(released, cutoff)
            or not _is_us_eligible(location, country_code=country, is_remote=is_remote)
        ):
            continue

        company_name = (j.get("company") or {}).get("name") or slug
        exp_level = (j.get("experienceLevel") or {}).get("label") or ""
        emp_type = (j.get("typeOfEmployment") or {}).get("label") or ""

        posts.append(
            JobPost(
                source="SmartRecruiters Direct",
                external_id=f"sr:{job_id}",
                title=title,
                company=company_name,
                url=url,
                location=location,
                work_arrangement=_infer_work_mode(location, is_remote),
                seniority=exp_level,
                employment_type=emp_type,
                posted_at=_format_iso(released),
                tags=(j.get("department") or {}).get("label") or "",
            )
        )
    return posts


def _bamboo_location_fields(job: dict) -> tuple[str, str, bool | None]:
    """
    Parse BambooHR list/detail location fields.
    locationType: 0=on-site, 1=remote, 2=hybrid (official BambooHR ATS API).
    isRemote is almost always null on public boards — do not trust it alone.
    """
    loc_obj = job.get("location") if isinstance(job.get("location"), dict) else {}
    ats_loc = job.get("atsLocation") if isinstance(job.get("atsLocation"), dict) else {}
    country = (
        loc_obj.get("country")
        or loc_obj.get("addressCountry")
        or ats_loc.get("country")
        or ""
    )
    location = ", ".join(
        filter(
            None,
            [
                loc_obj.get("city") or ats_loc.get("city") or "",
                loc_obj.get("state") or ats_loc.get("state") or "",
                country,
            ],
        )
    )

    lt = str(job.get("locationType") or "").strip().lower()
    raw_remote = job.get("isRemote")
    is_remote: bool | None
    if raw_remote in (True, 1, "1", "true", "True"):
        is_remote = True
    elif raw_remote in (False, 0, "0", "false", "False"):
        is_remote = False
    elif lt in {"1", "remote"}:
        is_remote = True
    elif lt in {"2", "hybrid"}:
        is_remote = False
        if location and "hybrid" not in location.lower():
            location = f"{location} (Hybrid)"
        elif not location:
            location = "Hybrid"
    elif lt in {"0", "onsite", "on-site", "on_site"}:
        is_remote = False
    else:
        is_remote = None

    if is_remote and not location:
        location = "Remote"

    # "US Employee" etc. — treat as US when country/location are blank
    emp = str(job.get("employmentStatusLabel") or "")
    if not country and re.search(r"\b(US|USA|United States)\b", emp, re.IGNORECASE):
        country = "US"

    return location, str(country or ""), is_remote


def _fetch_bamboohr_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    slug = board["slug"]
    r = session.get(
        f"https://{slug}.bamboohr.com/careers/list",
        headers={"Accept": "application/json"},
        timeout=15,
        allow_redirects=False,
    )
    if r.status_code != 200 or "json" not in r.headers.get("content-type", ""):
        return []

    posts: list[JobPost] = []
    for j in r.json().get("result", []):
        job_id = str(j.get("id") or "")
        url = f"https://{slug}.bamboohr.com/careers/{job_id}" if job_id else ""
        title = j.get("jobOpeningName") or ""
        location, country, is_remote = _bamboo_location_fields(j)

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_us_eligible(location, country_code=country, is_remote=is_remote)
        ):
            continue

        work_mode = _infer_work_mode(location, is_remote)
        if str(j.get("locationType") or "").strip() in {"2", "hybrid"} and work_mode != "Remote":
            work_mode = "Hybrid"

        posts.append(
            JobPost(
                source="BambooHR Direct",
                external_id=f"bamboohr:{slug}:{job_id}",
                title=title,
                company=slug,
                url=url,
                location=location or ("Remote" if is_remote else ""),
                work_arrangement=work_mode,
                employment_type=j.get("employmentStatusLabel") or "",
                tags=j.get("departmentLabel") or "",
            )
        )
    return posts


def _icims_title_from_path(path_slug: str) -> str:
    text = unquote(path_slug or "")
    text = text.replace("---", " - ").replace("--", " - ").replace("-", " ")
    return re.sub(r"\s+", " ", text).strip()


def _icims_location_from_path(path_slug: str) -> str:
    """Best-effort location from URL slug; sitemap has no dedicated location field."""
    text = unquote(path_slug or "")
    for inner in reversed(re.findall(r"\(([^)]+)\)", text)):
        cand = re.sub(r"\s+", " ", inner.replace("-", " ")).strip()
        if not cand:
            continue
        if "," in cand or re.search(r"\b[A-Za-z]{2}\b", cand) or re.search(
            r"\bremote\b", cand, re.IGNORECASE
        ):
            # Prefer parentheticals that look like places, not "(flat rate)"
            if re.search(r"\b(flat\s*rate|hourly|prn|full\s*time|part\s*time)\b", cand, re.I):
                continue
            return cand
    if re.search(r"(^|[-_/])remote([-_/]|$)", text, re.IGNORECASE):
        return "Remote"
    return ""


def parse_icims_sitemap(xml_text: str) -> list[dict[str, str]]:
    """
    Parse iCIMS sitemap.xml into job dicts: id, title, url, lastmod, location.
    Title comes from the URL path; location is only present when encoded in the slug.
    """
    jobs: list[dict[str, str]] = []
    seen: set[str] = set()
    # Pair <loc> with optional following <lastmod> inside the same <url> block
    for block in re.findall(r"<url>(.*?)</url>", xml_text, flags=re.IGNORECASE | re.DOTALL):
        loc_m = re.search(r"<loc>\s*([^<]+?)\s*</loc>", block, flags=re.IGNORECASE)
        if not loc_m:
            continue
        url = loc_m.group(1).strip()
        m = ICIMS_JOB_URL_RE.match(url)
        if not m:
            continue
        job_id = m.group("id")
        if job_id in seen:
            continue
        seen.add(job_id)
        path_slug = m.group("path") or ""
        lastmod_m = re.search(r"<lastmod>\s*([^<]+?)\s*</lastmod>", block, flags=re.IGNORECASE)
        jobs.append(
            {
                "id": job_id,
                "title": _icims_title_from_path(path_slug) or f"Job {job_id}",
                "url": url.split("?")[0],
                "lastmod": (lastmod_m.group(1).strip() if lastmod_m else ""),
                "location": _icims_location_from_path(path_slug),
            }
        )
    return jobs


def load_icims_sitemap(session: requests.Session, slug: str) -> list[dict[str, str]]:
    """
    Fetch https://{slug}.icims.com/sitemap.xml (slug is usually careers-acme or jobs-acme).
    If slug has no careers-/jobs- prefix, try careers-{slug} then jobs-{slug}.
    """
    candidates = [slug]
    if not re.match(r"^(careers|jobs)-", slug, re.IGNORECASE):
        candidates = [f"careers-{slug}", f"jobs-{slug}", slug]

    for host_slug in candidates:
        sitemap_url = f"https://{host_slug}.icims.com/sitemap.xml"
        try:
            r = session.get(sitemap_url, timeout=20, allow_redirects=True)
        except requests.RequestException:
            continue
        if r.status_code != 200:
            continue
        ct = (r.headers.get("content-type") or "").lower()
        body = r.text or ""
        if "xml" not in ct and "<urlset" not in body[:1000] and "<sitemapindex" not in body[:1000]:
            continue
        # Nested sitemap index — follow child sitemaps once
        if "<sitemapindex" in body[:2000].lower():
            child_jobs: list[dict[str, str]] = []
            for child in re.findall(r"<loc>\s*([^<]+?)\s*</loc>", body, flags=re.I):
                child = child.strip()
                if not child:
                    continue
                try:
                    cr = session.get(child, timeout=20)
                except requests.RequestException:
                    continue
                if cr.status_code == 200:
                    child_jobs.extend(parse_icims_sitemap(cr.text))
            return child_jobs
        return parse_icims_sitemap(body)
    return []


def _fetch_icims_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    """
    https://{slug}.icims.com/sitemap.xml

    Sitemap contains job URLs like:
        https://careers-{company}.icims.com/jobs/9620/financial-service-representative/job

    Title extracted from URL path. Location is only available when encoded in the
    path slug; per-job HTML fetches are skipped for now (too many requests).
    """
    slug = board["slug"]
    company_name = re.sub(r"^(careers|jobs)-", "", slug, flags=re.IGNORECASE)
    posts: list[JobPost] = []

    for job in load_icims_sitemap(session, slug):
        url = job["url"]
        title = job["title"]
        location = job["location"]
        published = job["lastmod"]
        is_remote = bool(re.search(r"\bremote\b", f"{title} {location}", re.IGNORECASE)) or None

        if not url or url in seen_urls or not _matches_role_filter(title):
            continue
        if not _is_recent(published, cutoff):
            continue
        # Sitemap usually has no location — only enforce geo/remote when we have a signal
        if (location or is_remote) and not _is_us_eligible(
            location, is_remote=True if is_remote else None
        ):
            continue

        posts.append(
            JobPost(
                source="iCIMS Direct",
                external_id=f"icims:{slug}:{job['id']}",
                title=title,
                company=company_name,
                url=url,
                location=location,
                work_arrangement=_infer_work_mode(location, True if is_remote else None),
                posted_at=_format_iso(published),
            )
        )
    return posts


class _JoinRateLimiter:
    """Thread-safe spacing (~JOIN_REQUESTS_PER_SECOND) plus a shared cooldown."""

    def __init__(self, requests_per_second: float = JOIN_REQUESTS_PER_SECOND) -> None:
        self._lock = threading.Lock()
        self._min_interval = 1.0 / max(requests_per_second, 0.1)
        self._next_ok = 0.0
        self._cooldown_until = 0.0

    def wait(self) -> None:
        with self._lock:
            now = time.monotonic()
            target = max(now, self._next_ok, self._cooldown_until)
            delay = target - now
            self._next_ok = target + self._min_interval
        if delay > 0:
            time.sleep(delay)

    def cooldown(self, seconds: float) -> None:
        with self._lock:
            self._cooldown_until = max(self._cooldown_until, time.monotonic() + seconds)


_JOIN_LIMITER = _JoinRateLimiter()


def _join_request(
    session: requests.Session,
    method: str,
    url: str,
    **kwargs: Any,
) -> requests.Response:
    """All join.com HTTP goes through the shared limiter."""
    _JOIN_LIMITER.wait()
    return session.request(method, url, timeout=kwargs.pop("timeout", 30), **kwargs)


def _join_is_rate_limited(payload: dict | None) -> bool:
    if not isinstance(payload, dict):
        return False
    errors = payload.get("errors")
    if not isinstance(errors, list) or not errors:
        return False
    err = errors[0] if isinstance(errors[0], dict) else {}
    code = (err.get("extensions") or {}).get("code") if isinstance(err.get("extensions"), dict) else None
    message = str(err.get("message") or "")
    return code == JOIN_RATE_LIMIT_CODE or bool(_JOIN_RATE_LIMIT_RE.search(message))


def _join_backoff_seconds(attempt: int) -> float:
    # attempt is 1-based: 2, 4, 8, 16, 16
    return min(JOIN_BACKOFF_BASE * (2 ** (attempt - 1)), JOIN_BACKOFF_MAX)


def parse_join_sitemap(xml: str) -> list[str]:
    """Company slugs from join.com's company sitemap, document order, each once."""
    if not isinstance(xml, str) or not _JOIN_URLSET_RE.search(xml):
        raise ValueError("join: company sitemap has no complete <urlset> element")

    slugs: list[str] = []
    seen: set[str] = set()
    locs = 0
    for match in _JOIN_LOC_RE.finditer(xml):
        locs += 1
        loc = html_lib.unescape(match.group(1).strip())
        slug_m = _JOIN_SLUG_RE.match(loc)
        if not slug_m:
            continue
        slug = slug_m.group(1)
        if slug in seen:
            continue
        seen.add(slug)
        slugs.append(slug)

    url_count = len(re.findall(r"<url\b", xml, flags=re.IGNORECASE))
    if (url_count > 0 or locs > 0) and not slugs:
        raise ValueError(
            f"join: company sitemap has {url_count} <url> and {locs} <loc> "
            "entries but no company page among them"
        )
    return slugs


def harvest_join_sitemap(session: requests.Session) -> list[str]:
    r = _join_request(session, "GET", JOIN_SITEMAP_URL)
    r.raise_for_status()
    return parse_join_sitemap(r.text)


def _join_company_id_from_html(page_html: str) -> int | None:
    """Numeric company id from careers-page __NEXT_DATA__ (pageData or initialState)."""
    match = _JOIN_NEXT_DATA_RE.search(page_html or "")
    if not match:
        return None
    try:
        next_data = json.loads(match.group(1))
    except json.JSONDecodeError:
        return None

    page_props = (next_data.get("props") or {}).get("pageProps") or {}
    blob = page_props.get("pageData") or page_props.get("initialState") or page_props
    company = blob.get("company") if isinstance(blob, dict) else None
    if not isinstance(company, dict):
        company = page_props.get("company") if isinstance(page_props.get("company"), dict) else None
    if not isinstance(company, dict):
        return None
    company_id = company.get("id")
    if isinstance(company_id, int) and company_id > 0:
        return company_id
    if isinstance(company_id, str) and company_id.isdigit():
        return int(company_id)
    return None


def _load_join_company_ids() -> dict[str, int]:
    if not JOIN_FILE.exists():
        return {}
    try:
        data = json.loads(JOIN_FILE.read_text(encoding="utf-8"))
    except (json.JSONDecodeError, OSError):
        return {}
    out: dict[str, int] = {}
    if isinstance(data, list):
        for row in data:
            if not isinstance(row, dict):
                continue
            slug = row.get("slug")
            company_id = row.get("id")
            if isinstance(slug, str) and slug and isinstance(company_id, int) and company_id > 0:
                out[slug] = company_id
    elif isinstance(data, dict):
        for slug, company_id in data.items():
            if isinstance(slug, str) and isinstance(company_id, int) and company_id > 0:
                out[slug] = company_id
    return out


def _save_join_company_ids(rows: list[dict[str, Any]]) -> None:
    """Write JSON array sorted by slug, one object per line for clean diffs."""
    cleaned = sorted(
        (
            {"slug": r["slug"], "id": int(r["id"])}
            for r in rows
            if isinstance(r, dict) and r.get("slug") and int(r.get("id") or 0) > 0
        ),
        key=lambda r: r["slug"],
    )
    JOIN_FILE.parent.mkdir(parents=True, exist_ok=True)
    if not cleaned:
        JOIN_FILE.write_text("[]\n", encoding="utf-8")
        return
    body = ",\n".join(json.dumps(row, separators=(",", ": ")) for row in cleaned)
    JOIN_FILE.write_text("[\n" + body + "\n]\n", encoding="utf-8")


def resolve_join_company_id(
    session: requests.Session,
    slug: str,
    cache: dict[str, int] | None = None,
) -> int | None:
    """Return cached id or look up careers __NEXT_DATA__. Failed lookups are not stored."""
    if cache is not None and slug in cache:
        return cache[slug]
    known = cache if cache is not None else _load_join_company_ids()
    if slug in known:
        return known[slug]

    r = _join_request(session, "GET", f"https://join.com/companies/{slug}", allow_redirects=False)
    if r.status_code in (404, 410):
        return None
    if r.status_code in (301, 302, 303, 307, 308):
        return None
    if r.status_code != 200:
        return None
    company_id = _join_company_id_from_html(r.text)
    if company_id and cache is not None:
        cache[slug] = company_id
    return company_id


def sync_join_company_ids(
    session: requests.Session,
    slugs: list[str] | None = None,
    workers: int = JOIN_WORKERS,
) -> list[dict[str, int]]:
    """
    Refresh JOIN_FILE from the sitemap: resolve missing ids, drop departed slugs.
    Failed lookups are omitted and retried on a later run.
    """
    sitemap_slugs = slugs if slugs is not None else harvest_join_sitemap(session)
    cache = _load_join_company_ids()
    sitemap_set = set(sitemap_slugs)

    # Drop companies that left the sitemap
    cache = {slug: cid for slug, cid in cache.items() if slug in sitemap_set}

    missing = [slug for slug in sitemap_slugs if slug not in cache]
    if missing:
        print(f"  JOIN: resolving company ids for {len(missing)} new slug(s)...")
        with ThreadPoolExecutor(max_workers=workers) as pool:
            futures = {
                pool.submit(resolve_join_company_id, session, slug, cache): slug
                for slug in missing
            }
            for future in as_completed(futures):
                slug = futures[future]
                try:
                    company_id = future.result()
                except Exception:
                    continue
                if company_id:
                    cache[slug] = company_id

    rows = [{"slug": slug, "id": cache[slug]} for slug in sitemap_slugs if slug in cache]
    _save_join_company_ids(rows)
    print(f"  JOIN: id cache has {len(rows)} companies ({JOIN_FILE.name})")
    return rows


def _join_format_location(job: dict) -> tuple[str, str, bool]:
    """
    Return (location_text, country_for_filter, is_remote).
    Remote postings use region/country/worldwide; city is the company default and omitted.
    """
    city_obj = job.get("city") if isinstance(job.get("city"), dict) else {}
    country_obj = job.get("country") if isinstance(job.get("country"), dict) else {}
    city = str(city_obj.get("cityName") or "").strip()
    country = (
        str(country_obj.get("name") or "").strip()
        or str(city_obj.get("countryName") or "").strip()
    )
    workplace = str(job.get("workplaceType") or "").upper()
    remote_type = str(job.get("remoteType") or "").upper()
    region_obj = job.get("remoteRegion") if isinstance(job.get("remoteRegion"), dict) else {}
    region = str(region_obj.get("name") or "").strip()

    if workplace == "REMOTE":
        # Company city/country on remote ads is HQ, not a hiring restriction.
        if remote_type == "ANYWHERE":
            return "Remote (worldwide)", "", True
        if remote_type == "REGION":
            location = f"Remote ({region})" if region else "Remote"
            return location, "", True
        # remoteType COUNTRY (or unset): scope is the country field
        location = f"Remote ({country})" if country else "Remote"
        return location, country, True

    place = ", ".join(p for p in (city, country) if p)
    if workplace == "HYBRID":
        location = f"{place} (hybrid)" if place else "Hybrid"
        return location, country, False
    return place, country, False


def _join_graphql_page(
    session: requests.Session,
    company_id: int,
    page: int,
    page_size: int = JOIN_PAGE_SIZE,
) -> dict:
    """POST one publicJobs page; retries shared TOO_MANY_REQUESTS with global cooldown."""
    body = {
        "operationName": "PublicJobsList",
        "query": JOIN_PUBLIC_JOBS_QUERY,
        "variables": {
            "input": {
                "companyId": company_id,
                "paginationPage": {"page": page, "pageSize": page_size},
                "filters": {},
            }
        },
    }
    last_error: Exception | None = None
    for attempt in range(1, JOIN_RETRIES + 1):
        r = _join_request(
            session,
            "POST",
            JOIN_GRAPHQL_URL,
            headers={"Content-Type": "application/json"},
            json=body,
            allow_redirects=False,
        )
        if r.status_code != 200:
            last_error = requests.HTTPError(f"join: GraphQL HTTP {r.status_code}", response=r)
            if attempt < JOIN_RETRIES and r.status_code in (429, 500, 502, 503, 504):
                wait = _join_backoff_seconds(attempt)
                _JOIN_LIMITER.cooldown(wait)
                time.sleep(wait)
                continue
            raise last_error

        try:
            payload = r.json()
        except ValueError as e:
            raise ValueError("join: GraphQL response is not JSON") from e

        if _join_is_rate_limited(payload):
            wait = _join_backoff_seconds(attempt)
            _JOIN_LIMITER.cooldown(wait)
            if attempt < JOIN_RETRIES:
                time.sleep(wait)
                continue
            raise RuntimeError("join: TOO_MANY_REQUESTS after retries")

        if isinstance(payload.get("errors"), list) and payload["errors"]:
            msg = payload["errors"][0].get("message") if isinstance(payload["errors"][0], dict) else "unknown"
            raise RuntimeError(f"join: publicJobs failed: {msg}")

        return payload

    raise last_error or RuntimeError("join: GraphQL request failed")


def _join_graphql_jobs(
    session: requests.Session,
    company_id: int,
    max_pages: int = JOIN_MAX_PAGES,
) -> list[dict]:
    """Paginate publicJobs for one company (fails closed on partial board errors)."""
    all_items: list[dict] = []
    reported_page_count = 1
    page = 1
    while page <= min(reported_page_count, max_pages):
        if page > 1:
            time.sleep(JOIN_INTER_PAGE_DELAY)
        payload = _join_graphql_page(session, company_id, page)
        public_jobs = ((payload.get("data") or {}).get("publicJobs")) or {}
        items = public_jobs.get("items")
        if not isinstance(items, list):
            raise RuntimeError("join: publicJobs response has no items array")
        page_count = (public_jobs.get("pageInfo") or {}).get("pageCount")
        if not isinstance(page_count, int) or page_count < 0:
            raise RuntimeError(
                f"join: publicJobs response has no valid pageInfo.pageCount (got {page_count!r})"
            )
        if items and page_count < page:
            raise RuntimeError(
                f"join: publicJobs page {page} has {len(items)} jobs but pageInfo.pageCount is {page_count}"
            )
        all_items.extend(j for j in items if isinstance(j, dict))
        reported_page_count = page_count
        page += 1
    return all_items


def _fetch_join_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    slug = board["slug"]
    company_id = board.get("company_id")
    if not isinstance(company_id, int) or company_id <= 0:
        company_id = resolve_join_company_id(session, slug)
    if not company_id:
        return []

    try:
        jobs = _join_graphql_jobs(session, company_id)
    except Exception:
        return []

    posts: list[JobPost] = []
    for j in jobs:
        job_id = j.get("id")
        if not isinstance(job_id, int):
            continue
        title = str(j.get("title") or "").strip()
        if not title:
            continue
        url = f"https://join.com/companies/{slug}/{job_id}"
        created = j.get("createdAt") or ""
        location, country, is_remote = _join_format_location(j)
        company_obj = j.get("company") if isinstance(j.get("company"), dict) else {}
        company_name = str(company_obj.get("name") or "").strip() or slug
        workplace = str(j.get("workplaceType") or "").upper()
        work_arrangement = _JOIN_WORKPLACE.get(workplace) or _infer_work_mode(location, is_remote)

        if (
            url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(created, cutoff)
            or not _is_us_eligible(location, country_code=country, is_remote=is_remote)
        ):
            continue

        posts.append(
            JobPost(
                source="JOIN Direct",
                external_id=f"join:{job_id}",
                title=title,
                company=company_name,
                url=url,
                location=location or ("Remote" if is_remote else ""),
                work_arrangement=work_arrangement,
                posted_at=_format_iso(created),
            )
        )
    return posts


def _fetch_paylocity_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    company_id = board["slug"]
    board_url = f"https://recruiting.paylocity.com/recruiting/jobs/All/{company_id}"
    r = session.get(board_url, timeout=15)
    if r.status_code != 200:
        return []

    match = re.search(r"window\.pageData\s*=\s*(\{.*?\});", r.text, re.DOTALL)
    if not match:
        return []

    page_data = json.loads(match.group(1))
    company_name = page_data.get("CompanyName") or company_id
    posts: list[JobPost] = []

    for j in page_data.get("Jobs") or []:
        job_id = str(j.get("JobId") or "")
        url = f"https://recruiting.paylocity.com/Recruiting/Jobs/Details/{job_id}" if job_id else ""
        title = j.get("JobTitle") or ""
        published = j.get("PublishedDate") or ""
        loc_obj = j.get("JobLocation") or {}
        location = ", ".join(
            filter(None, [loc_obj.get("City", ""), loc_obj.get("State", ""), loc_obj.get("Country", "")])
        )
        is_remote = bool(j.get("IsRemote"))

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(published, cutoff)
            or not _is_us_eligible(location, country_code=loc_obj.get("Country", ""), is_remote=is_remote)
        ):
            continue

        posts.append(
            JobPost(
                source="Paylocity Direct",
                external_id=f"paylocity:{job_id}",
                title=title,
                company=company_name,
                url=url,
                location=location or ("Remote" if is_remote else ""),
                work_arrangement=_infer_work_mode(location, is_remote),
                posted_at=_format_iso(published),
                tags=j.get("DepartmentName") or "",
                description=j.get("Description") or "",
            )
        )
    return posts

def _fetch_workday_board(session: requests.Session, board: dict, seen_urls: set[str], cutoff: datetime) -> list[JobPost]:
    tenant, wd_instance, site_id = board["slug"].split("|", 2)
    base_host = f"https://{tenant}.{wd_instance}.myworkdayjobs.com"
    api_url = f"{base_host}/wday/cxs/{tenant}/{site_id}/jobs"

    r = session.post(
        api_url,
        headers={"Content-Type": "application/json", "Accept": "application/json"},
        json={"limit": 20, "offset": 0, "searchText": "software engineer"},
        timeout=15,
    )
    if r.status_code != 200:
        return []

    posts: list[JobPost] = []
    for j in r.json().get("jobPostings", []):
        ext_path = j.get("externalPath") or ""
        url = f"{base_host}/{site_id}{ext_path}" if ext_path else ""
        title = j.get("title") or ""
        posted_on = j.get("postedOn") or ""
        location = j.get("locationsText") or ""

        if (
            not url
            or url in seen_urls
            or not _matches_role_filter(title)
            or not _is_recent(posted_on, cutoff)
            or not _is_us_eligible(location)
        ):
            continue

        req_id = (j.get("bulletFields") or [""])[0]
        posts.append(
            JobPost(
                source="Workday Direct",
                external_id=f"wd:{tenant}:{req_id}" if req_id else "",
                title=title,
                company=tenant,
                url=url,
                location=location,
                work_arrangement=_infer_work_mode(location),
                posted_at=posted_on,
            )
        )
    return posts


DISPATCH = {
    "ashby": _fetch_ashby_board,
    "greenhouse": _fetch_greenhouse_board,
    "lever": _fetch_lever_board,
    "smartrecruiters": _fetch_smartrecruiters_board,
    "workday": _fetch_workday_board,
    "bamboohr": _fetch_bamboohr_board,
    "icims": _fetch_icims_board,
    "join": _fetch_join_board,
    "paylocity": _fetch_paylocity_board,
}


def _priority_sort_key(job: JobPost) -> tuple[int, str]:
    """Ranks Remote US roles first (0), then Hybrid (1), On-site (2), and newest posted_at."""
    mode = (job.work_arrangement or "").lower()
    rank = 0 if mode == "remote" else (1 if mode == "hybrid" else 2)
    # Negate ISO timestamp lexicographically by inverting digit characters for descending order
    ts = job.posted_at or ""
    inv_ts = "".join(chr(105 - ord(c)) if c.isdigit() else c for c in ts)
    return (rank, inv_ts)


def _load_boards() -> list[dict]:
    """Load boards from data/{ats}.json (falls back to legacy ats_slugs.json)."""
    boards: list[dict] = []
    if DATA_DIR.is_dir():
        for path in sorted(DATA_DIR.glob("*.json")):
            try:
                data = json.loads(path.read_text(encoding="utf-8"))
            except (json.JSONDecodeError, OSError):
                continue
            if isinstance(data, dict) and isinstance(data.get("boards"), list):
                ats_name = data.get("ats") or path.stem
                for b in data["boards"]:
                    if isinstance(b, dict) and b.get("slug"):
                        b.setdefault("ats", ats_name)
                        boards.append(b)
            elif isinstance(data, list):
                for b in data:
                    if isinstance(b, dict) and b.get("slug"):
                        boards.append(b)
        if boards:
            return boards

    for legacy in (LEGACY_SLUGS_FILE, LEGACY_SLUGS_FILE.with_suffix(".json.bak")):
        if not legacy.exists():
            continue
        try:
            payload = json.loads(legacy.read_text(encoding="utf-8"))
            return list(payload.get("boards") or [])
        except (json.JSONDecodeError, OSError):
            continue
    return []


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    all_boards = _load_boards()
    if not all_boards:
        print(
            "  - Skipping ATS Direct "
            f"(no boards in {DATA_DIR.name}/; run discover_ats_slugs.py first)"
        )
        return []

    selected_boards: list[dict] = []
    per_ats_counts: dict[str, int] = {}
    for b in all_boards:
        ats = b.get("ats", "")
        if ats not in DISPATCH:
            continue
        count = per_ats_counts.get(ats, 0)
        if MAX_BOARDS_PER_ATS is not None and count >= MAX_BOARDS_PER_ATS:
            continue
        per_ats_counts[ats] = count + 1
        selected_boards.append(b)

    cutoff = datetime.now(timezone.utc) - timedelta(days=MAX_POST_AGE_DAYS)
    session = _build_session()
    collected: list[JobPost] = []

    print(f"  Querying {len(selected_boards)} verified ATS boards across {MAX_WORKERS} threads...")
    with ThreadPoolExecutor(max_workers=MAX_WORKERS) as pool:
        futures = {
            pool.submit(DISPATCH[b["ats"]], session, b, seen_urls, cutoff): b
            for b in selected_boards
        }
        for future in as_completed(futures):
            try:
                collected.extend(future.result())
            except Exception:
                continue

    collected.sort(key=_priority_sort_key)
    return collected