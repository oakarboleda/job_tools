import json
import re
import time
from urllib.parse import urljoin, urlsplit, urlunsplit

from bs4 import BeautifulSoup
from playwright.sync_api import BrowserContext

from models import JobPost

# Set by main.py when --headed so scrapes pause for cookies / login / challenges.
WAIT_FOR_USER = False


def _site_home_url(url: str) -> str | None:
    """Return https://www.example.com/ for a board URL when it differs from the path."""
    parts = urlsplit(url)
    if not parts.scheme or not parts.netloc:
        return None
    home = urlunsplit((parts.scheme, parts.netloc, "/", "", ""))
    normalized = url.rstrip("/") + ("/" if url.endswith("/") or parts.path in ("", "/") else "")
    if home.rstrip("/") == url.rstrip("/"):
        return None
    if normalized.rstrip("/") == home.rstrip("/"):
        return None
    return home


def _extract_json_ld(soup: BeautifulSoup) -> dict:
    for script in soup.find_all("script", type="application/ld+json"):
        try:
            payload = json.loads(script.string or "")
        except json.JSONDecodeError:
            continue
        stack = payload if isinstance(payload, list) else [payload]
        while stack:
            node = stack.pop(0)
            if not isinstance(node, dict):
                continue
            if "@graph" in node and isinstance(node["@graph"], list):
                stack.extend(node["@graph"])
                continue
            if node.get("@type") == "JobPosting":
                org = node.get("hiringOrganization") or {}
                company = org.get("name", "") if isinstance(org, dict) else str(org)
                loc = node.get("jobLocation") or {}
                if isinstance(loc, list) and loc:
                    loc = loc[0]
                addr = loc.get("address", {}) if isinstance(loc, dict) else {}
                location = ", ".join(
                    filter(
                        None,
                        [
                            addr.get("addressLocality", ""),
                            addr.get("addressRegion", ""),
                            addr.get("addressCountry", ""),
                        ],
                    )
                )
                salary = ""
                base_sal = node.get("baseSalary")
                if isinstance(base_sal, dict):
                    val = base_sal.get("value", {})
                    if isinstance(val, dict):
                        lo, hi = val.get("minValue", ""), val.get("maxValue", "")
                        if lo or hi:
                            salary = f"{base_sal.get('currency', '')} {lo}-{hi} {val.get('unitText', '')}".strip()
                return {
                    "title": node.get("title", ""),
                    "company": company,
                    "location": location,
                    "work_arrangement": node.get("jobLocationType", ""),
                    "posted_at": node.get("datePosted", ""),
                    "compensation": salary,
                    "employment_type": str(node.get("employmentType", "")),
                    "description": node.get("description", ""),
                }
    return {}


def _scroll_listing(page, passes: int = 4) -> None:
    """Scroll the board page so lazy-loaded job cards appear before capture."""
    for _ in range(max(1, passes)):
        page.evaluate("window.scrollBy(0, Math.max(600, window.innerHeight * 0.9))")
        page.wait_for_timeout(700)
    page.evaluate("window.scrollTo(0, 0)")
    page.wait_for_timeout(400)


_RETRYABLE_NAV_ERRORS = (
    "ERR_HTTP2_PROTOCOL_ERROR",
    "ERR_QUIC_PROTOCOL_ERROR",
    "ERR_CONNECTION_RESET",
    "ERR_CONNECTION_CLOSED",
    "ERR_NETWORK_CHANGED",
    "ERR_TIMED_OUT",
    "Timeout",
)


def _goto_with_retries(page, url: str, *, timeout: int = 35000, attempts: int = 3) -> None:
    """Navigate with short retries for flaky HTTP/2 / bot-edge protocol failures."""
    last_error: Exception | None = None
    for attempt in range(1, attempts + 1):
        try:
            page.goto(url, wait_until="domcontentloaded", timeout=timeout)
            return
        except Exception as exc:  # noqa: BLE001 - surface final failure to caller
            last_error = exc
            message = str(exc)
            retryable = any(token in message for token in _RETRYABLE_NAV_ERRORS)
            if not retryable or attempt >= attempts:
                raise
            wait_ms = 800 * attempt
            print(f"    ! navigation retry {attempt}/{attempts} after {message.splitlines()[0]}")
            page.wait_for_timeout(wait_ms)
    if last_error is not None:
        raise last_error


