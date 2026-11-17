import requests
from bs4 import BeautifulSoup
from models import JobPost

SOURCE_NAME = "HNHIRING / HN Who is Hiring"
REQUIRES_BROWSER = False


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    search = requests.get(
        "https://hn.algolia.com/api/v1/search_by_date",
        params={"query": "Ask HN: Who is hiring?", "tags": "story,author_whoishiring", "hitsPerPage": 1},
        timeout=20,
    ).json()
    hits = search.get("hits", [])
    if not hits:
        return []

    story = requests.get(f"https://hn.algolia.com/api/v1/items/{hits[0]['objectID']}", timeout=20).json()
    posts = []
    for c in story.get("children", [])[:25]:
        text = c.get("text") or ""
        cid = c.get("id")
        url = f"https://news.ycombinator.com/item?id={cid}"
        if not text or url in seen_urls:
            continue
        first_line = BeautifulSoup(text, "html.parser").get_text("\n").splitlines()[0]
        parts = [p.strip() for p in first_line.split("|")]
        posts.append(
            JobPost(
                source=SOURCE_NAME,
                external_id=str(cid),
                title=parts[1] if len(parts) > 1 else "Software Engineer",
                company=parts[0] if parts else "HN Company",
                url=url,
                location=parts[2] if len(parts) > 2 else "",
                work_arrangement="Remote" if "remote" in first_line.lower() else "",
                posted_at=c.get("created_at", ""),
                description=text,
            )
        )
    return posts