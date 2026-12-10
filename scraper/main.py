import argparse
import json
from dataclasses import asdict
from datetime import datetime, timezone
from pathlib import Path

from dotenv import load_dotenv
from playwright.sync_api import sync_playwright

import browser_base
from config_loader import apply_ats_direct_overrides, emit_result_json, filter_job_posts, load_config
from models import JobPost
from sources import load_all_sources

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
JOBS_FILE = DATA_DIR / "jobs.json"


PROFILE_DIR = BASE_DIR / ".pw_profile"
USER_AGENT = (
    "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) "
    "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
)
# Sites behind Akamai/StepStone (e.g. Totaljobs) often reject Chromium's
# headless HTTP/2 fingerprint with net::ERR_HTTP2_PROTOCOL_ERROR.
CHROMIUM_LAUNCH_ARGS = [
    "--disable-blink-features=AutomationControlled",
    "--disable-http2",
    "--disable-quic",
]
BROWSER_CONTEXT_DEFAULTS = {
    "user_agent": USER_AGENT,
    "locale": "en-GB",
    "timezone_id": "Europe/London",
    "viewport": {"width": 1280, "height": 860},
    "extra_http_headers": {
        # Omit HeadlessChrome from client hints — that token alone triggers many WAFs.
        "sec-ch-ua": '"Chromium";v="131", "Not_A Brand";v="24"',
        "sec-ch-ua-mobile": "?0",
        "sec-ch-ua-platform": '"macOS"',
        "accept-language": "en-GB,en;q=0.9",
    },
}

AUTH_PORTALS = [
    ("BeBee US", "https://www.bebee.com/"),
    ("DailyRemote", "https://dailyremote.com/"),  
    ("DynamiteJobs", "https://www.dynamitejobs.com/"),
    ("ForwardDeploy", "https://www.forwarddeploy.com/"),
    ("FourDayWeek", "https://www.fourdayweek.com/"),
    ("HiringCafe", "https://hiring.cafe/"),
    ("HNHiring", "https://hnhiring.com/"),
    ("Jobright", "https://jobright.ai/"),
    ("ReactJobs", "https://reactjobs.co/"),
    ("TechJobsForGood", "https://techjobsforgood.com/"),
    ("TheMuse", "https://www.themuse.com/"),
    ("TotalJobs", "https://www.totaljobs.com/"),
    ("Wellfound", "https://wellfound.com/login"),
    ("Workable", "https://www.workable.com/"),
    ("WorkAtStartup", "https://workatastartup.com/"),
   
]


def _module_key(mod) -> str:
    return mod.__name__.rsplit(".", 1)[-1]


def _module_group(mod) -> str:
    if not getattr(mod, "REQUIRES_BROWSER", False):
        return "api"
    if getattr(mod, "REQUIRES_AUTH", False):
        return "auth_browser"
    return "public_browser"


def run_interactive_login():
    """Opens a visible persistent Chromium window to sign into gated job boards."""
    PROFILE_DIR.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as p:
        context = p.chromium.launch_persistent_context(
            user_data_dir=str(PROFILE_DIR),
            headless=False,
            args=CHROMIUM_LAUNCH_ARGS,
            **BROWSER_CONTEXT_DEFAULTS,
        )
        for idx, (name, url) in enumerate(AUTH_PORTALS):
            page = context.pages[0] if idx == 0 and context.pages else context.new_page()
            print(f"Opening {name}: {url}")
            page.goto(url, wait_until="domcontentloaded")

        input("\nComplete logins in the browser window, then press Enter here to save session & exit...")
        context.close()
        print(f"Session saved to {PROFILE_DIR}")


