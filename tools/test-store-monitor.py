"""End-to-end HTTP receipt on loopback without a real account or external message."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
import json
import subprocess
import sys
import tempfile
import threading

events = []


class Receiver(BaseHTTPRequestHandler):
    status, accept = 200, True

    def log_message(self, *args):
        pass

    def do_GET(self):
        self.send_response(self.status)
        self.end_headers()
        self.wfile.write(b"demo-store")

    def do_POST(self):
        data = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
        if self.path == "/receipt" and self.accept:
            events.append(data)
            self.send_response(204)
        else:
            self.send_response(503)
        self.end_headers()


with tempfile.TemporaryDirectory() as folder, ThreadingHTTPServer(("127.0.0.1", 0), Receiver) as http:
    threading.Thread(target=http.serve_forever, daemon=True).start()
    base = "http://127.0.0.1:%d" % http.server_port
    Path(folder, "config.json").write_text(json.dumps(
        dict(site=base, marker="demo-store", label="fixture", webhook=base + "/receipt")
    ))
    script = Path(__file__).resolve().parents[1] / "scripts/store-monitor.py"
    for status, accept, expected in [(200, True, 0), (503, False, 1), (503, True, 0),
                                     (503, True, 0), (200, True, 0), (200, True, 0)]:
        Receiver.status, Receiver.accept = status, accept
        result = subprocess.run([sys.executable, script, folder], capture_output=True)
        if result.returncode != expected:
            raise RuntimeError(result.stderr)
    http.shutdown()
    if events != [{"store": "fixture", "event": event} for event in ("down", "up")]:
        raise RuntimeError(events)
    print("HTTP receipts:", events)
