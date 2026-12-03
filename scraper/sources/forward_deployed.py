from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "Forward Deployed Engineer Jobs"
REQUIRES_BROWSER = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context,
        SOURCE_NAME,
        "https://forwardeployedjobs.com/",
        r"/job/|/jobs/|greenhouse\.io|lever\.co|ashbyhq\.com",
        seen_urls,
    )
