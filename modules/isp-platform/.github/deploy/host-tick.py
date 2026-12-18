"""Runs the live host's scheduler over HTTPS and pulls the newest database dump off the host.

Used by two workflows. Both are read-only on the host, apart from the scheduler call itself:

  host-tick.yml    python3 host-tick.py tick     every five minutes: read CRON_TOKEN from the live .env over strict
                                                 FTPS (the value is never printed) and POST /api/system/scheduler,
                                                 the HTTP entry point that stands in for `php artisan schedule:run`
                                                 on a host whose control-panel cron has not been set up yet.
  host-backup.yml  python3 host-tick.py backup   once a day: download the newest storage/app/backups/db-*.sql.gz
                                                 that has not been uploaded as a workflow artifact yet, and fail
                                                 when the host holds no fresh dump. With SCHEDULER_QUERY set it
                                                 first calls the scheduler (e.g. backup=1 writes a dump now).

Credentials come from the workflow environment. Nothing here prints a secret or a dump.
"""
import ftplib
import json
import os
import re
import ssl
import sys
import urllib.error
import urllib.request
from datetime import datetime, timezone

HOST = os.environ["FTP_HOST"]
PORT = int(os.environ.get("FTP_PORT", "21"))
USERNAME = os.environ["FTP_USERNAME"]
PASSWORD = os.environ["FTP_PASSWORD"]
TARGET = os.environ.get("FTP_DIR", "./public_html/")
# Not a dot-directory: actions/upload-artifact skips hidden paths unless include-hidden-files is set.
BACKUP_DIR = os.environ.get("BACKUP_DIR", "host-backups")
BACKUP_PATH = "storage/app/backups"
ARTIFACT_PREFIX = "db-backup-"
GITHUB_ENV = os.environ.get("GITHUB_ENV", "")
GITHUB_TOKEN = os.environ.get("GITHUB_TOKEN", "")
GITHUB_API = os.environ.get("GITHUB_API_URL", "https://api.github.com").rstrip("/")
GITHUB_REPOSITORY = os.environ.get("GITHUB_REPOSITORY", "")
USER_AGENT = "netbill-host-tick/1.1"
# The nightly dump is written between 03:15 and 04:00 UTC and this job checks just after that.
MAX_DUMP_AGE_HOURS = 23


def normalize_site_url(raw: str) -> str:
    """Accept "host", "//host", "http://host/" and "https://host/"; always answer an https origin without a slash."""
    value = (raw or "").strip()
    if not value:
        return ""
    if value.startswith("http://"):
        value = "https://" + value[len("http://"):]
    elif not value.startswith("https://"):
        value = "https://" + value.lstrip("/")
    return value.rstrip("/")


SITE_URL = normalize_site_url(os.environ.get("SITE_URL", ""))


# Optional "?backup=1&snapshots=1" for the scheduler call (take a dump / capture router configurations now).
def clean_query(raw: str) -> str:
    pairs = []
    for part in re.split(r"[&;]", (raw or "").lower()):
        key, _, value = part.partition("=")
        if key.strip() in ("backup", "snapshots") and value.strip() in ("0", "1"):
            pairs.append(f"{key.strip()}={value.strip()}")
    return "&".join(pairs)


SCHEDULER_QUERY = clean_query(os.environ.get("SCHEDULER_QUERY", ""))

DUMP = re.compile(r"^db-\d{8}-\d{6}(?:-[0-9a-f]{4})?\.sql\.gz$")
ESCAPES = {"n": "\n", "r": "\r", "t": "\t", "\\": "\\", '"': '"', "'": "'", "$": "$"}
LINK_NEXT = re.compile(r'<([^>]+)>;\s*rel="next"')
# Values that are not secrets and are worth seeing in the log; everything else is reported as set / not set.
PLAIN_KEYS = ("APP_ENV", "APP_TIMEZONE", "MAIL_MAILER", "MAIL_HOST", "MAIL_FROM_ADDRESS", "SNAPCASHPAY_BASE_URL")
SECRET_KEYS = ("CRON_TOKEN", "ACCESS_CONTROL_TOKEN", "SNAPCASHPAY_API_KEY", "SNAPCASHPAY_WEBHOOK_SECRET", "MAIL_PASSWORD")


