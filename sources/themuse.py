import requests
from models import JobPost

SOURCE_NAME = "The Muse"
REQUIRES_BROWSER = False


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    resp = requests.get(
        "https://www.themuse.com/api/public/jobs",
        params={"category": "Software Engineering", "page": 0, "descending": "true"},
        timeout=20,
    )
    resp.raise_for_status()
    posts = []
    for item in resp.json().get("results", [])[:20]:
        url = item.get("refs", {}).get("landing_page", "")
        if not url or url in seen_urls:
            continue
        locs = [l.get("name", "") for l in item.get("locations", [])]
        posts.append(
            JobPost(
                source=SOURCE_NAME,
                external_id=str(item.get("id", "")),
                title=item.get("name", ""),
                company=item.get("company", {}).get("name", ""),
                url=url,
                location=", ".join(locs),
                work_arrangement="Remote" if any("remote" in l.lower() for l in locs) else "",
                posted_at=item.get("publication_date", ""),
                employment_type=item.get("type", ""),
                description=item.get("contents", ""),
            )
        )
    return posts
