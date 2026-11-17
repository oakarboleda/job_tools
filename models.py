from dataclasses import dataclass
from datetime import datetime, timezone
from email.utils import parsedate_to_datetime
from urllib.parse import urlparse

from bs4 import BeautifulSoup

DATE_FMT = "%Y-%m-%d %H:%M:%S"

SHEET_HEADERS = [
    "Fetched At (UTC)",
    "Source",
    "External ID",
    "Job Title",
    "Company",
    "Location",
    "Work Arrangement",
    "Seniority",
    "Employment Type",
    "Posted At (UTC)",
    "Compensation",
    "Ghost Score",
    "Job URL",
    "Apply Domain",
    "Tags / Stack",
    "Description Snippet",
]


def normalize_date(value: str | int | float | None) -> str:
    """Parse messy source dates into a single UTC format: YYYY-MM-DD HH:MM:SS."""
    if value is None:
        return ""

    if isinstance(value, (int, float)):
        ts = float(value)
        if ts > 1e12:  # milliseconds
            ts /= 1000.0
        try:
            return datetime.fromtimestamp(ts, tz=timezone.utc).strftime(DATE_FMT)
        except (OSError, OverflowError, ValueError):
            return ""

    raw = str(value).strip()
    if not raw:
        return ""

    # Unix timestamp as string
    if raw.isdigit():
        return normalize_date(int(raw))

    cleaned = raw.replace("Z", "+00:00")
    # "2024-01-15 12:30:00 UTC" / "GMT" → drop trailing zone label
    for suffix in (" UTC", " GMT"):
        if cleaned.upper().endswith(suffix):
            cleaned = cleaned[: -len(suffix)].strip()
            break

    try:
        dt = parsedate_to_datetime(raw)
        if dt.tzinfo is None:
            dt = dt.replace(tzinfo=timezone.utc)
        return dt.astimezone(timezone.utc).strftime(DATE_FMT)
    except Exception:
        pass

    candidates = [cleaned]
    # fromisoformat wants "T" between date and time for some variants
    if " " in cleaned and "T" not in cleaned[:20]:
        candidates.append(cleaned.replace(" ", "T", 1))

    for candidate in candidates:
        try:
            dt = datetime.fromisoformat(candidate)
            if dt.tzinfo is None:
                dt = dt.replace(tzinfo=timezone.utc)
            return dt.astimezone(timezone.utc).strftime(DATE_FMT)
        except ValueError:
            pass

    for fmt in (
        "%Y-%m-%d %H:%M:%S",
        "%Y-%m-%d %H:%M",
        "%Y-%m-%d",
        "%m/%d/%Y %H:%M:%S",
        "%m/%d/%Y",
        "%d/%m/%Y %H:%M:%S",
        "%d/%m/%Y",
        "%b %d, %Y",
        "%B %d, %Y",
        "%d %b %Y",
        "%d %B %Y",
    ):
        try:
            dt = datetime.strptime(cleaned, fmt).replace(tzinfo=timezone.utc)
            return dt.strftime(DATE_FMT)
        except ValueError:
            continue

    return raw  # unparseable — keep original so nothing is lost


@dataclass
class JobPost:
    source: str
    title: str
    company: str
    url: str
    external_id: str = ""
    location: str = ""
    work_arrangement: str = ""
    seniority: str = ""
    employment_type: str = ""
    posted_at: str = ""
    compensation: str = ""
    ghost_score: str = ""
    tags: str = ""
    description: str = ""

    def to_row(self, fetched_at: str | None = None) -> list[str]:
        ts = normalize_date(fetched_at) if fetched_at else datetime.now(timezone.utc).strftime(DATE_FMT)
        clean_desc = " ".join(
            BeautifulSoup(self.description or "", "html.parser")
            .get_text(" ", strip=True)
            .split()
        )[:1800]
        domain = urlparse(self.url).netloc if self.url else ""

        return [
            ts,
            self.source.strip(),
            str(self.external_id).strip(),
            self.title.strip(),
            self.company.strip(),
            self.location.strip(),
            self.work_arrangement.strip(),
            self.seniority.strip(),
            self.employment_type.strip(),
            normalize_date(self.posted_at),
            str(self.compensation).strip(),
            str(self.ghost_score).strip(),
            self.url.strip(),
            domain,
            self.tags.strip(),
            clean_desc,
        ]
