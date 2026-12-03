# ============================================================
# WORKABLE (public XML feed, no company list)
# ============================================================
#
# Workable publishes one XML feed with the postings of all its customers:
#   https://www.workable.com/boards/workable.xml
#   <source><job><title/><date/><referencenumber/><url/><company/><city/>
#     <state/><country/><remote/><description/>...<category/><website/></job>
#   ...</source>
# It is rebuilt every hour and documented for job boards:
#   https://help.workable.com/hc/en-us/articles/4420464031767
# So Workable needs no company list: the feed itself says which companies have
# postings today.
#
# The feed is large (about 870 MB of XML, served as gzip), so it is parsed as a
# stream with iterparse, one <job> at a time. Workable answers a second full
# download within one hour with HTTP 429, so it is fetched once per run.
#
# A posting with several locations has one <job> per location, all with the
# same <url>. These rows are folded into one job. Workable asks that the <url>
# values are not changed, because it uses them to attribute candidates.

import re
import xml.etree.ElementTree as ET
from datetime import datetime, timedelta, timezone
from email.utils import parsedate_to_datetime

import requests

from models import JobPost, normalize_date

SOURCE_NAME = "Workable"
REQUIRES_BROWSER = False

WORKABLE_FEED_URL = "https://www.workable.com/boards/workable.xml"
# (connect, read) timeouts; the read timeout applies between received chunks.
WORKABLE_TIMEOUT = (30, 300)

MAX_POST_AGE_DAYS = 3
REMOTE_ONLY = True  # Set True to drop hybrid/on-site US roles and keep only Remote US roles

