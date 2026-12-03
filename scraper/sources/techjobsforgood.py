from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "TechJobsForGood"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context,
        SOURCE_NAME,
        "https://techjobsforgood.com/jobs?term=senior+software+engineer&location=United+States",
        r"/job/",
        seen_urls,
    )
