from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "Totaljobs"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context,
        SOURCE_NAME,
        "https://www.totaljobs.com/jobs/software-engineer?sort=2",
        r"/job/",
        seen_urls,
    )
