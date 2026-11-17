from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "Wellfound"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context, SOURCE_NAME, "https://wellfound.com/jobs", r"/jobs/\d+|/company/.+/jobs", seen_urls
    )
