#!/usr/bin/env python3
"""
Scan discovered ATS board links (data/{ats}.json) and report jobs that match
our target roles (software / full-stack / backend / etc. engineer, US + remote).
"""

from __future__ import annotations

import argparse
import json
from concurrent.futures import ThreadPoolExecutor, as_completed
from dataclasses import asdict, dataclass
from datetime import datetime, timedelta, timezone
from pathlib import Path

import requests

from discover_ats_slugs import ATS_KEYS, ats_file_path, load_ats_boards
from models import JobPost
from sheets_sync import SheetsSink
from sources.ats_direct import (
    DISPATCH,
    MAX_POST_AGE_DAYS,
    REMOTE_ONLY,
    _build_session,
)

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"

# Google Sheets tab titles (job.source)
SHEET_TAB: dict[str, str] = {
    "ashby": "Ashby",
    "greenhouse": "Greenhouse",
    "lever": "Lever",
    "smartrecruiters": "SmartRecruiters",
    "workday": "Workday",
    "bamboohr": "BambooHR",
    "icims": "iCIMS",
    "join": "JOIN",
    "paylocity": "Paylocity",
}


@dataclass
class MatchedJob:
    title: str
    url: str
    location: str
    work_arrangement: str
    department: str
    employment_type: str
    posted_at: str
    compensation: str
    external_id: str = ""
    company: str = ""


@dataclass
class BoardMatch:
    ats: str
    slug: str
    board_url: str
    api_url: str
    open_jobs_listed: int
    matching_jobs: int
    jobs: list[MatchedJob]


def _job_post_to_matched(job: JobPost) -> MatchedJob:
    return MatchedJob(
        title=job.title,
        url=job.url,
        location=job.location,
        work_arrangement=job.work_arrangement,
        department=job.tags,
        employment_type=job.employment_type,
        posted_at=job.posted_at,
        compensation=job.compensation,
        external_id=job.external_id,
        company=job.company,
    )


def _scan_board(
    session: requests.Session,
    board: dict,
    cutoff: datetime,
) -> BoardMatch | None:
    ats = (board.get("ats") or "").lower()
    fetcher = DISPATCH.get(ats)
    if not fetcher:
        return None

    slug = board.get("slug") or ""
    api_url = board.get("api_url") or ""
    board_url = board.get("board_url") or ""
    open_listed = int(board.get("open_jobs") or 0)

    try:
        posts = fetcher(session, board, set(), cutoff)
    except Exception:
        return None

    if not posts:
        return None

    matches = [_job_post_to_matched(p) for p in posts]
    return BoardMatch(
        ats=ats,
        slug=slug,
        board_url=board_url,
        api_url=api_url,
        open_jobs_listed=open_listed or len(matches),
        matching_jobs=len(matches),
        jobs=matches,
    )


def _default_output(ats: str) -> Path:
    return DATA_DIR / f"{ats}_matches.json"


def _write_report(
    path: Path,
    *,
    source: str,
    boards_scanned: int,
    matches: list[BoardMatch],
    all_ages: bool,
) -> int:
    total_jobs = sum(b.matching_jobs for b in matches)
    out = {
        "generated_at_utc": datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S"),
        "source": source,
        "boards_scanned": boards_scanned,
        "boards_with_matches": len(matches),
        "matching_jobs": total_jobs,
        "filters": {
            "remote_only": REMOTE_ONLY,
            "max_post_age_days": None if all_ages else MAX_POST_AGE_DAYS,
            "role": "software/full-stack/backend/frontend/platform engineer (excl. intern/manager/qa/…)",
        },
        "boards": [
            {
                **{k: v for k, v in asdict(b).items() if k != "jobs"},
                "jobs": [asdict(j) for j in b.jobs],
            }
            for b in matches
        ],
    }
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(out, indent=2) + "\n", encoding="utf-8")
    return total_jobs


