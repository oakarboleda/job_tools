import argparse
import json
from dataclasses import asdict
from datetime import datetime, timezone
from pathlib import Path

from dotenv import load_dotenv
from playwright.sync_api import sync_playwright

from models import JobPost
from sources import load_all_sources

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
JOBS_FILE = DATA_DIR / "jobs.json"
load_dotenv(BASE_DIR / ".env")

PROFILE_DIR = BASE_DIR / ".pw_profile"
USER_AGENT = (
    "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) "
    "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
)

AUTH_PORTALS = [
    ("Jobright", "https://jobright.ai/"),
    ("Wellfound", "https://wellfound.com/login"),
    ("HiringCafe", "https://hiring.cafe/"),
]


def run_interactive_login():
    """Opens a visible persistent Chromium window to sign into gated job boards."""
    PROFILE_DIR.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as p:
        context = p.chromium.launch_persistent_context(
            user_data_dir=str(PROFILE_DIR),
            headless=False,
            user_agent=USER_AGENT,
            viewport={"width": 1280, "height": 860},
            args=["--disable-blink-features=AutomationControlled"],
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
    args = parser.parse_args()

    if args.login:
        run_interactive_login()
        return

    existing_jobs: list[dict] = []
    if JOBS_FILE.exists():
        try:
            payload = json.loads(JOBS_FILE.read_text(encoding="utf-8"))
            existing_jobs = payload.get("jobs", []) if isinstance(payload, dict) else []
        except Exception:
            existing_jobs = []

    seen_urls: set[str] = {j.get("url", "") for j in existing_jobs if j.get("url")}
    modules = load_all_sources()

    api_sources = [m for m in modules if not getattr(m, "REQUIRES_BROWSER", False)]
    public_browser_sources = [
        m
        for m in modules
        if getattr(m, "REQUIRES_BROWSER", False) and not getattr(m, "REQUIRES_AUTH", False)
    ]
    auth_browser_sources = [
        m
        for m in modules
        if getattr(m, "REQUIRES_BROWSER", False) and getattr(m, "REQUIRES_AUTH", False)
    ]

    collected: list[JobPost] = []

    # 1. Run fast API-based sources
    for mod in api_sources:
        print(f"[API] Running {mod.SOURCE_NAME}...")
        try:
            items = mod.fetch(seen_urls)
            print(f"  + {len(items)} candidate jobs")
            collected.extend(items)
        except Exception as e:
            print(f"  ! {mod.SOURCE_NAME} failed: {e}")

    # 2. Run browser-based sources (persistent context for auth boards, clean context for public boards)
    if public_browser_sources or auth_browser_sources:
        with sync_playwright() as p:
            if auth_browser_sources:
                PROFILE_DIR.mkdir(parents=True, exist_ok=True)
                auth_context = p.chromium.launch_persistent_context(
                    user_data_dir=str(PROFILE_DIR),
                    headless=not args.headed,
                    user_agent=USER_AGENT,
                    args=["--disable-blink-features=AutomationControlled"],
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
                finally:
                    auth_context.close()

            if public_browser_sources:
                browser = p.chromium.launch(headless=not args.headed)
                public_context = browser.new_context(user_agent=USER_AGENT)
                try:
                    for mod in public_browser_sources:
                        print(f"[WEB] Running {mod.SOURCE_NAME}...")
                        try:
                            items = mod.fetch(seen_urls, context=public_context)
                            print(f"  + {len(items)} candidate jobs")
                            collected.extend(items)
                        except Exception as e:
                            print(f"  ! {mod.SOURCE_NAME} failed: {e}")
                finally:
                    public_context.close()
                    browser.close()

    # 3. Deduplicate by URL and append net-new jobs to data/jobs.json
    new_rows: list[dict] = []
    for job in collected:
        if not job.url or job.url in seen_urls:
            continue
        seen_urls.add(job.url)
        new_rows.append(asdict(job))

    DATA_DIR.mkdir(parents=True, exist_ok=True)
    all_jobs = existing_jobs + new_rows
    JOBS_FILE.write_text(
        json.dumps(
            {
                "generated_at_utc": datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S"),
                "count": len(all_jobs),
                "jobs": all_jobs,
            },
            indent=2,
        )
        + "\n",
        encoding="utf-8",
    )
    print(f"\nFinished. Saved {len(new_rows)} net-new jobs to {JOBS_FILE} ({len(all_jobs)} total).")


if __name__ == "__main__":
    main()