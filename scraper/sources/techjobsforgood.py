from urllib.parse import quote_plus

from browser_base import scrape_board_with_playwright
from config_loader import search_keywords
from models import JobPost

SOURCE_NAME = "TechJobsForGood"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    posts: list[JobPost] = []
    local_seen = set(seen_urls)

    for keyword in search_keywords():
        term = quote_plus(keyword)
        found = scrape_board_with_playwright(
            context,
            SOURCE_NAME,
            f"https://techjobsforgood.com/jobs?term={term}&location=United+States",
            r"/job/",
            local_seen,
        )
        for job in found:
            if job.url in local_seen:
                continue
            local_seen.add(job.url)
            posts.append(job)

    return posts
