from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "Dynamite Jobs"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context,
        SOURCE_NAME,
        "https://dynamitejobs.com/remote-jobs?category=developer-engineer",
        r"/company/.+/remote-job/",
        seen_urls,
    )
