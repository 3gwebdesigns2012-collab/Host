"""Downloads the live Laravel log over strict FTPS and prints a sanitized tail.

Read-only: nothing on the host is modified or deleted. The output keeps only the
timestamp, level, the first characters of each message and the exception location
(file:line) so secrets or customer data that may appear deeper in a stack trace are
never echoed. Credentials come from the workflow environment.
"""
import ftplib
import os
import re
import ssl
import sys

HOST = os.environ["FTP_HOST"]
PORT = int(os.environ["FTP_PORT"])
USERNAME = os.environ["FTP_USERNAME"]
PASSWORD = os.environ["FTP_PASSWORD"]
TARGET = os.environ.get("FTP_DIR", "./")
LOG = os.environ.get("LOG_FILE", "storage/logs/laravel.log")
TAIL = int(os.environ.get("LOG_TAIL", "80"))
LOCAL = os.environ.get("LOG_LOCAL", "/tmp/live-laravel.log")

LINE = re.compile(r"^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] (\S+?): (.*)$")
LOCATION = re.compile(r" at (/+[^\s():]+?\.php):(\d+)")
TOKENISH = re.compile(r"(Bearer\s+|token=|password[\"']?\s*[:=]\s*)[^\s,\"'}]+", re.I)


def connect() -> ftplib.FTP_TLS:
    ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=120)
    ftp.connect(HOST, PORT)
    ftp.auth()
    ftp.login(USERNAME, PASSWORD)
    ftp.prot_p()
    return ftp


def resolve_root(ftp: ftplib.FTP_TLS) -> str:
    """The hosting account may expose the site at ./ or at ./public_html; pick whichever holds the log."""
    for candidate in (TARGET, "./", "/public_html"):
        try:
            ftp.cwd(candidate)
            ftp.nlst(os.path.dirname(LOG))
            return candidate
        except ftplib.error_perm:
            continue
    raise SystemExit("storage/logs was not found under any candidate root")


def download() -> int:
    ftp = connect()
    root = resolve_root(ftp)
    with open(LOCAL, "wb") as handle:
        ftp.retrbinary("RETR " + LOG, handle.write)
    ftp.quit()
    print(f"fetched {LOG} from {root} ({os.path.getsize(LOCAL)} bytes)")
    return 0


def sanitize(message: str) -> str:
    message = TOKENISH.sub(r"\1***", message)
    return message


def report() -> int:
    with open(LOCAL, "r", encoding="utf-8", errors="replace") as handle:
        lines = handle.read().splitlines()
    entries = []
    for line in lines:
        match = LINE.match(line)
        if not match:
            continue
        entries.append(match.groups())
    tail = entries[-TAIL:]
    signatures: dict[str, int] = {}
    for stamp, channel, message in tail:
        level = channel.split(".")[-1]
        if level not in ("ERROR", "CRITICAL", "ALERT", "EMERGENCY", "WARNING"):
            continue
        locations = LOCATION.findall(sanitize(message))
        where = ""
        if locations:
            path, line_no = locations[-1]
            where = " @ " + re.sub(r"^/(.+?/)?(public_html|netbill)/", "", path) + ":" + line_no
        head = sanitize(message)
        head = head.split('"exception"')[0].rstrip(" {,")[:300]
        key = re.sub(r"\d+", "#", head)[:120] + where
        signatures[key] = signatures.get(key, 0) + 1
        print(f"{stamp} {level}: {head}{where}")
    print()
    print(f"{len(lines)} log lines, {len(entries)} entries, showing last {len(tail)}")
    if signatures:
        print()
        print("Distinct error signatures in the tail:")
        for key, count in sorted(signatures.items(), key=lambda item: -item[1]):
            print(f"  {count:3d}x {key}")
    return 0


if __name__ == "__main__":
    sys.exit(download() or report())
