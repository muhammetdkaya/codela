"""P2-3. Run on an independent, customer-controlled scheduler."""
import fcntl
import json
import os
from pathlib import Path
import sys
import urllib.error
import urllib.parse
import urllib.request


class Direct(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def endpoint(url):
    parsed = urllib.parse.urlsplit(url)
    if not parsed.hostname or parsed.username or parsed.password or not (
        parsed.scheme == "https" or
        (parsed.scheme == "http" and parsed.hostname in ("127.0.0.1", "::1"))
    ):
        raise ValueError("HTTPS required")
    return url


def check(config, directory):
    site = endpoint(config["site"])
    notify = endpoint(config["webhook"])
    label = config["label"]
    marker = config["marker"].encode()
    if not label or not marker:
        raise ValueError("missing marker or label")
    client = urllib.request.build_opener(Direct)
    state = directory / "status"
    previous = state.read_text() if state.exists() else "up"
    try:
        with client.open(site, timeout=10) as response:
            up = response.status == 200 and marker in response.read(1048576)
    except (OSError, urllib.error.URLError):
        up = False
    current = "up" if up else "down"
    if current != previous:
        data = json.dumps({"store": label, "event": current}).encode()
        request = urllib.request.Request(notify, data, {"Content-Type": "application/json"})
        with client.open(request, timeout=10) as response:
            if not 200 <= response.status < 300:
                raise OSError("notification rejected")
        # A rejected notification must be retried on the next check.
        temporary = directory / "status.tmp"
        temporary.write_text(current)
        temporary.replace(state)
        print(current, "delivered")
    return current


def main():
    os.umask(0o077)
    directory = Path(sys.argv[1])
    with (directory / "monitor.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        check(json.loads((directory / "config.json").read_text()), directory)


if __name__ == "__main__":
    try:
        main()
    except Exception:
        sys.exit("Monitor failed. Check private configuration and delivery channel.")
