from pathlib import Path

import gspread

from models import SHEET_HEADERS, JobPost, normalize_date

BASE_DIR = Path(__file__).resolve().parent
CREDENTIALS_PATH = BASE_DIR / "credentials.json"
TOKEN_PATH = BASE_DIR / "authorized_user.json"

SPREADSHEET_NAME = "Job Board Aggregator"
WORKSHEET_NAME = "Jobs"

# Older header labels that map to the current SHEET_HEADERS names
_HEADER_ALIASES = {
    "Posted At": "Posted At (UTC)",
}


class SheetsSink:
    def __init__(self):
        gc = gspread.oauth(
            credentials_filename=str(CREDENTIALS_PATH),
            authorized_user_filename=str(TOKEN_PATH),
        )
        try:
            sh = gc.open(SPREADSHEET_NAME)
        except gspread.SpreadsheetNotFound:
            sh = gc.create(SPREADSHEET_NAME)

        try:
            self.ws = sh.worksheet(WORKSHEET_NAME)
        except gspread.WorksheetNotFound:
            self.ws = sh.add_worksheet(
                title=WORKSHEET_NAME, rows=5000, cols=len(SHEET_HEADERS)
            )

        self.existing_urls, self.existing_ids = self._load_existing()

    def _load_existing(self) -> tuple[set[str], set[str]]:
        rows = self.ws.get_all_values()
        if not rows:
            self.ws.append_row(SHEET_HEADERS, value_input_option="USER_ENTERED")
            return set(), set()

        raw_header = rows[0]
        header = [_HEADER_ALIASES.get(h, h) for h in raw_header]
        if raw_header != SHEET_HEADERS:
            self.ws.update(
                [SHEET_HEADERS], range_name="A1", value_input_option="USER_ENTERED"
            )
            header = list(SHEET_HEADERS)

        # Normalize date columns already in the sheet
        fetched_idx = header.index("Fetched At (UTC)")
        posted_idx = header.index("Posted At (UTC)")
        date_updates = []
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
                        "range": f"A{i}:{chr(ord('A') + len(SHEET_HEADERS) - 1)}{i}",
                        "values": [padded[: len(SHEET_HEADERS)]],
                    }
                )

        if date_updates:
            self.ws.batch_update(date_updates, value_input_option="USER_ENTERED")

        url_idx = header.index("Job URL")
        id_idx = header.index("External ID")
        urls = {r[url_idx] for r in rows[1:] if len(r) > url_idx and r[url_idx]}
        ids = {r[id_idx] for r in rows[1:] if len(r) > id_idx and r[id_idx]}
        return urls, ids

    def append_jobs(self, jobs: list[JobPost]) -> int:
        new_rows = []
        for job in jobs:
            if not job.url or job.url in self.existing_urls:
                continue
            if job.external_id and job.external_id in self.existing_ids:
                continue

            new_rows.append(job.to_row())
            self.existing_urls.add(job.url)
            if job.external_id:
                self.existing_ids.add(job.external_id)

        if new_rows:
            self.ws.append_rows(new_rows, value_input_option="USER_ENTERED")
        return len(new_rows)