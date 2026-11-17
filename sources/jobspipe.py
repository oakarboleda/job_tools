import os
import time
import requests
from models import JobPost

SOURCE_NAME = "JobsPipe API"
REQUIRES_BROWSER = False
ENDPOINT = "https://api.jobspipe.dev/v1/jobs/search"


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    api_key = os.getenv("JOBSPIPE_API_KEY", "").strip()
    if not api_key:
        print("  - Skipping JobsPipe (JOBSPIPE_API_KEY not set)")
        return []

    headers = {
        "Authorization": f"Bearer {api_key}",
        "Content-Type": "application/json",
    }
    payload = {
        "job_title_or": ["software engineer", "senior software engineer", "full stack engineer"],
        "skills_or": ["python", "typescript", "react", "node.js"],
        "job_country_code_or": ["US"],
        "remote": True,
        "employer_type_or": ["employer"],
        "posted_at_max_age_days": 1,
        "max_ghost_score": 40,
        "limit": 50,
    }

    posts: list[JobPost] = []
    cursor = None

    while len(posts) < 100:
        body = {**payload, **({"cursor": cursor} if cursor else {})}
        resp = requests.post(ENDPOINT, headers=headers, json=body, timeout=30)
        if resp.status_code == 429:
            time.sleep(int(resp.headers.get("Retry-After", 2)))
            continue
        resp.raise_for_status()

        data = resp.json()
        meta = data.get("metadata") or {}
        jobs = data.get("data") or []

        for j in jobs:
            url = j.get("url") or j.get("apply_url") or ""
            if not url or url in seen_urls:
                continue
            sal = j.get("salary") or {}
            comp = ""
            if isinstance(sal, dict) and (sal.get("min") or sal.get("max")):
                comp = f"{sal.get('currency', '')} {sal.get('min', '')}-{sal.get('max', '')} {sal.get('period', '')}".strip()

            posts.append(
                JobPost(
                    source=SOURCE_NAME,
                    external_id=str(j.get("id", "")),
                    title=j.get("job_title") or j.get("title") or "",
                    company=j.get("company") or "",
                    url=url,
                    location=j.get("location") or "",
                    work_arrangement="Remote" if j.get("remote") else "",
                    seniority=j.get("job_seniority") or "",
                    employment_type=j.get("employment_type") or "",
                    posted_at=j.get("posted_at") or "",
                    compensation=comp,
                    ghost_score=str(j.get("ghost_score", "")),
                    description=j.get("description") or "",
                )
            )

        cursor = meta.get("next_cursor")
        if not cursor or not jobs:
            break

    return posts
