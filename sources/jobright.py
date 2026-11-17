# sources/jobright.py
from browser_base import scrape_board_with_playwright
from models import JobPost

SOURCE_NAME = "Jobright"
REQUIRES_BROWSER = True
REQUIRES_AUTH = True


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    return scrape_board_with_playwright(
        context, SOURCE_NAME, "https://jobright.ai/jobs/recommend", r"/jobs/info/", seen_urls
    )
