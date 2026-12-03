from models import JobPost

SOURCE_NAME = "The Muse"
REQUIRES_BROWSER = False

# The Muse retired /api/public/jobs (docs now redirect to /about). Site-wide
# Cloudflare managed challenges return HTTP 403 for API and search alike.
ENABLED = False


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    if not ENABLED:
        print("  - Skipping The Muse (public API retired; Cloudflare challenge)")
        return []
    return []
