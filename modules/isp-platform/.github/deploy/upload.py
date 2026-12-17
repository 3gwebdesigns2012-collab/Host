#!/usr/bin/env python3
"""Upload the small installer/archive files over strict FTPS, preserving relative paths.

Large single FTPS data transfers get reset by Hostinger's FTP server while small ones are fine, so
release archives are split into chunks. This uploader creates only the subdirectories represented
by the staged installer files (for example public/) and verifies every uploaded file's remote size.
"""
from __future__ import annotations

import ftplib
import os
import ssl
import sys
import time

HOST = os.environ["FTP_HOST"]
PORT = int(os.environ["FTP_PORT"])
USERNAME = os.environ["FTP_USERNAME"]
PASSWORD = os.environ["FTP_PASSWORD"]
TARGET = os.environ["FTP_UPLOAD_DIR"]
LOCAL = os.environ["UPLOAD_DIR"]


def notice(message: str) -> None:
    print(f"::notice title=FTP upload::{message}")


def connect() -> ftplib.FTP_TLS:
    ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=120)
    ftp.connect(HOST, PORT)
    ftp.auth()
    ftp.login(USERNAME, PASSWORD)
    ftp.prot_p()
    ftp.cwd(TARGET)
    return ftp


def enter_remote_directory(ftp: ftplib.FTP_TLS, relative: str) -> None:
    ftp.cwd(TARGET)
    if not relative:
        return
    for part in relative.split("/"):
        if not part or part == ".":
            continue
        if part == "..":
            raise ValueError("staged upload path may not traverse above the target")
        try:
            ftp.cwd(part)
        except ftplib.error_perm:
            ftp.mkd(part)
            ftp.cwd(part)


def staged_files() -> list[tuple[str, str]]:
    files: list[tuple[str, str]] = []
    for base, dirs, names in os.walk(LOCAL):
        dirs.sort()
        names.sort()
        for name in names:
            path = os.path.join(base, name)
            relative = os.path.relpath(path, LOCAL).replace(os.sep, "/")
            if relative.startswith("../") or relative.startswith("/"):
                raise ValueError(f"unsafe staged upload path: {relative}")
            files.append((relative, path))
    return sorted(files)


def main() -> int:
    files = staged_files()
    ftp = connect()
    notice(f"Connected to {HOST}:{PORT}; uploading {len(files)} files into {TARGET} (ftp.pwd()={ftp.pwd()})")
    total = 0
    for relative, path in files:
        remote_dir, name = os.path.split(relative)
        size = os.path.getsize(path)
        for attempt in range(1, 4):
            try:
                enter_remote_directory(ftp, remote_dir.replace(os.sep, "/"))
                with open(path, "rb") as handle:
                    ftp.storbinary(f"STOR {name}", handle)
                try:
                    remote = ftp.size(name)
                    if remote != size:
                        raise OSError(f"remote size {remote} != local size {size}")
                except ftplib.error_perm:
                    remote = "unverified"
                notice(f"{relative}: {size} bytes uploaded (remote {remote}, attempt {attempt})")
                total += size
                break
            except Exception as error:  # noqa: BLE001 - retry any transport failure
                print(f"::warning title=FTP upload retry::{relative}: {type(error).__name__}: {str(error).strip()[:200]} (attempt {attempt})")
                try:
                    ftp.quit()
                except Exception:  # noqa: BLE001
                    pass
                time.sleep(5 * attempt)
                ftp = connect()
        else:
            print(f"::error title=FTP upload failed::{relative} could not be uploaded after 3 attempts")
            return 1
    ftp.quit()
    notice(f"Done: {len(files)} files, {total} bytes")
    return 0


if __name__ == "__main__":
    sys.exit(main())
