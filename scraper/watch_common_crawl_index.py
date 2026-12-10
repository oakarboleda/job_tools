"""
Watch for a new Common Crawl monthly CDX index.

Common Crawl typically publishes a new CC-MAIN index early each month. This
job is meant to run daily on the 1st–7th (UTC by default): it fetches
https://index.commoncrawl.org/collinfo.json, compares the newest id to a
local state file, and reports when a release appears.

Standalone:
  python watch_common_crawl_index.py
  python watch_common_crawl_index.py --force          # ignore day window
  python watch_common_crawl_index.py --loop           # poll until day > 7 or new

Laravel invokes this via PythonRunner with --config / --output.
"""

from __future__ import annotations

import argparse
import json
import sys
import time
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

import requests
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

from config_loader import emit_result_json

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
DEFAULT_STATE_FILE = DATA_DIR / "common_crawl_index_state.json"

COLLINFO_URL = "https://index.commoncrawl.org/collinfo.json"
USER_AGENT = "CareerSift-CC-Index-Watcher/1.0 (contact: local-research)"

WATCH_DAY_START = 1
WATCH_DAY_END = 7
DEFAULT_LOOP_INTERVAL_SECONDS = 6 * 60 * 60


def build_session() -> requests.Session:
    session = requests.Session()
    session.headers.update({"User-Agent": USER_AGENT, "Accept": "application/json"})
    retry = Retry(
        total=3,
        backoff_factor=1.5,
        status_forcelist=(429, 500, 502, 503, 504),
        allowed_methods=frozenset({"GET"}),
    )
    adapter = HTTPAdapter(max_retries=retry)
    session.mount("https://", adapter)
    session.mount("http://", adapter)
    return session


def now_utc() -> datetime:
    return datetime.now(timezone.utc)


def in_watch_window(moment: datetime | None = None) -> bool:
    day = (moment or now_utc()).day
    return WATCH_DAY_START <= day <= WATCH_DAY_END


def fetch_latest_collection(session: requests.Session) -> dict[str, Any]:
    resp = session.get(COLLINFO_URL, timeout=30)
    resp.raise_for_status()
    collections = resp.json()
    if not isinstance(collections, list) or not collections:
        raise RuntimeError("Common Crawl collinfo.json returned no collections.")

    latest = collections[0]
    if not isinstance(latest, dict) or not latest.get("id"):
        raise RuntimeError("Common Crawl collinfo.json latest entry is missing an id.")

    return latest


def load_state(path: Path) -> dict[str, Any]:
    if not path.exists():
        return {}
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return {}
    return data if isinstance(data, dict) else {}


def save_state(path: Path, payload: dict[str, Any]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(payload, indent=2, sort_keys=True) + "\n", encoding="utf-8")


def check_once(
    session: requests.Session,
    state_path: Path,
    *,
    force: bool = False,
    moment: datetime | None = None,
) -> dict[str, Any]:
    checked_at = (moment or now_utc()).isoformat()
    window_open = in_watch_window(moment)

    if not force and not window_open:
        return {
            "type": "watch_common_crawl_index",
            "status": "skipped",
            "reason": "outside_watch_window",
            "watch_days": [WATCH_DAY_START, WATCH_DAY_END],
            "checked_at": checked_at,
            "released": False,
            "is_new": False,
        }

    latest = fetch_latest_collection(session)
    latest_id = str(latest["id"])
    previous = load_state(state_path)
    previous_id = str(previous.get("latest_id") or "") or None
    is_new = previous_id is None or previous_id != latest_id
    replaced = bool(is_new and previous_id)

    # Always overwrite the state file with the current index only — a newer
    # release fully replaces the older stored index rather than stacking history.
    state = {
        "latest_id": latest_id,
        "latest_name": latest.get("name"),
        "cdx_api": latest.get("cdx-api"),
        "from": latest.get("from"),
        "to": latest.get("to"),
        "checked_at": checked_at,
        "first_seen_at": previous.get("first_seen_at") if not is_new else checked_at,
        "replaced_id": previous_id if replaced else None,
        "discovery_dispatched_for": (
            previous.get("discovery_dispatched_for") if not is_new else None
        ),
    }
    save_state(state_path, state)

    status = "released" if replaced else ("baseline" if is_new else "unchanged")
    result = {
        "type": "watch_common_crawl_index",
        "status": status,
        "watch_days": [WATCH_DAY_START, WATCH_DAY_END],
        "checked_at": checked_at,
        "released": replaced,
        "replaced": replaced,
        "is_new": is_new,
        "latest_id": latest_id,
        "latest_name": latest.get("name"),
        "cdx_api": latest.get("cdx-api"),
        "from": latest.get("from"),
        "to": latest.get("to"),
        "previous_id": previous_id,
        "replaced_id": previous_id if replaced else None,
        "state_file": str(state_path),
    }
    return result