def _wait_for_user_continue(page, source_name: str, timeout_ms: int = 10 * 60 * 1000) -> None:
    """
    Highlight the page and pause until the user clicks Yes.
    Used in headed mode so cookies / login / challenges can be completed first.
    """
    print(f"    → [{source_name}] waiting for Yes in the highlighted browser panel…")
    try:
        page.evaluate(
            """() => {
                const existing = document.getElementById('careersift-continue-root');
                if (existing) existing.remove();
                const root = document.createElement('div');
                root.id = 'careersift-continue-root';
                root.setAttribute('role', 'alertdialog');
                root.style.cssText = [
                    'position:fixed', 'inset:0', 'z-index:2147483647', 'display:flex',
                    'align-items:flex-end', 'justify-content:center', 'padding:20px',
                    'background:rgba(15,23,42,0.45)', 'box-sizing:border-box'
                ].join(';');
                const panel = document.createElement('div');
                panel.style.cssText = [
                    'width:min(560px,100%)', 'display:flex', 'flex-direction:column', 'gap:12px',
                    'padding:16px', 'border-radius:14px', 'border:3px solid #f59e0b',
                    'background:#fffbeb', 'color:#78350f', 'font:600 14px/1.45 system-ui,sans-serif',
                    'box-shadow:0 0 0 4px rgba(251,191,36,0.35), 0 18px 40px rgba(0,0,0,.25)'
                ].join(';');
                panel.innerHTML = [
                    '<div style="font-size:16px">Confirm scrape?</div>',
                    '<div style="font-weight:500;opacity:.9">Finish cookies / login / checks on this page, then choose Yes to start scraping.</div>'
                ].join('');
                const actions = document.createElement('div');
                actions.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap';
                const yes = document.createElement('button');
                yes.id = 'careersift-continue-btn';
                yes.type = 'button';
                yes.textContent = 'Yes';
                yes.style.cssText = [
                    'cursor:pointer', 'border:0', 'border-radius:8px', 'padding:10px 18px', 'min-width:88px',
                    'background:#b45309', 'color:#fff', 'font:700 14px system-ui,sans-serif'
                ].join(';');
                const no = document.createElement('button');
                no.id = 'careersift-cancel-btn';
                no.type = 'button';
                no.textContent = 'No';
                no.style.cssText = [
                    'cursor:pointer', 'border:1px solid #d97706', 'border-radius:8px', 'padding:10px 18px',
                    'min-width:88px', 'background:#fff', 'color:#92400e', 'font:700 14px system-ui,sans-serif'
                ].join(';');
                yes.addEventListener('click', () => root.setAttribute('data-decision', 'yes'), { once: true });
                no.addEventListener('click', () => root.setAttribute('data-decision', 'no'), { once: true });
                actions.appendChild(yes);
                actions.appendChild(no);
                panel.appendChild(actions);
                root.appendChild(panel);
                document.documentElement.appendChild(root);
            }"""
        )
        page.wait_for_function(
            """() => {
                const root = document.getElementById('careersift-continue-root');
                const value = root && root.getAttribute('data-decision');
                return value === 'yes' || value === 'no';
            }""",
            timeout=timeout_ms,
        )
        choice = page.evaluate(
            """() => {
                const root = document.getElementById('careersift-continue-root');
                return root ? root.getAttribute('data-decision') : 'yes';
            }"""
        )
        page.evaluate(
            """() => {
                const root = document.getElementById('careersift-continue-root');
                if (root) root.remove();
            }"""
        )
        if choice != "yes":
            raise RuntimeError(f"{source_name}: user declined scrape confirmation")
        print(f"    → [{source_name}] user confirmed Yes")
    except RuntimeError:
        raise
    except Exception as exc:  # noqa: BLE001 - don't abort the scrape if the banner can't attach
        print(f"    ! [{source_name}] user-wait skipped ({exc})")


