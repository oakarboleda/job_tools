from dataclasses import dataclass
from datetime import datetime, timezone
from urllib.parse import urlparse

from bs4 import BeautifulSoup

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
    "Posted At",
    "Compensation",
    "Ghost Score",
    "Job URL",
    "Apply Domain",
    "Tags / Stack",
    "Description Snippet",
]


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
        ts = fetched_at or datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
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
            str(self.posted_at).strip(),
            str(self.compensation).strip(),
            str(self.ghost_score).strip(),
            self.url.strip(),
            domain,
            self.tags.strip(),
            clean_desc,
        ]
