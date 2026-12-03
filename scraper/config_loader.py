"""
Shared CLI configuration loader and structured result emitter for Laravel-invoked
Python scraper workers.
"""

from __future__ import annotations

import json
import re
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

    if "max_post_age_days" in config and config["max_post_age_days"] is not None:
        ats_direct.MAX_POST_AGE_DAYS = max(1, int(config["max_post_age_days"]))
        applied["max_post_age_days"] = ats_direct.MAX_POST_AGE_DAYS

    if "max_workers" in config and config["max_workers"] is not None:
        ats_direct.MAX_WORKERS = max(1, int(config["max_workers"]))
        applied["max_workers"] = ats_direct.MAX_WORKERS

    title_inc = config.get("title_include_regex")
    if isinstance(title_inc, str) and title_inc.strip():
        ats_direct.TITLE_INCLUDE_RE = re.compile(title_inc.strip(), re.IGNORECASE)
        applied["title_include_regex"] = title_inc.strip()

    title_exc = config.get("title_exclude_regex")
    if isinstance(title_exc, str) and title_exc.strip():
        ats_direct.TITLE_EXCLUDE_RE = re.compile(title_exc.strip(), re.IGNORECASE)
        applied["title_exclude_regex"] = title_exc.strip()

    return applied


def emit_result_json(payload: dict[str, Any]) -> None:
    """Emit a single machine-readable summary line for Laravel's PythonRunner."""
    print(f"RESULT_JSON:{json.dumps(payload, separators=(',', ':'))}", flush=True)