def scrape_board_with_playwright(
    context: BrowserContext,
    source_name: str,
    board_url: str,
    link_pattern: str,
    seen_urls: set[str],
    max_jobs: int = 15,
    wait_for_user: bool | None = None,
) -> list[JobPost]:
    """
    Open a job board in Playwright, walk listing + detail pages, and capture
    JobPost rows from links / JSON-LD / intercepted JSON responses.
    """
    if wait_for_user is None:
        wait_for_user = WAIT_FOR_USER
    results: list[JobPost] = []
    intercepted: list[dict] = []
    page = context.new_page()

    def on_response(resp):
        try:
            if resp.status == 200 and "json" in resp.headers.get("content-type", ""):
                if any(k in resp.url.lower() for k in ("job", "search", "recommend", "algolia", "graphql")):
                    data = resp.json()
                    if isinstance(data, dict):
                        for key in ("results", "jobs", "hits", "data", "items"):
                            items = data.get(key)
                            if isinstance(items, list) and items and isinstance(items[0], dict):
                                intercepted.extend(items)
        except Exception:
            pass

    page.on("response", on_response)

    try:
        # Warm the origin first (https://www.place.com/) so bot edges / cookies settle
        # before the deeper jobs listing path.
        home_url = _site_home_url(board_url)
        if home_url:
            print(f"    → [{source_name}] opening site home {home_url}")
            try:
                _goto_with_retries(page, home_url, timeout=25000, attempts=2)
                page.wait_for_timeout(1200)
            except Exception as exc:  # noqa: BLE001 - continue to listing anyway
                print(f"    ! [{source_name}] site home failed ({exc}); continuing to listing")

        if wait_for_user:
            _wait_for_user_continue(page, source_name)

        print(f"    → [{source_name}] opening {board_url}")
        _goto_with_retries(page, board_url, timeout=35000)
        try:
            page.wait_for_load_state("networkidle", timeout=8000)
        except Exception:
            page.wait_for_timeout(2500)

        _scroll_listing(page)

        soup = BeautifulSoup(page.content(), "html.parser")
        regex = re.compile(link_pattern, re.IGNORECASE)
        candidates: list[str] = []
        local_seen = set()

        for a in soup.find_all("a", href=True):
            full_url = urljoin(board_url, a["href"].strip()).split("#")[0]
            if full_url == board_url or full_url in local_seen or full_url in seen_urls:
                continue
            if regex.search(full_url):
                local_seen.add(full_url)
                candidates.append(full_url)

        print(f"    → [{source_name}] found {len(candidates)} listing links")

        for job_url in candidates[:max_jobs]:
            try:
                print(f"    → [{source_name}] detail {job_url}")
                _goto_with_retries(page, job_url, timeout=25000)
                page.wait_for_timeout(1200)
                detail_soup = BeautifulSoup(page.content(), "html.parser")
                ld = _extract_json_ld(detail_soup)

                title = ld.get("title") or (
                    detail_soup.find("h1").get_text(" ", strip=True)
                    if detail_soup.find("h1")
                    else ""
                )
                if not title:
                    continue

                desc = ld.get("description") or (
                    (detail_soup.find("main") or detail_soup.body).get_text(" ", strip=True)
                    if detail_soup.body
                    else ""
                )

                results.append(
                    JobPost(
                        source=source_name,
                        title=title,
                        company=ld.get("company") or source_name,
                        url=job_url,
                        location=ld.get("location", ""),
                        work_arrangement=ld.get("work_arrangement", ""),
                        employment_type=ld.get("employment_type", ""),
                        posted_at=ld.get("posted_at", ""),
                        compensation=ld.get("compensation", ""),
                        description=desc,
                    )
                )
                time.sleep(1.0)
            except Exception as e:
                print(f"    ! [{source_name}] failed detail {job_url}: {e}")

        # Fallback to intercepted SPA JSON payloads if no <a> links matched
        if not results and intercepted:
            print(f"    → [{source_name}] falling back to {len(intercepted)} intercepted JSON jobs")
            for item in intercepted[:max_jobs]:
                title = item.get("title") or item.get("job_title") or item.get("name") or ""
                job_url = item.get("url") or item.get("apply_url") or item.get("job_url") or board_url
                if not title or job_url in seen_urls:
                    continue
                comp = item.get("company")
                company = comp.get("name", "") if isinstance(comp, dict) else str(comp or item.get("company_name", source_name))
                results.append(
                    JobPost(
                        source=source_name,
                        title=title,
                        company=company,
                        url=job_url,
                        external_id=str(item.get("id", "")),
                        location=str(item.get("location", "")),
                        posted_at=str(item.get("posted_at") or item.get("created_at") or ""),
                        compensation=str(item.get("salary") or item.get("compensation") or ""),
                        description=str(item.get("description") or ""),
                    )
                )
    finally:
        page.close()

    return results
