"""
Shared CLI configuration loader and structured result emitter for Laravel-invoked
Python scraper workers.
"""

from __future__ import annotations

import json
import re
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any


def load_config(path: Path | str | None) -> dict[str, Any]:
    """Load an optional JSON config file passed via --config."""
    if not path:
        return {}
    cfg_path = Path(path)
    if not cfg_path.exists():
        raise FileNotFoundError(f"Config file not found: {cfg_path}")
    data = json.loads(cfg_path.read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ValueError(f"Config file must contain a JSON object: {cfg_path}")
    return data


def normalize_search_keywords(raw: Any) -> list[str]:
    """Normalize a config search_keywords value into a clean list of phrases."""
    if not isinstance(raw, list):
        return []

    keywords: list[str] = []
    for item in raw:
        if not isinstance(item, str):
            continue
        trimmed = item.strip()
        if trimmed and trimmed.lower() not in {k.lower() for k in keywords}:
            keywords.append(trimmed)
    return keywords


def apply_ats_direct_overrides(config: dict[str, Any]) -> dict[str, Any]:
    """
    Apply runtime filter overrides from a Laravel-generated config JSON onto
    sources.ats_direct module globals so check_ats_matches.py and main.py
    respect database-managed settings.
    """
    if not config:
        return {}

    import sources.ats_direct as ats_direct

    applied: dict[str, Any] = {}

    if "remote_only" in config and config["remote_only"] is not None:
        ats_direct.REMOTE_ONLY = bool(config["remote_only"])
        applied["remote_only"] = ats_direct.REMOTE_ONLY

    if "usa_only" in config and config["usa_only"] is not None:
        ats_direct.USA_ONLY = bool(config["usa_only"])
        applied["usa_only"] = ats_direct.USA_ONLY

    preferred_state = config.get("preferred_state")
    if isinstance(preferred_state, str) and preferred_state.strip():
        ats_direct.PREFERRED_STATE = preferred_state.strip().upper()
        applied["preferred_state"] = ats_direct.PREFERRED_STATE
    else:
        ats_direct.PREFERRED_STATE = ""
        applied["preferred_state"] = ""

    work_arrangements = config.get("work_arrangements")
    if isinstance(work_arrangements, list):
        normalized = [
            item.strip()
            for item in work_arrangements
            if isinstance(item, str) and item.strip()
        ]
        if normalized:
            ats_direct.WORK_ARRANGEMENTS = normalized
            applied["work_arrangements"] = normalized
            # Keep REMOTE_ONLY in sync for legacy callers.
            ats_direct.REMOTE_ONLY = normalized == ["Remote"]
            applied["remote_only"] = ats_direct.REMOTE_ONLY

    if "max_post_age_days" in config and config["max_post_age_days"] is not None:
        ats_direct.MAX_POST_AGE_DAYS = max(1, int(config["max_post_age_days"]))
        applied["max_post_age_days"] = ats_direct.MAX_POST_AGE_DAYS

    if "max_workers" in config and config["max_workers"] is not None:
        ats_direct.MAX_WORKERS = max(1, int(config["max_workers"]))
        applied["max_workers"] = ats_direct.MAX_WORKERS

    # Empty lists are intentional: no search keywords / no title include filter.
    keywords = normalize_search_keywords(config.get("search_keywords"))
    ats_direct.SEARCH_KEYWORDS = keywords
    applied["search_keywords"] = keywords

    title_include = normalize_search_keywords(config.get("title_include_keywords"))
    title_inc = config.get("title_include_regex")
    if title_include:
        pattern = "|".join(re.escape(keyword) for keyword in title_include)
        ats_direct.TITLE_INCLUDE_RE = re.compile(pattern, re.IGNORECASE)
        applied["title_include_keywords"] = title_include
        applied["title_include_regex"] = pattern
    elif isinstance(title_inc, str) and title_inc.strip() and title_inc.strip() != "(?!)":
        ats_direct.TITLE_INCLUDE_RE = re.compile(title_inc.strip(), re.IGNORECASE)
        applied["title_include_regex"] = title_inc.strip()
    else:
        # Empty include list means keep any title (still subject to exclude).
        ats_direct.TITLE_INCLUDE_RE = None
        applied["title_include_keywords"] = []
        applied["title_include_regex"] = None

    title_exclude = normalize_search_keywords(config.get("title_exclude_keywords"))
    title_exc = config.get("title_exclude_regex")
    if title_exclude:
        pattern = "|".join(re.escape(keyword) for keyword in title_exclude)
        ats_direct.TITLE_EXCLUDE_RE = re.compile(pattern, re.IGNORECASE)
        applied["title_exclude_keywords"] = title_exclude
        applied["title_exclude_regex"] = pattern
    elif isinstance(title_exc, str) and title_exc.strip() and title_exc.strip() != "(?!)":
        ats_direct.TITLE_EXCLUDE_RE = re.compile(title_exc.strip(), re.IGNORECASE)
        applied["title_exclude_regex"] = title_exc.strip()
    else:
        # Empty exclude list means do not reject titles by exclude terms.
        ats_direct.TITLE_EXCLUDE_RE = re.compile(r"(?!)")
        applied["title_exclude_keywords"] = []

    return applied


def search_keywords(fallback: str = "software engineer") -> list[str]:
    """Return active search keywords from ats_direct, with a single fallback term."""
    import sources.ats_direct as ats_direct

    keywords = [k for k in getattr(ats_direct, "SEARCH_KEYWORDS", []) if isinstance(k, str) and k.strip()]
    return keywords if keywords else [fallback]


def filter_job_posts(jobs: list[Any], config: dict[str, Any]) -> list[Any]:
    """
    Filter JobPost objects collected from any source using the active
    Laravel-managed filter settings (title regexes, remote_only, usa_only,
    and max_post_age_days).
    """
    if not config or not jobs:
        return jobs

    import sources.ats_direct as ats_direct

    cutoff = datetime.now(timezone.utc) - timedelta(days=ats_direct.MAX_POST_AGE_DAYS)
    filtered: list[Any] = []

    for job in jobs:
        title = getattr(job, "title", "") or ""
        if not ats_direct._matches_role_filter(title):
            continue

        location = getattr(job, "location", "") or ""
        arrangement = getattr(job, "work_arrangement", "") or ""
        arrangement_l = arrangement.lower()
        is_remote = True if "remote" in arrangement_l else None
        if not ats_direct._is_us_eligible(location, is_remote=is_remote):
            continue
        if not ats_direct._matches_work_arrangement(arrangement, is_remote=is_remote):
            continue
        if not ats_direct._matches_preferred_state(location, is_remote=is_remote):
            continue

        posted_at = getattr(job, "posted_at", "") or ""
        if not ats_direct._is_recent(posted_at, cutoff):
            continue

        filtered.append(job)

    return filtered


def emit_result_json(payload: dict[str, Any]) -> None:
    """Emit a single machine-readable summary line for Laravel's PythonRunner."""
    print(f"RESULT_JSON:{json.dumps(payload, separators=(',', ':'))}", flush=True)