def fail(title: str, detail: str) -> None:
    print(f"::error title={title}::{detail}")


def connect() -> ftplib.FTP_TLS:
    ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=120)
    ftp.connect(HOST, PORT)
    ftp.auth()
    ftp.login(USERNAME, PASSWORD)
    ftp.prot_p()
    return ftp


def resolve_root(ftp: ftplib.FTP_TLS) -> str:
    """The hosting account may expose the site at ./ or at ./public_html; pick whichever holds the .env."""
    for candidate in (TARGET, "./", "/public_html"):
        try:
            ftp.cwd(candidate)
            if ftp.nlst(".env"):
                return candidate
        except ftplib.error_perm:
            continue
    raise SystemExit("no .env under any candidate root; check HOSTINGER_FTP_DIR")


def parse_env(text: str) -> dict:
    """The KEY="value" form the deploy workflow writes (double-quoted, with \\\\, \\" and \\$ escapes)."""
    out: dict[str, str] = {}
    for raw in text.splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, value = line.partition("=")
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in "\"'":
            value = re.sub(r"\\(.)", lambda m: ESCAPES.get(m.group(1), m.group(1)), value[1:-1])
        out[key.strip()] = value
    return out


def read_env(ftp: ftplib.FTP_TLS) -> dict:
    chunks: list[bytes] = []
    ftp.retrbinary("RETR .env", chunks.append)
    return parse_env(b"".join(chunks).decode("utf-8", "replace"))


def describe_env(env: dict) -> None:
    print("live .env:")
    for key in PLAIN_KEYS:
        print(f"  {key}: {env.get(key) or '(not set)'}")
    for key in SECRET_KEYS:
        print(f"  {key}: {'set' if env.get(key, '').strip() else 'not set'}")


def run_scheduler(token: str) -> bool:
    url = f"{SITE_URL}/api/system/scheduler" + (f"?{SCHEDULER_QUERY}" if SCHEDULER_QUERY else "")
    request = urllib.request.Request(
        url,
        data=b"",
        method="POST",
        headers={"Authorization": f"Bearer {token}", "Accept": "application/json", "User-Agent": USER_AGENT},
    )
    try:
        with urllib.request.urlopen(request, timeout=300) as response:
            body = response.read(2000).decode("utf-8", "replace")
            print(f"scheduler: HTTP {response.status} {body}")
            return response.status == 200
    except urllib.error.HTTPError as error:
        body = error.read(500).decode("utf-8", "replace").replace("\n", " ")
        fail("Scheduler call failed", f"POST /api/system/scheduler returned HTTP {error.code}: {body[:200]}")
    except Exception as error:  # noqa: BLE001 - the message is what matters
        fail("Scheduler call failed", f"{type(error).__name__}: {error}")
    return False


def artifact_names() -> set:
    """Names of the dump artifacts already in the repository (so the same dump is uploaded once)."""
    if not (GITHUB_TOKEN and GITHUB_REPOSITORY):
        raise SystemExit("GITHUB_TOKEN or GITHUB_REPOSITORY is missing; cannot tell which dumps were uploaded")
    names: set[str] = set()
    url = f"{GITHUB_API}/repos/{GITHUB_REPOSITORY}/actions/artifacts?per_page=100"
    for _ in range(10):
        request = urllib.request.Request(
            url,
            headers={"Authorization": f"Bearer {GITHUB_TOKEN}", "Accept": "application/vnd.github+json", "User-Agent": USER_AGENT},
        )
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                payload = json.load(response)
                link = response.headers.get("Link", "")
        except urllib.error.HTTPError as error:
            raise SystemExit(f"cannot list workflow artifacts: HTTP {error.code} (the workflow needs actions: read)")
        names.update(str(item.get("name", "")) for item in payload.get("artifacts", []))
        match = LINK_NEXT.search(link)
        if not match:
            break
        url = match.group(1)
    return names