# ISO 3166 code -> English country name so a country in the location text
# reads consistently. Codes not listed fall back to the raw country code.
WORKABLE_COUNTRY_NAMES = {
    "AF": "Afghanistan", "AL": "Albania", "DZ": "Algeria", "AS": "American Samoa",
    "AD": "Andorra", "AO": "Angola", "AI": "Anguilla", "AQ": "Antarctica",
    "AG": "Antigua and Barbuda", "AR": "Argentina", "AM": "Armenia", "AW": "Aruba",
    "AU": "Australia", "AT": "Austria", "AZ": "Azerbaijan", "BS": "Bahamas",
    "BH": "Bahrain", "BD": "Bangladesh", "BB": "Barbados", "BY": "Belarus",
    "BE": "Belgium", "BZ": "Belize", "BJ": "Benin", "BM": "Bermuda",
    "BT": "Bhutan", "BO": "Bolivia", "BA": "Bosnia and Herzegovina", "BW": "Botswana",
    "BR": "Brazil", "IO": "British Indian Ocean Territory", "VG": "British Virgin Islands",
    "BN": "Brunei", "BG": "Bulgaria", "BF": "Burkina Faso", "BI": "Burundi",
    "KH": "Cambodia", "CM": "Cameroon", "CA": "Canada", "CV": "Cape Verde",
    "KY": "Cayman Islands", "CF": "Central African Republic", "TD": "Chad", "CL": "Chile",
    "CN": "China", "CX": "Christmas Island", "CC": "Cocos Islands", "CO": "Colombia",
    "KM": "Comoros", "CK": "Cook Islands", "CR": "Costa Rica", "HR": "Croatia",
    "CU": "Cuba", "CW": "Curacao", "CY": "Cyprus", "CZ": "Czech Republic",
    "CD": "Democratic Republic of the Congo", "DK": "Denmark", "DJ": "Djibouti",
    "DM": "Dominica", "DO": "Dominican Republic", "EC": "Ecuador", "EG": "Egypt",
    "SV": "El Salvador", "GQ": "Equatorial Guinea", "ER": "Eritrea", "EE": "Estonia",
    "ET": "Ethiopia", "FK": "Falkland Islands", "FO": "Faroe Islands", "FJ": "Fiji",
    "FI": "Finland", "FR": "France", "GF": "French Guiana", "PF": "French Polynesia",
    "GA": "Gabon", "GM": "Gambia", "GE": "Georgia", "DE": "Germany", "GH": "Ghana",
    "GI": "Gibraltar", "GR": "Greece", "GL": "Greenland", "GD": "Grenada",
    "GU": "Guam", "GT": "Guatemala", "GG": "Guernsey", "GN": "Guinea",
    "GW": "Guinea-Bissau", "GY": "Guyana", "HT": "Haiti", "HN": "Honduras",
    "HK": "Hong Kong", "HU": "Hungary", "IS": "Iceland", "IN": "India",
    "ID": "Indonesia", "IR": "Iran", "IQ": "Iraq", "IE": "Ireland",
    "IM": "Isle of Man", "IL": "Israel", "IT": "Italy", "CI": "Ivory Coast",
    "JM": "Jamaica", "JP": "Japan", "JE": "Jersey", "JO": "Jordan",
    "KZ": "Kazakhstan", "KE": "Kenya", "KI": "Kiribati", "XK": "Kosovo",
    "KW": "Kuwait", "KG": "Kyrgyzstan", "LA": "Laos", "LV": "Latvia",
    "LB": "Lebanon", "LS": "Lesotho", "LR": "Liberia", "LY": "Libya",
    "LI": "Liechtenstein", "LT": "Lithuania", "LU": "Luxembourg", "MO": "Macau",
    "MK": "Macedonia", "MG": "Madagascar", "MW": "Malawi", "MY": "Malaysia",
    "MV": "Maldives", "ML": "Mali", "MT": "Malta", "MH": "Marshall Islands",
    "MR": "Mauritania", "MU": "Mauritius", "YT": "Mayotte", "MX": "Mexico",
    "FM": "Micronesia", "MD": "Moldova", "MC": "Monaco", "MN": "Mongolia",
    "ME": "Montenegro", "MS": "Montserrat", "MA": "Morocco", "MZ": "Mozambique",
    "MM": "Myanmar", "NA": "Namibia", "NR": "Nauru", "NP": "Nepal",
    "NL": "Netherlands", "NC": "New Caledonia", "NZ": "New Zealand", "NI": "Nicaragua",
    "NE": "Niger", "NG": "Nigeria", "NU": "Niue", "KP": "North Korea",
    "MP": "Northern Mariana Islands", "NO": "Norway", "OM": "Oman", "PK": "Pakistan",
    "PW": "Palau", "PS": "Palestine", "PA": "Panama", "PG": "Papua New Guinea",
    "PY": "Paraguay", "PE": "Peru", "PH": "Philippines", "PL": "Poland",
    "PT": "Portugal", "PR": "Puerto Rico", "QA": "Qatar", "CG": "Republic of the Congo",
    "RE": "Reunion", "RO": "Romania", "RU": "Russia", "RW": "Rwanda",
    "BL": "Saint Barthelemy", "SH": "Saint Helena", "KN": "Saint Kitts and Nevis",
    "LC": "Saint Lucia", "MF": "Saint Martin", "PM": "Saint Pierre and Miquelon",
    "VC": "Saint Vincent and the Grenadines", "WS": "Samoa", "SM": "San Marino",
    "ST": "Sao Tome and Principe", "SA": "Saudi Arabia", "SN": "Senegal", "RS": "Serbia",
    "SC": "Seychelles", "SL": "Sierra Leone", "SG": "Singapore", "SX": "Sint Maarten",
    "SK": "Slovakia", "SI": "Slovenia", "SB": "Solomon Islands", "SO": "Somalia",
    "ZA": "South Africa", "KR": "South Korea", "SS": "South Sudan", "ES": "Spain",
    "LK": "Sri Lanka", "SD": "Sudan", "SR": "Suriname", "SZ": "Swaziland",
    "SE": "Sweden", "CH": "Switzerland", "SY": "Syria", "TW": "Taiwan",
    "TJ": "Tajikistan", "TZ": "Tanzania", "TH": "Thailand", "TL": "Timor-Leste",
    "TG": "Togo", "TK": "Tokelau", "TO": "Tonga", "TT": "Trinidad and Tobago",
    "TN": "Tunisia", "TR": "Turkey", "TM": "Turkmenistan", "TC": "Turks and Caicos Islands",
    "TV": "Tuvalu", "VI": "U.S. Virgin Islands", "UG": "Uganda", "UA": "Ukraine",
    "AE": "United Arab Emirates", "GB": "United Kingdom", "UK": "United Kingdom",
    "US": "United States", "USA": "United States", "UY": "Uruguay", "UZ": "Uzbekistan",
    "VU": "Vanuatu", "VA": "Vatican City", "VE": "Venezuela", "VN": "Vietnam",
    "WF": "Wallis and Futuna", "EH": "Western Sahara", "YE": "Yemen", "ZM": "Zambia",
    "ZW": "Zimbabwe"
}

