import json
import re
import time
from urllib.parse import urljoin

from bs4 import BeautifulSoup
from playwright.sync_api import BrowserContext

from models import JobPost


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


def scrape_board_with_playwright(
    context: BrowserContext,
    source_name: str,
    board_url: str,
    link_pattern: str,
    seen_urls: set[str],
    max_jobs: int = 15,
) -> list[JobPost]:
    """
    Open a job board in Playwright, walk listing + detail pages, and capture
    JobPost rows from links / JSON-LD / intercepted JSON responses.
    """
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