def pull_newest_dump(ftp: ftplib.FTP_TLS, root: str) -> str | None:
    """Download the newest dump that is not an artifact yet; answer the name of the newest dump on the host."""
    directory = f"{root.rstrip('/')}/{BACKUP_PATH}"
    try:
        listing = ftp.nlst(directory)
    except ftplib.error_perm:
        print(f"backups: {BACKUP_PATH} does not exist on the host yet")
        return None
    dumps = sorted({os.path.basename(name) for name in listing if DUMP.match(os.path.basename(name))})
    if not dumps:
        print(f"backups: no dump in {BACKUP_PATH} yet")
        return None
    newest = dumps[-1]
    artifact = ARTIFACT_PREFIX + newest[: -len(".sql.gz")]
    if artifact in artifact_names():
        print(f"backups: {newest} is already stored off the host as {artifact}")
        return newest
    os.makedirs(BACKUP_DIR, exist_ok=True)
    local = os.path.join(BACKUP_DIR, newest)
    with open(local, "wb") as handle:
        ftp.retrbinary(f"RETR {directory}/{newest}", handle.write)
    size = os.path.getsize(local)
    if size == 0:
        os.remove(local)
        raise SystemExit(f"backups: {newest} downloaded as an empty file")
    print(f"backups: downloaded {newest} ({size} bytes) for off-host storage")
    if GITHUB_ENV:
        with open(GITHUB_ENV, "a", encoding="utf-8") as handle:
            handle.write(f"BACKUP_ARTIFACT={artifact}\n")
    return newest


def dump_age_hours(name: str) -> float | None:
    """Age of a db-YYYYMMDD-HHMMSS[-xxxx].sql.gz dump; the application clock is UTC."""
    try:
        written = datetime.strptime(name[3:18], "%Y%m%d-%H%M%S").replace(tzinfo=timezone.utc)
    except ValueError:
        return None
    return (datetime.now(timezone.utc) - written).total_seconds() / 3600


def main() -> int:
    mode = sys.argv[1] if len(sys.argv) > 1 else "tick"
    if mode not in ("tick", "backup"):
        print("usage: host-tick.py [tick|backup]", file=sys.stderr)
        return 2
    if mode == "tick" and not SITE_URL:
        fail("No site origin", "Set the SITE_URL repository variable.")
        return 1
    ftp = connect()
    try:
        root = resolve_root(ftp)
        scheduler_ok = True
        if mode == "tick" or SCHEDULER_QUERY:
            if not SITE_URL:
                fail("No site origin", "Set the SITE_URL repository variable.")
                return 1
            env = read_env(ftp)
            describe_env(env)
            token = env.get("CRON_TOKEN", "")
            if len(token) < 32:
                fail("No scheduler token", "CRON_TOKEN is missing or shorter than 32 characters in the live .env")
                return 1
            scheduler_ok = run_scheduler(token)
        if mode == "backup":
            newest = pull_newest_dump(ftp, root)
            if newest is None:
                fail("No database dump", f"{BACKUP_PATH} on the host holds no dump; platform:backup has not run yet")
                return 1
            age = dump_age_hours(newest)
            if age is not None and age > MAX_DUMP_AGE_HOURS:
                fail("Stale database dump", f"the newest dump on the host is {newest}, {age:.1f} hours old; platform:backup has not run since")
                return 1
            print(f"backups: the newest dump on the host is {newest}" + (f" ({age:.1f} hours old)" if age is not None else ""))
    finally:
        try:
            ftp.quit()
        except Exception:  # noqa: BLE001 - closing is best effort
            pass
    return 0 if scheduler_ok else 1


if __name__ == "__main__":
    sys.exit(main())
