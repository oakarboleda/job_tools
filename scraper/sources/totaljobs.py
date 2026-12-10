import re

from browser_base import scrape_board_with_playwright
from config_loader import search_keywords
from models import JobPost

SOURCE_NAME = "Totaljobs"
REQUIRES_BROWSER = True


def _slugify(keyword: str) -> str:
    slug = re.sub(r"[^a-z0-9]+", "-", keyword.lower()).strip("-")
    return slug or "software-engineer"


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    posts: list[JobPost] = []
    local_seen = set(seen_urls)

    for keyword in search_keywords():
        found = scrape_board_with_playwright(
            context,
            SOURCE_NAME,
            f"https://www.totaljobs.com/jobs/{_slugify(keyword)}?sort=2",
            r"/job/",
            local_seen,
        )
        for job in found:
            if job.url in local_seen:
                continue
            local_seen.add(job.url)
            posts.append(job)

    return posts
