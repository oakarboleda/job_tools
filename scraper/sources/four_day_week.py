from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "4-Day Week Jobs"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context,
        SOURCE_NAME,
        "https://4dayweek.io/remote-jobs/engineering",
        r"/job/|/remote-job/",
        seen_urls,
    )