def main() -> None:
    parser = argparse.ArgumentParser(
        description=(
            "Check discovered ATS boards for target software-engineering roles "
            f"(reads data/{{ats}}.json from discover_ats_slugs.py)"
        )
    )
    parser.add_argument(
        "--ats",
        nargs="+",
        choices=list(ATS_KEYS),
        metavar="ATS",
        help=(
            "Only scan these ATS providers (default: all with a discovery file). "
            f"Choices: {', '.join(ATS_KEYS)}"
        ),
    )
    parser.add_argument(
        "--input",
        type=Path,
        default=None,
        help="Override boards JSON for a single --ats (default: data/{ats}.json)",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=None,
        help=(
            "Where to write matches. Single ATS → data/{ats}_matches.json; "
            "multiple ATS without --output → one file per ATS"
        ),
    )
    parser.add_argument("--limit", type=int, default=None, help="Only scan first N boards")
    parser.add_argument("--workers", type=int, default=20, help="Concurrent API requests")
    parser.add_argument(
        "--all-ages",
        action="store_true",
        help=f"Ignore {MAX_POST_AGE_DAYS}-day recency filter",
    )
    parser.add_argument(
        "--no-sheets",
        action="store_true",
        help="Skip Google Sheets; only write local *_matches.json",
    )
    args = parser.parse_args()

    if args.input is not None and (not args.ats or len(args.ats) != 1):
        raise SystemExit("--input requires exactly one --ats value")

    selected = list(args.ats) if args.ats else list(ATS_KEYS)
    selected = [a for a in selected if a in DISPATCH]
    if not selected:
        raise SystemExit("No supported ATS selected")

    boards_by_ats: dict[str, list[dict]] = {}
    for ats in selected:
        if args.input is not None:
            path = args.input
            if not path.exists():
                raise SystemExit(f"Missing {path} — run discover_ats_slugs.py --ats {ats} first")
            payload = json.loads(path.read_text(encoding="utf-8"))
            boards = payload.get("boards") or []
            for b in boards:
                if isinstance(b, dict):
                    b.setdefault("ats", ats)
            boards = [b for b in boards if isinstance(b, dict) and b.get("slug")]
        else:
            path = ats_file_path(ats)
            boards = load_ats_boards(ats)
            for b in boards:
                b.setdefault("ats", ats)
            if not boards and not path.exists():
                print(f"  Skipping {ats}: no {path.name} (run discover_ats_slugs.py --ats {ats})")
                continue
        boards_by_ats[ats] = boards

    if not boards_by_ats:
        raise SystemExit(
            f"No boards found under {DATA_DIR}/ — run discover_ats_slugs.py first"
        )

    if args.limit is not None:
        for ats in list(boards_by_ats):
            boards_by_ats[ats] = boards_by_ats[ats][: args.limit]

    all_boards: list[dict] = []
    for ats in selected:
        all_boards.extend(boards_by_ats.get(ats) or [])

    cutoff = (
        datetime(1970, 1, 1, tzinfo=timezone.utc)
        if args.all_ages
        else datetime.now(timezone.utc) - timedelta(days=MAX_POST_AGE_DAYS)
    )
    session = _build_session()

    ats_label = ", ".join(boards_by_ats.keys())
    print(
        f"Scanning {len(all_boards)} boards ({ats_label}) "
        f"(role filter + US"
        f"{' + remote-only' if REMOTE_ONLY else ''}"
        f"{'' if args.all_ages else f' + posted ≤{MAX_POST_AGE_DAYS}d'}"
        f", {args.workers} workers)..."
    )

    matches: list[BoardMatch] = []
    with ThreadPoolExecutor(max_workers=args.workers) as pool:
        futures = {
            pool.submit(_scan_board, session, board, cutoff): board
            for board in all_boards
        }
        done = 0
        for future in as_completed(futures):
            done += 1
            if done % 50 == 0 or done == len(futures):
                print(f"  … {done}/{len(futures)} boards checked")
            result = future.result()
            if result:
                matches.append(result)

    matches.sort(key=lambda b: (b.ats, -b.matching_jobs, b.slug.lower()))
    total_jobs = sum(b.matching_jobs for b in matches)

    # Write report(s)
    write_per_ats = args.output is None and len(boards_by_ats) > 1
    if write_per_ats:
        for ats, ats_boards in boards_by_ats.items():
            ats_matches = [m for m in matches if m.ats == ats]
            out_path = _default_output(ats)
            n = _write_report(
                out_path,
                source=str(ats_file_path(ats)),
                boards_scanned=len(ats_boards),
                matches=ats_matches,
                all_ages=args.all_ages,
            )
            print(f"Wrote {out_path} ({n} jobs)")
    else:
        if args.output is not None:
            out_path = args.output
        elif len(boards_by_ats) == 1:
            out_path = _default_output(next(iter(boards_by_ats)))
        else:
            out_path = DATA_DIR / "ats_matches.json"
        source = (
            str(args.input)
            if args.input is not None
            else ", ".join(str(ats_file_path(a)) for a in boards_by_ats)
        )
        _write_report(
            out_path,
            source=source,
            boards_scanned=len(all_boards),
            matches=matches,
            all_ages=args.all_ages,
        )
        print(f"Wrote {out_path}")

    print(f"\nBoards with matching roles: {len(matches)} / {len(all_boards)}")
    print(f"Matching jobs: {total_jobs}")
    print("\nTop boards:")
    for b in matches[:15]:
        print(
            f"  [{b.ats:16}] {b.slug:30} {b.matching_jobs:3} matches"
            f"  (of {b.open_jobs_listed} open)"
        )
        for job in b.jobs[:2]:
            print(f"      - {job.title}  [{job.work_arrangement}]  {job.location}")

    if args.no_sheets:
        return

    job_posts: list[JobPost] = []
    for board in matches:
        tab = SHEET_TAB.get(board.ats, board.ats.title())
        for job in board.jobs:
            job_posts.append(
                JobPost(
                    source=tab,
                    title=job.title,
                    company=job.company or board.slug,
                    url=job.url,
                    external_id=job.external_id,
                    location=job.location,
                    work_arrangement=job.work_arrangement,
                    employment_type=job.employment_type,
                    posted_at=job.posted_at,
                    compensation=job.compensation,
                    tags=job.department,
                )
            )

    tabs = sorted({p.source for p in job_posts})
    print(f"\nAppending to Google Sheet tab(s): {', '.join(tabs)}...")
    sink = SheetsSink()
    added = sink.append_jobs(job_posts)
    print(f"Appended {added} net-new rows (skipped duplicates).")


if __name__ == "__main__":
    main()
