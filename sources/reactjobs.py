from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "React Jobs"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context, SOURCE_NAME, "https://reactjobs.io/", r"/job/|/jobs/", seen_urls
    )
