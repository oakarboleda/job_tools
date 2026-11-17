import re
from collections import defaultdict
from pathlib import Path

import gspread
from gspread import Worksheet

from models import SHEET_HEADERS, JobPost, normalize_date

BASE_DIR = Path(__file__).resolve().parent
CREDENTIALS_PATH = BASE_DIR / "credentials.json"
TOKEN_PATH = BASE_DIR / "authorized_user.json"

SPREADSHEET_NAME = "Job Board Aggregator"

# Older header labels that map to the current SHEET_HEADERS names
_HEADER_ALIASES = {
    "Posted At": "Posted At (UTC)",
}


def _tab_title(source_name: str) -> str:
    """Google Sheets tab titles: max 100 chars; no \\ / ? * [ ]."""
    cleaned = re.sub(r"[\\/?*\[\]]", "", (source_name or "").strip())
    return (cleaned or "Unknown")[:100]


class SheetsSink:
    def __init__(self):
        gc = gspread.oauth(
            credentials_filename=str(CREDENTIALS_PATH),
            authorized_user_filename=str(TOKEN_PATH),
        )
        try:
            self.sh = gc.open(SPREADSHEET_NAME)
        except gspread.SpreadsheetNotFound:
            self.sh = gc.create(SPREADSHEET_NAME)

        self._tabs: dict[str, Worksheet] = {}
        self._existing_urls: dict[str, set[str]] = {}
        self._existing_ids: dict[str, set[str]] = {}

    def urls_for(self, source_name: str) -> set[str]:
        """Existing Job URLs for a source tab (creates the tab if needed)."""
        self._ensure_tab(source_name)
        return self._existing_urls[source_name]

    def _ensure_tab(self, source_name: str) -> Worksheet:
        if source_name in self._tabs:
            return self._tabs[source_name]

        title = _tab_title(source_name)
        try:
            ws = self.sh.worksheet(title)
        except gspread.WorksheetNotFound:
            ws = self.sh.add_worksheet(
                title=title, rows=5000, cols=len(SHEET_HEADERS)
            )

        urls, ids = self._load_existing(ws)
        self._tabs[source_name] = ws
        self._existing_urls[source_name] = urls
        self._existing_ids[source_name] = ids
        return ws

    def _load_existing(self, ws: Worksheet) -> tuple[set[str], set[str]]:
        """Read prior rows for dedup. Never clears or replaces data rows."""
        rows = ws.get_all_values()
        if not rows:
            ws.append_row(SHEET_HEADERS, value_input_option="USER_ENTERED")
            return set(), set()

        raw_header = rows[0]
        header = [_HEADER_ALIASES.get(h, h) for h in raw_header]
        if raw_header != SHEET_HEADERS:
            ws.update(
                [SHEET_HEADERS], range_name="A1", value_input_option="USER_ENTERED"
            )
            header = list(SHEET_HEADERS)

        # Normalize date cells in place (does not remove rows)
        try:
            fetched_idx = header.index("Fetched At (UTC)")
            posted_idx = header.index("Posted At (UTC)")
        except ValueError:
            fetched_idx = posted_idx = -1

        date_updates = []
        if fetched_idx >= 0 and posted_idx >= 0:
            last_col = chr(ord("A") + len(SHEET_HEADERS) - 1)
            for i, row in enumerate(rows[1:], start=2):
                changed = False
                padded = list(row) + [""] * (len(SHEET_HEADERS) - len(row))
                for idx in (fetched_idx, posted_idx):
                    raw = padded[idx] if idx < len(padded) else ""
                    if not raw:
                        continue
                    normalized = normalize_date(raw)
                    if normalized and normalized != raw:
                        padded[idx] = normalized
                        changed = True
                if changed:
                    date_updates.append(
                        {
                            "range": f"A{i}:{last_col}{i}",
                            "values": [padded[: len(SHEET_HEADERS)]],
                        }
                    )

        if date_updates:
            ws.batch_update(date_updates, value_input_option="USER_ENTERED")

        try:
            url_idx = header.index("Job URL")
            id_idx = header.index("External ID")
        except ValueError:
            return set(), set()

        urls = {r[url_idx] for r in rows[1:] if len(r) > url_idx and r[url_idx]}
        ids = {r[id_idx] for r in rows[1:] if len(r) > id_idx and r[id_idx]}
        return urls, ids

    def append_jobs(self, jobs: list[JobPost]) -> int:
        """Append net-new jobs to each source's tab. Never overwrites prior rows."""
        by_source: dict[str, list[JobPost]] = defaultdict(list)
        for job in jobs:
            by_source[job.source.strip() or "Unknown"].append(job)

        added = 0
        for source_name, source_jobs in by_source.items():
            ws = self._ensure_tab(source_name)
            urls = self._existing_urls[source_name]
            ids = self._existing_ids[source_name]

            new_rows = []
            for job in source_jobs:
                if not job.url or job.url in urls:
                    continue
                if job.external_id and job.external_id in ids:
                    continue

                new_rows.append(job.to_row())
                urls.add(job.url)
                if job.external_id:
                    ids.add(job.external_id)

            if new_rows:
                ws.append_rows(new_rows, value_input_option="USER_ENTERED")
                added += len(new_rows)

        return added