def main():
    parser = argparse.ArgumentParser(description="Multi-source job board aggregator")
    parser.add_argument(
        "--login",
        action="store_true",
        help="Launch visible browser with persistent profile to sign into Jobright, Wellfound, and HiringCafe",
    )
    parser.add_argument(
        "--headed",
        action="store_true",
        help="Run scraping with visible browser windows instead of headless mode",
    )
    parser.add_argument(
        "--source",
        action="append",
        dest="sources",
        default=None,
        help="Run only specific source module key(s), e.g. --source hnhiring --source themuse",
    )
    parser.add_argument(
        "--group",
        choices=("api", "public_browser", "auth_browser"),
        default=None,
        help="Run only sources belonging to a specific execution group",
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
        help="Write this run's scraped jobs to a dedicated JSON file instead of appending to data/jobs.json",
    )
    parser.add_argument(
        "--list-sources",
        action="store_true",
        help="Print available source modules as JSON and exit",
    )
    args = parser.parse_args()

    if args.login:
        run_interactive_login()
        return

    modules = load_all_sources()

    if args.list_sources:
        listing = [
            {
                "key": _module_key(m),
                "name": m.SOURCE_NAME,
                "group": _module_group(m),
                "requires_browser": bool(getattr(m, "REQUIRES_BROWSER", False)),
                "requires_auth": bool(getattr(m, "REQUIRES_AUTH", False)),
            }
            for m in modules
        ]
        print(json.dumps(listing, indent=2))
        return

    config = load_config(args.config)
    apply_ats_direct_overrides(config)
    browser_base.WAIT_FOR_USER = bool(args.headed)
    if browser_base.WAIT_FOR_USER:
        print("Headed mode: will highlight the page and wait for Yes before scraping.")

    if args.sources:
        requested = {s.strip().lower() for s in args.sources if s.strip()}
        modules = [m for m in modules if _module_key(m).lower() in requested]
        if not modules:
            raise SystemExit(f"No matching source modules found for: {', '.join(sorted(requested))}")
    elif args.group:
        modules = [m for m in modules if _module_group(m) == args.group]
    elif isinstance(config.get("enabled_sources"), list) and config["enabled_sources"]:
        enabled = {str(s).strip().lower() for s in config["enabled_sources"]}
        modules = [m for m in modules if _module_key(m).lower() in enabled]

    existing_jobs: list[dict] = []
    if args.output is None and JOBS_FILE.exists():
        try:
            payload = json.loads(JOBS_FILE.read_text(encoding="utf-8"))
            existing_jobs = payload.get("jobs", []) if isinstance(payload, dict) else []
        except Exception:
            existing_jobs = []

    seen_urls: set[str] = {j.get("url", "") for j in existing_jobs if j.get("url")}

    api_sources = [m for m in modules if _module_group(m) == "api"]
    public_browser_sources = [m for m in modules if _module_group(m) == "public_browser"]
    auth_browser_sources = [m for m in modules if _module_group(m) == "auth_browser"]

    collected: list[JobPost] = []
    errors: list[dict[str, str]] = []

    # 1. Run fast API-based sources
    for mod in api_sources:
        print(f"[API] Running {mod.SOURCE_NAME}...")
        try:
            items = mod.fetch(seen_urls)
            print(f"  + {len(items)} candidate jobs")
            collected.extend(items)
        except Exception as e:
            print(f"  ! {mod.SOURCE_NAME} failed: {e}")
            errors.append({"source": _module_key(mod), "error": str(e)})

    # 2. Run browser-based sources (persistent context for auth boards, clean context for public boards)
    if public_browser_sources or auth_browser_sources:
        with sync_playwright() as p:
            if auth_browser_sources:
                PROFILE_DIR.mkdir(parents=True, exist_ok=True)
                auth_context = p.chromium.launch_persistent_context(
                    user_data_dir=str(PROFILE_DIR),
                    headless=not args.headed,
                    args=CHROMIUM_LAUNCH_ARGS,
                    **BROWSER_CONTEXT_DEFAULTS,
                )
                try:
                    for mod in auth_browser_sources:
                        print(f"[AUTH-WEB] Running {mod.SOURCE_NAME}...")
                        try:
                            items = mod.fetch(seen_urls, context=auth_context)
                            print(f"  + {len(items)} candidate jobs")
                            collected.extend(items)
                        except Exception as e:
                            print(f"  ! {mod.SOURCE_NAME} failed: {e}")
                            errors.append({"source": _module_key(mod), "error": str(e)})
                finally:
                    auth_context.close()

            if public_browser_sources:
                browser = p.chromium.launch(
                    headless=not args.headed,
                    args=CHROMIUM_LAUNCH_ARGS,
                )
                public_context = browser.new_context(**BROWSER_CONTEXT_DEFAULTS)
                try:
                    for mod in public_browser_sources:
                        print(f"[WEB] Running {mod.SOURCE_NAME}...")
                        try:
                            items = mod.fetch(seen_urls, context=public_context)
                            print(f"  + {len(items)} candidate jobs")
                            collected.extend(items)
                        except Exception as e:
                            print(f"  ! {mod.SOURCE_NAME} failed: {e}")
                            errors.append({"source": _module_key(mod), "error": str(e)})
                finally:
                    public_context.close()
                    browser.close()

    # 3. Apply Laravel filter settings (when --config is provided) and deduplicate by URL
    if config:
        before_count = len(collected)
        collected = filter_job_posts(collected, config)
        print(f"Applied config filters: {len(collected)}/{before_count} jobs kept.")

    new_rows: list[dict] = []
    for job in collected:
        if not job.url or job.url in seen_urls:
            continue
        seen_urls.add(job.url)
        new_rows.append(asdict(job))

    generated_at = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")

    if args.output is not None:
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(
            json.dumps(
                {
                    "generated_at_utc": generated_at,
                    "sources": [_module_key(m) for m in modules],
                    "count": len(new_rows),
                    "jobs": new_rows,
                },
                indent=2,
            )
            + "\n",
            encoding="utf-8",
        )
        print(f"\nFinished. Wrote {len(new_rows)} jobs to {args.output}.")
        output_path = str(args.output)
    else:
        DATA_DIR.mkdir(parents=True, exist_ok=True)
        all_jobs = existing_jobs + new_rows
        JOBS_FILE.write_text(
            json.dumps(
                {
                    "generated_at_utc": generated_at,
                    "count": len(all_jobs),
                    "jobs": all_jobs,
                },
                indent=2,
            )
            + "\n",
            encoding="utf-8",
        )
        print(f"\nFinished. Saved {len(new_rows)} net-new jobs to {JOBS_FILE} ({len(all_jobs)} total).")
        output_path = str(JOBS_FILE)

    emit_result_json(
        {
            "type": "aggregate_source",
            "sources_run": len(modules),
            "items_scanned": len(modules),
            "jobs_found": len(new_rows),
            "output_path": output_path,
            "errors": errors,
        }
    )


if __name__ == "__main__":
    main()