def write_output(path: Path | None, payload: dict[str, Any]) -> None:
    if path is None:
        return
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(payload, indent=2) + "\n", encoding="utf-8")


def log_result(result: dict[str, Any]) -> None:
    status = result.get("status")
    if status == "skipped":
        print(
            f"Outside watch window (days {WATCH_DAY_START}-{WATCH_DAY_END} UTC); "
            "use --force to check anyway."
        )
        return

    latest_id = result.get("latest_id")
    previous_id = result.get("previous_id")
    if status == "released":
        print(f"Replaced Common Crawl index: {previous_id} → {latest_id}")
    elif status == "baseline":
        print(f"Recorded baseline Common Crawl index: {latest_id}")
    else:
        print(f"Common Crawl index unchanged: {latest_id}")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(
        description="Watch for a new Common Crawl monthly CDX index (days 1-7 UTC)"
    )
    parser.add_argument(
        "--force",
        action="store_true",
        help="Check even when outside the 1st–7th watch window",
    )
    parser.add_argument(
        "--loop",
        action="store_true",
        help="Keep polling during the watch window until a new index appears or the window closes",
    )
    parser.add_argument(
        "--interval-hours",
        type=float,
        default=DEFAULT_LOOP_INTERVAL_SECONDS / 3600,
        help="Hours between loop polls (default: 6)",
    )
    parser.add_argument(
        "--state-file",
        type=Path,
        default=DEFAULT_STATE_FILE,
        help=f"Path to persisted latest-index state (default: {DEFAULT_STATE_FILE})",
    )
    parser.add_argument(
        "--config",
        type=Path,
        default=None,
        help="Optional JSON config file (accepted for Laravel PythonRunner compatibility)",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=None,
        help="Write the check result JSON to this path",
    )
    args = parser.parse_args(argv)

    # Config is unused today but accepted so PythonRunner can always pass --config.
    if args.config is not None and not args.config.exists():
        raise FileNotFoundError(f"Config file not found: {args.config}")

    session = build_session()
    interval_seconds = max(60, int(args.interval_hours * 3600))

    while True:
        result = check_once(session, args.state_file, force=args.force)
        log_result(result)
        write_output(args.output, result)
        emit_result_json(result)

        if not args.loop:
            return 0

        if result.get("released"):
            print("Stopping loop: new index detected.")
            return 0

        if not args.force and not in_watch_window():
            print("Stopping loop: watch window closed.")
            return 0

        print(f"Sleeping {interval_seconds}s before next check...")
        time.sleep(interval_seconds)


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except KeyboardInterrupt:
        print("Interrupted.", file=sys.stderr)
        raise SystemExit(130)
    except Exception as exc:  # noqa: BLE001 - CLI boundary
        print(f"ERROR: {exc}", file=sys.stderr)
        emit_result_json(
            {
                "type": "watch_common_crawl_index",
                "status": "failed",
                "released": False,
                "is_new": False,
                "error": str(exc),
            }
        )
        raise SystemExit(1)