TITLE_INCLUDE_RE = re.compile(
    r"\b(software|full[- ]?stack|back[- ]?end|front[- ]?end|platform|systems|infrastructure|distributed|web|product|staff|principal|founding)\b.*\b(engineer|developer|architect)\b"
    r"|\b(swe|sde)\b",
    re.IGNORECASE,
)
TITLE_EXCLUDE_RE = re.compile(
    r"\b(intern|internship|qa|quality assurance|test engineer|sales engineer|solutions engineer|customer|support|recruiter|manager|director|vp)\b",
    re.IGNORECASE,
)

NON_US_LOCATION_RE = re.compile(
    r"\b("
    r"canada|toronto|vancouver|montreal|ottawa|calgary|"
    r"united kingdom|uk|england|london|manchester|edinburgh|scotland|ireland|dublin|"
    r"germany|berlin|munich|hamburg|frankfurt|france|paris|lyon|spain|madrid|barcelona|"
    r"netherlands|amsterdam|rotterdam|sweden|stockholm|poland|warsaw|krakow|"
    r"portugal|lisbon|porto|italy|milan|rome|switzerland|zurich|geneva|"
    r"austria|vienna|belgium|brussels|denmark|copenhagen|norway|oslo|finland|helsinki|"
    r"czech|prague|romania|bucharest|ukraine|kyiv|estonia|tallinn|lithuania|vilnius|"
    r"india|bengaluru|bangalore|hyderabad|pune|mumbai|delhi|chennai|gurgaon|noida|"
    r"australia|sydney|melbourne|brisbane|new zealand|auckland|"
    r"singapore|japan|tokyo|south korea|seoul|china|beijing|shanghai|shenzhen|hong kong|taiwan|taipei|"
    r"brazil|sao paulo|são paulo|mexico|mexico city|cdmx|argentina|buenos aires|colombia|bogota|bogotá|chile|santiago|costa rica|"
    r"israel|tel aviv|uae|dubai|abu dhabi|egypt|cairo|south africa|cape town|nigeria|lagos|"
    r"emea|apac|latam|europe|european union|eu only"
    r")\b",
    re.IGNORECASE,
)

US_EXPLICIT_RE = re.compile(
    r"\b(united states|u\.s\.a?\.?|usa|north america|americas|remote\s*[-–—(/]\s*us)\b"
    r"|,\s*(us|usa)\b"
    r"|,\s*(AL|AK|AZ|AR|CA|CO|CT|DE|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY|DC)\b"
    r"|\b(new york|san francisco|seattle|austin|boston|chicago|denver|los angeles|atlanta|minneapolis|st\.?\s*paul|portland|miami|dallas|houston|raleigh|durham|salt lake city|phoenix|san diego|san jose|palo alto|mountain view|sunnyvale|menlo park|bellevue)\b",
    re.IGNORECASE,
)


def _matches_role_filter(title: str) -> bool:
    if not title:
        return False
    if TITLE_EXCLUDE_RE.search(title):
        return False
    return bool(TITLE_INCLUDE_RE.search(title))


def _infer_work_mode(location: str, is_remote: bool | None = None) -> str:
    if is_remote is True:
        return "Remote"
    loc_lower = (location or "").lower()
    if "remote" in loc_lower or "distributed" in loc_lower or "anywhere" in loc_lower:
        return "Remote"
    if "hybrid" in loc_lower:
        return "Hybrid"
    return "On-site" if location else ""


def _is_us_eligible(location: str, country_code: str = "", is_remote: bool | None = None) -> bool:
    """Rejects non-US locations and confirms US or open-remote eligibility."""
    loc = (location or "").strip()
    cc = (country_code or "").strip().upper()

    if cc and cc not in ("US", "USA", "UNITED STATES"):
        return False

    if loc and NON_US_LOCATION_RE.search(loc) and not US_EXPLICIT_RE.search(loc):
        return False

    work_mode = _infer_work_mode(loc, is_remote)
    if REMOTE_ONLY and work_mode != "Remote":
        return False

    if cc in ("US", "USA", "UNITED STATES"):
        return True
    if US_EXPLICIT_RE.search(loc):
        return True

    if work_mode == "Remote":
        return True

    return False


