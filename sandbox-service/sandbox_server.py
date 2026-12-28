#!/usr/bin/env python3
"""
AiELN Ephemeral Local Docker Science Sandbox API.
Spawns a disposable, network-isolated, resource-limited Docker container
(eln-science-sandbox:latest) per execution, collects stdout + plotly_spec.json,
and destroys the container & temp workspace immediately afterward.
"""

import ast
import json
import os
import shutil
import subprocess
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

SANDBOX_IMAGE = os.environ.get("SANDBOX_IMAGE", "eln-science-sandbox:latest")
SANDBOX_TOKEN = os.environ.get("SANDBOX_TOKEN", "")
HOST_TMP_ROOT = os.environ.get("SANDBOX_TMP_ROOT", "/tmp/eln_sandboxes")
MAX_TIMEOUT = int(os.environ.get("SANDBOX_MAX_TIMEOUT", "30"))
MEMORY_LIMIT = os.environ.get("SANDBOX_MEMORY", "512m")
CPU_LIMIT = os.environ.get("SANDBOX_CPUS", "1.0")

os.makedirs(HOST_TMP_ROOT, exist_ok=True)


def _clean_stderr(raw: str) -> str:
    lines = []
    for line in (raw or "").splitlines():
        if "Your kernel does not support swap limit capabilities" in line:
            continue
        lines.append(line)
    return "\n".join(lines).strip()


def run_in_disposable_sandbox(code: str, csv_content: str, timeout: int = 25) -> dict:
    # Fast local AST syntax validation before spawning Docker container.
    try:
        ast.parse(code)
    except SyntaxError as exc:
        err_line = (exc.text or "").strip()
        return {
            "ok": False,
            "exit_code": 2,
            "timed_out": False,
            "elapsed_ms": 1,
            "stdout": "",
            "stderr": f"SyntaxError at line {exc.lineno}: {exc.msg}\nOffending line: {err_line}",
            "plotly_spec": None,
        }

    run_id = uuid.uuid4().hex[:16]
    work_dir = os.path.join(HOST_TMP_ROOT, f"sbx_{run_id}")
    container_name = f"eln-sbx-{run_id}"
    os.makedirs(work_dir, mode=0o777, exist_ok=True)
    os.chmod(work_dir, 0o777)

    t0 = time.time()
    try:
        csv_path = os.path.join(work_dir, "data.csv")
        with open(csv_path, "w", encoding="utf-8") as f:
            f.write(csv_content or "")
        os.chmod(csv_path, 0o644)

        script_path = os.path.join(work_dir, "run.py")
        with open(script_path, "w", encoding="utf-8") as f:
            f.write(code)
        os.chmod(script_path, 0o644)

        cmd = [
            "docker", "run",
            "--rm",
            "--name", container_name,
            "--network=none",
            "--read-only",
            "--tmpfs", "/tmp:rw,noexec,nosuid,size=64m",
            "--memory", MEMORY_LIMIT,
            "--cpus", CPU_LIMIT,
            "--pids-limit", "64",
            # OpenBLAS/OpenMP otherwise start one thread per host core (40),
            # which exceeds --pids-limit and breaks `import scipy.stats`.
            # The container only gets 1 CPU, so extra threads add nothing.
            "-e", "OPENBLAS_NUM_THREADS=1",
            "-e", "OMP_NUM_THREADS=1",
            "-e", "MKL_NUM_THREADS=1",
            "-e", "NUMEXPR_NUM_THREADS=1",
            "--cap-drop", "ALL",
            "--user", "10001:10001",
            "-v", f"{work_dir}:/work:rw",
            "-w", "/work",
            SANDBOX_IMAGE,
            "python3", "/work/run.py",
        ]

        effective_timeout = max(5, min(int(timeout or 25), MAX_TIMEOUT))
        try:
            proc = subprocess.run(
                cmd,
                capture_output=True,
                text=True,
                timeout=effective_timeout,
            )
            exit_code = proc.returncode
            stdout = (proc.stdout or "")[:20000]
            stderr = _clean_stderr((proc.stderr or "")[:8000])
            timed_out = False
        except subprocess.TimeoutExpired:
            subprocess.run(["docker", "rm", "-f", container_name], capture_output=True)
            exit_code = 124
            stdout = ""
            stderr = f"Sandbox execution timed out after {effective_timeout}s."
            timed_out = True

        plotly_spec = None
        spec_path = os.path.join(work_dir, "plotly_spec.json")
        if os.path.isfile(spec_path) and os.path.getsize(spec_path) <= 4 * 1024 * 1024:
            try:
                with open(spec_path, "r", encoding="utf-8") as f:
                    plotly_spec = json.load(f)
            except Exception as exc:
                stderr += f"\nFailed to parse plotly_spec.json: {exc}"

        elapsed_ms = int((time.time() - t0) * 1000)
        return {
            "ok": exit_code == 0,
            "exit_code": exit_code,
            "timed_out": timed_out,
            "elapsed_ms": elapsed_ms,
            "stdout": stdout.strip(),
            "stderr": stderr.strip(),
            "plotly_spec": plotly_spec,
        }
    finally:
        # Always clean up the ephemeral workspace immediately.
        shutil.rmtree(work_dir, ignore_errors=True)


class SandboxHandler(BaseHTTPRequestHandler):
    def log_message(self, format, *args):
        print(f"[eln-sandbox-api] {self.address_string()} - {format % args}", flush=True)

    def _send_json(self, status: int, payload: dict):
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path == "/health":
            self._send_json(200, {"status": "ok", "image": SANDBOX_IMAGE})
            return
        self._send_json(404, {"error": "Not found"})

    def do_POST(self):
        if self.path != "/execute":
            self._send_json(404, {"error": "Not found"})
            return

        if SANDBOX_TOKEN:
            req_token = self.headers.get("X-ELN-Sandbox-Token", "")
            if req_token != SANDBOX_TOKEN:
                self._send_json(403, {"error": "Invalid sandbox token"})
                return

        try:
            length = int(self.headers.get("Content-Length", "0"))
            if length <= 0 or length > 8 * 1024 * 1024:
                self._send_json(400, {"error": "Invalid payload size"})
                return
            raw = self.rfile.read(length)
            data = json.loads(raw.decode("utf-8"))
        except Exception as exc:
            self._send_json(400, {"error": f"Invalid JSON: {exc}"})
            return

        code = str(data.get("code") or "")
        csv_content = str(data.get("csv_content") or "")
        timeout = int(data.get("timeout") or 25)

        if not code.strip():
            self._send_json(400, {"error": "Missing Python code"})
            return

        result = run_in_disposable_sandbox(code, csv_content, timeout)
        self._send_json(200, result)


if __name__ == "__main__":
    server = ThreadingHTTPServer(("0.0.0.0", 8787), SandboxHandler)
    print(f"[eln-sandbox-api] Listening on 0.0.0.0:8787 (image={SANDBOX_IMAGE})", flush=True)
    server.serve_forever()