def _parse_dt(raw_text: str) -> datetime | None:
    if not raw_text:
        return None
    cleaned = raw_text.strip()
    try:
        dt = parsedate_to_datetime(cleaned)
        if dt.tzinfo is None:
            dt = dt.replace(tzinfo=timezone.utc)
        return dt.astimezone(timezone.utc)
    except Exception:
        pass
    try:
        dt = datetime.fromisoformat(cleaned.replace("Z", "+00:00"))
        if dt.tzinfo is None:
            dt = dt.replace(tzinfo=timezone.utc)
        return dt.astimezone(timezone.utc)
    except Exception:
        pass
    return None


def _is_recent(raw_ts: str, cutoff: datetime) -> bool:
    if not raw_ts:
        return True
    dt = _parse_dt(raw_ts)
    if dt is not None:
        return dt >= cutoff
    return True


def _format_location(city: str, state: str, country_code: str, is_remote: bool) -> str:
    cc = country_code.strip().upper()
    country_name = WORKABLE_COUNTRY_NAMES.get(cc, cc) if cc else ""
    parts = [p.strip() for p in (city, state, country_name) if p and p.strip()]
    loc_str = ", ".join(parts)
    if not loc_str and is_remote:
        return "Remote"
    return loc_str


def fetch(seen_urls: set[str], context=None) -> list[JobPost]:
    headers = {
        "User-Agent": (
            "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) "
            "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
        ),
        "Accept": "application/xml, text/xml, */*",
        "Accept-Encoding": "gzip, deflate",
    }

    try:
        resp = requests.get(
            WORKABLE_FEED_URL,
            stream=True,
            headers=headers,
            timeout=WORKABLE_TIMEOUT,
        )
    except Exception as e:
        print(f"  ! Workable feed download error: {e}")
        return []

    if resp.status_code == 429:
        print("  - Skipping Workable (HTTP 429 rate limit: only one download allowed per hour)")
        return []
    if resp.status_code != 200:
        print(f"  ! Workable feed failed with HTTP {resp.status_code}")
        return []

    resp.raw.decode_content = True
    cutoff = datetime.now(timezone.utc) - timedelta(days=MAX_POST_AGE_DAYS)

    posts_by_url: dict[str, JobPost] = {}
    locations_by_url: dict[str, list[str]] = {}

    try:
        xml_context = ET.iterparse(resp.raw, events=("start", "end"))
        _, root = next(xml_context)
        for event, elem in xml_context:
            if event == "end" and elem.tag == "job":
                url = (elem.findtext("url") or "").strip()
                title = (elem.findtext("title") or "").strip()
                raw_date = (elem.findtext("date") or "").strip()
                ref = (elem.findtext("referencenumber") or "").strip()
                company = (elem.findtext("company") or "").strip()
                city = (elem.findtext("city") or "").strip()
                state = (elem.findtext("state") or "").strip()
                country = (elem.findtext("country") or "").strip()
                remote_val = (elem.findtext("remote") or "").strip().lower()
                is_remote = remote_val in ("true", "1", "yes")

                category = (elem.findtext("category") or "").strip()
                jobtype = (elem.findtext("jobtype") or "").strip()
                experience = (elem.findtext("experience") or "").strip()
                description = (elem.findtext("description") or "").strip()

                elem.clear()
                root.clear()

                if not url or url in seen_urls:
                    continue
                if not _matches_role_filter(title):
                    continue
                if not _is_recent(raw_date, cutoff):
                    continue

                loc = _format_location(city, state, country, is_remote)
                if not _is_us_eligible(loc, country_code=country, is_remote=is_remote):
                    continue

                if url in posts_by_url:
                    # Multi-location job posting row: fold locations
                    if loc and loc not in locations_by_url[url]:
                        locations_by_url[url].append(loc)
                        posts_by_url[url].location = " / ".join(locations_by_url[url])
                    if is_remote and posts_by_url[url].work_arrangement != "Remote":
                        posts_by_url[url].work_arrangement = "Remote"
                else:
                    work_mode = "Remote" if is_remote else _infer_work_mode(loc, is_remote=is_remote)
                    posts_by_url[url] = JobPost(
                        source=SOURCE_NAME,
                        external_id=f"workable:{ref}" if ref else "",
                        title=title,
                        company=company,
                        url=url,
                        location=loc,
                        work_arrangement=work_mode,
                        seniority=experience,
                        employment_type=jobtype,
                        posted_at=normalize_date(raw_date),
                        tags=category,
                        description=description,
                    )
                    locations_by_url[url] = [loc] if loc else []
    except Exception as e:
        print(f"  ! Error while parsing Workable XML stream: {e}")

    return list(posts_by_url.values())
