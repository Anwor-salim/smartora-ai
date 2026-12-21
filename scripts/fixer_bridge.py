#!/usr/bin/env python3
"""
Smartora AI Fixer Bridge Worker
--------------------------------
Secure host-side HTTP worker that connects the Smartora Super Admin dashboard
(inside Docker) to the host AI coding agent (Gemini CLI) + Git + GitHub CLI.

Two-step Human-in-the-Loop workflow:
  1. POST /analyze   -> Strictly read-only (--approval-mode plan) root cause analysis
  2. POST /fix       -> Runs ONLY after explicit Super Admin approval; edits on a
                        fresh git branch, runs automated PHP/Nuxt verification,
                        and opens a GitHub PR (or pushes to main when requested).
  3. POST /merge-pr  -> Merges an approved open PR so GitHub Actions deploys it.

Security:
  - Binds strictly to the private Docker bridge gateway (e.g. 172.21.0.1:8787)
  - Verifies HMAC-SHA256 signature (X-Fixer-Signature) on every POST request
  - Signs every callback back to Laravel with the same HMAC-SHA256 secret
  - Rejects edits to forbidden paths (.env, docker-compose, workflows)
"""

import datetime
import hashlib
import hmac
import json
import os
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple


BIND_HOST = os.environ.get("FIXER_BIND_HOST", "172.21.0.1")
BIND_PORT = int(os.environ.get("FIXER_BIND_PORT", "8787"))
BRIDGE_SECRET = os.environ.get("FIXER_BRIDGE_SECRET", "").strip()
REPO_DIR = Path(os.environ.get("FIXER_REPO_DIR", "/opt/smartora/fixer-repo"))
REPO_URL = os.environ.get("FIXER_REPO_URL", "https://github.com/Anwor-salim/smartora-ai.git")
GITHUB_REPO = os.environ.get("FIXER_GITHUB_REPO", "Anwor-salim/smartora-ai")
GEMINI_API_KEY = os.environ.get("GEMINI_API_KEY", "").strip()
GEMINI_MODELS = [
    m.strip()
    for m in os.environ.get(
        "FIXER_GEMINI_MODELS",
        "gemini-3.5-flash-lite,gemini-flash-latest,gemini-3.8-flash",
    ).split(",")
    if m.strip()
]
AGENT_TIMEOUT_ANALYZE = int(os.environ.get("FIXER_ANALYZE_TIMEOUT", "180"))
AGENT_TIMEOUT_FIX = int(os.environ.get("FIXER_FIX_TIMEOUT", "300"))
DOCKER_APP_IMAGE = os.environ.get("FIXER_DOCKER_APP_IMAGE", "smartora-app")

FORBIDDEN_PATH_PREFIXES = (
    ".env",
    "backend/.env",
    "frontend/.env",
    ".github/workflows/",
    "docker-compose",
)

WORKER_LOCK = threading.Lock()
CURRENT_BUSY = False


def log(msg: str) -> None:
    ts = datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
    print(f"[{ts}] [fixer-bridge] {msg}", flush=True)


def sign_body(raw_bytes: bytes) -> str:
    digest = hmac.new(BRIDGE_SECRET.encode("utf-8"), raw_bytes, hashlib.sha256).hexdigest()
    return f"sha256={digest}"


def verify_signature(raw_bytes: bytes, header_sig: str) -> bool:
    if not BRIDGE_SECRET or not header_sig:
        return False
    expected = sign_body(raw_bytes)
    return hmac.compare_digest(expected, header_sig.strip())


def post_callback(callback_url: str, payload: Dict[str, Any]) -> None:
    raw = json.dumps(payload, ensure_ascii=False).encode("utf-8")
    headers = {
        "Content-Type": "application/json",
        "Accept": "application/json",
        "X-Fixer-Signature": sign_body(raw),
        "User-Agent": "Smartora-Fixer-Bridge/1.0",
    }
    for attempt in range(1, 4):
        try:
            req = urllib.request.Request(callback_url, data=raw, headers=headers, method="POST")
            with urllib.request.urlopen(req, timeout=15) as resp:
                log(f"Callback -> {callback_url} HTTP {resp.status} (status={payload.get('status')})")
                return
        except Exception as exc:
            log(f"Callback attempt {attempt} failed for {callback_url}: {exc}")
            time.sleep(attempt * 2)


def run_cmd(
    cmd: List[str],
    cwd: Optional[Path] = None,
    env: Optional[Dict[str, str]] = None,
    timeout: int = 120,
) -> Tuple[int, str, str]:
    merged_env = os.environ.copy()
    if env:
        merged_env.update(env)
    proc = subprocess.run(
        cmd,
        cwd=str(cwd) if cwd else None,
        env=merged_env,
        stdin=subprocess.DEVNULL,
        stdout=subprocess.PIPE,
        stderr=subprocess.PIPE,
        text=True,
        timeout=timeout,
    )
    return proc.returncode, proc.stdout or "", proc.stderr or ""


def git_env() -> Dict[str, str]:
    return {
        "GIT_TERMINAL_PROMPT": "0",
    }


def git_cmd(args: List[str], timeout: int = 90) -> Tuple[int, str, str]:
    cmd = ["git", "-c", "credential.helper=!gh auth git-credential"] + args
    return run_cmd(cmd, cwd=REPO_DIR, env=git_env(), timeout=timeout)


def ensure_clean_repo() -> None:
    if not (REPO_DIR / ".git").is_dir():
        REPO_DIR.parent.mkdir(parents=True, exist_ok=True)
        log(f"Cloning {REPO_URL} into {REPO_DIR}...")
        rc, out, err = run_cmd(
            ["git", "-c", "credential.helper=!gh auth git-credential", "clone", REPO_URL, str(REPO_DIR)],
            env=git_env(),
            timeout=180,
        )
        if rc != 0:
            raise RuntimeError(f"git clone failed: {err or out}")

    rc, out, err = git_cmd(["fetch", "origin", "main"])
    if rc != 0:
        raise RuntimeError(f"git fetch origin main failed: {err or out}")

    git_cmd(["checkout", "-B", "main", "origin/main"])
    git_cmd(["reset", "--hard", "origin/main"])
    git_cmd(["clean", "-fd"])


def run_gemini_agent(prompt: str, approval_mode: str, timeout: int) -> Tuple[bool, str, str]:
    """Run Gemini CLI with model fallback and return (ok, output_text, used_model_or_error)."""
    if not GEMINI_API_KEY:
        return False, "", "GEMINI_API_KEY غير مضبوط في بيئة خدمة الوكيل."

    last_err = ""
    env = {
        "GEMINI_API_KEY": GEMINI_API_KEY,
        "GEMINI_CLI_TRUST_WORKSPACE": "true",
        "TERM": "dumb",
        "NO_COLOR": "1",
    }

    for model in GEMINI_MODELS:
        log(f"Running gemini CLI (model={model}, mode={approval_mode})...")
        cmd = [
            "gemini",
            "-m",
            model,
            "--approval-mode",
            approval_mode,
            "--output-format",
            "text",
            "-p",
            prompt,
        ]
        try:
            rc, stdout, stderr = run_cmd(cmd, cwd=REPO_DIR, env=env, timeout=timeout)
        except subprocess.TimeoutExpired:
            last_err = f"انتهت المهلة الزمنية ({timeout}s) مع الموديل {model}."
            log(last_err)
            continue

        combined_err = (stderr or "").strip()
        cleaned_out = clean_gemini_output(stdout)

        if rc == 0 and cleaned_out:
            return True, cleaned_out, model

        # Retry next model on 503/404/429/transient errors
        last_err = f"model={model} rc={rc}: {(combined_err or cleaned_out)[-600:]}"
        log(f"Gemini model {model} failed: {last_err}")

    return False, "", f"فشلت جميع موديلات Gemini المتاحة. آخر خطأ: {last_err}"


def clean_gemini_output(text: str) -> str:
    lines = []
    for line in (text or "").splitlines():
        if line.startswith("Warning: Basic terminal detected") or line.startswith("Warning: 256-color support"):
            continue
        lines.append(line)
    return "\n".join(lines).strip()


def extract_json_object(text: str) -> Optional[Dict[str, Any]]:
    # 1. Try fenced ```json ... ``` blocks first
    for m in re.finditer(r"```(?:json)?\s*(\{.*?\})\s*```", text, flags=re.DOTALL | re.IGNORECASE):
        try:
            obj = json.loads(m.group(1))
            if isinstance(obj, dict):
                return obj
        except Exception:
            pass

    # 2. Try finding outermost JSON object
    start = text.find("{")
    end = text.rfind("}")
    if start != -1 and end != -1 and end > start:
        candidate = text[start : end + 1]
        try:
            obj = json.loads(candidate)
            if isinstance(obj, dict):
                return obj
        except Exception:
            pass

    return None


def verify_changes(changed_files: List[str]) -> Tuple[bool, str]:
    logs: List[str] = []

    php_files = [f for f in changed_files if f.startswith("backend/") and f.endswith(".php")]
    frontend_files = [f for f in changed_files if f.startswith("frontend/")]

    if php_files:
        # Run php -l inside ephemeral smartora-app container on all modified PHP files
        rel_paths = [f[len("backend/") :] for f in php_files]
        lint_cmd = " && ".join(f"php -l /tmp/check/{p}" for p in rel_paths)
        cmd = [
            "docker",
            "run",
            "--rm",
            "--entrypoint",
            "bash",
            "-v",
            f"{REPO_DIR / 'backend'}:/tmp/check:ro",
            DOCKER_APP_IMAGE,
            "-c",
            lint_cmd,
        ]
        rc, out, err = run_cmd(cmd, timeout=90)
        logs.append("=== PHP Syntax Check ===\n" + (out + "\n" + err).strip())
        if rc != 0:
            return False, "\n\n".join(logs)

    if frontend_files:
        cmd = [
            "docker",
            "build",
            "--target",
            "build",
            "-f",
            str(REPO_DIR / "frontend" / "Dockerfile"),
            str(REPO_DIR / "frontend"),
        ]
        rc, out, err = run_cmd(cmd, timeout=240)
        tail_out = "\n".join((out + "\n" + err).strip().splitlines()[-35:])
        logs.append("=== Nuxt Frontend Build Check ===\n" + tail_out)
        if rc != 0:
            return False, "\n\n".join(logs)

    if not logs:
        logs.append("تم التحقق من سلامة التعديلات (لا توجد ملفات PHP أو Frontend تحتاج بناء خاص).")

    return True, "\n\n".join(logs)


def handle_analyze_job(data: Dict[str, Any]) -> None:
    global CURRENT_BUSY
    ticket_id = data["ticket_id"]
    callback_url = data["callback_url"]

    with WORKER_LOCK:
        CURRENT_BUSY = True
        try:
            ensure_clean_repo()

            log_message = str(data.get("log_message") or "")
            log_context = str(data.get("log_context") or "")[:6000]
            log_level = str(data.get("log_level") or "error")
            log_ts = str(data.get("log_timestamp") or "")
            log_file = str(data.get("log_file") or "laravel.log")

            prompt = f"""أنت مهندس برمجيات خبير في مشروع Smartora AI (Laravel 12 في مجلد backend/ و Nuxt/Vue 3 في مجلد frontend/).
أنت الآن في وضع القراءة والتحليل فقط (Read-Only) — ممنوع تعديل أي ملف.

المطلوب: افحص الخطأ التالي من سجل Laravel، واقرأ الملفات والأسطر المرتبطة به داخل المستودع، ثم أجب بصيغة JSON صالحة فقط بدون أي نص زائد خارج كتلة ```json ... ```.

بيانات الخطأ:
- الملف: {log_file}
- المستوى: {log_level}
- الوقت: {log_ts}
- الرسالة: {log_message}
- التتبع/السياق:
{log_context or '(لا يوجد تتبع إضافي)'}

أعد النتيجة بصيغة JSON بهذا الشكل الدقيق (وباللغة العربية الواضحة والمهنية):
```json
{{
  "severity": "critical | high | medium | low | transient",
  "needs_code_fix": true,
  "analysis_summary": "شرح واضح ومباشر للمشكلة باللغة العربية يفهمه صاحب المشروع (2-5 أسطر).",
  "root_cause": "السبب الجذري التقني الدقيق مع ذكر اسم الملف والسطر أو الدالة المسؤولة.",
  "proposed_plan": "خطة الإصلاح المقترحة خطوة بخطوة قبل تنفيذ أي تعديل.",
  "affected_files": ["backend/app/..."]
}}
```"""

            ok, output, info = run_gemini_agent(prompt, "plan", AGENT_TIMEOUT_ANALYZE)
            if not ok:
                post_callback(
                    callback_url,
                    {
                        "status": "failed",
                        "error_message": info,
                        "agent_logs": output[:30000],
                    },
                )
                return

            parsed = extract_json_object(output)
            if parsed:
                severity = str(parsed.get("severity") or "medium").lower().strip()
                if severity not in ("critical", "high", "medium", "low", "transient"):
                    severity = "medium"
                needs_fix = bool(parsed.get("needs_code_fix", True))
                affected = parsed.get("affected_files")
                if not isinstance(affected, list):
                    affected = []
                affected = [str(x)[:250] for x in affected[:15]]

                post_callback(
                    callback_url,
                    {
                        "status": "awaiting_approval",
                        "severity": severity,
                        "needs_code_fix": needs_fix,
                        "analysis_summary": str(parsed.get("analysis_summary") or output)[:9000],
                        "root_cause": str(parsed.get("root_cause") or "")[:9000],
                        "proposed_plan": str(parsed.get("proposed_plan") or "")[:9000],
                        "affected_files": affected,
                        "agent_logs": f"[model={info}]\n{output}"[:35000],
                    },
                )
            else:
                post_callback(
                    callback_url,
                    {
                        "status": "awaiting_approval",
                        "severity": "medium",
                        "needs_code_fix": True,
                        "analysis_summary": output[:9000],
                        "root_cause": "راجع الشرح الكامل أعلاه.",
                        "proposed_plan": "راجع التوصيات الواردة في التحليل قبل اعتماد التنفيذ.",
                        "affected_files": [],
                        "agent_logs": f"[model={info}]\n{output}"[:35000],
                    },
                )
        except Exception as exc:
            log(f"Analyze job #{ticket_id} exception: {exc}")
            post_callback(
                callback_url,
                {
                    "status": "failed",
                    "error_message": f"خطأ أثناء التحليل: {exc}",
                },
            )
        finally:
            CURRENT_BUSY = False


def handle_fix_job(data: Dict[str, Any]) -> None:
    global CURRENT_BUSY
    ticket_id = data["ticket_id"]
    callback_url = data["callback_url"]
    fix_mode = str(data.get("fix_mode") or "pr")

    with WORKER_LOCK:
        CURRENT_BUSY = True
        try:
            ensure_clean_repo()

            ts_slug = datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%d%H%M%S")
            branch_name = f"fix/log-ticket-{ticket_id}-{ts_slug}"
            rc, out, err = git_cmd(["checkout", "-b", branch_name])
            if rc != 0:
                raise RuntimeError(f"Failed creating branch {branch_name}: {err or out}")

            admin_note = str(data.get("admin_note") or "").strip()
            affected_files = data.get("affected_files") or []

            prompt = f"""أنت مهندس برمجيات أول تعمل على مشروع Smartora AI (Laravel 12 في backend/ و Nuxt/Vue 3 في frontend/).
لقد وافق السوبر أدمن رسمياً على تنفيذ الإصلاح للتذكرة #{ticket_id}.

تفاصيل الخطأ والتحليل المعتمد:
- رسالة الخطأ: {data.get('log_message', '')}
- السياق: {str(data.get('log_context') or '')[:4000]}
- الشرح: {data.get('analysis_summary', '')}
- السبب الجذري: {data.get('root_cause', '')}
- خطة الإصلاح المعتمدة: {data.get('proposed_plan', '')}
- الملفات المرشحة: {', '.join(affected_files) if affected_files else 'حددها من الكود'}
- تعليمات إضافية من الأدمن: {admin_note or 'لا توجد'}

قواعد صارمة:
1. نفّذ إصلاحاً دقيقاً ومحدود النطاق لهذه المشكلة فقط بدون إعادة كتابة أجزاء غير متعلقة بها.
2. ممنوع تماماً تعديل ملفات .env أو docker-compose.yml أو .github/workflows/ أو كتابة أي أسرار في الكود.
3. تأكد من سلامة صياغة PHP/TypeScript/Vue ومن عدم كسر أي سلوك قائم.
4. في نهاية ردك اكتب ملخصاً عربياً واضحاً لما قمت بتعديله بالضبط."""

            ok, output, info = run_gemini_agent(prompt, "yolo", AGENT_TIMEOUT_FIX)
            if not ok:
                git_cmd(["checkout", "main"])
                git_cmd(["reset", "--hard", "origin/main"])
                post_callback(
                    callback_url,
                    {
                        "status": "failed",
                        "error_message": info,
                        "agent_logs": output[:35000],
                    },
                )
                return

            # Inspect modified / untracked files
            _, status_out, _ = git_cmd(["status", "--porcelain"])
            changed_files: List[str] = []
            for line in status_out.splitlines():
                if len(line) >= 4:
                    path = line[3:].strip()
                    if " -> " in path:
                        path = path.split(" -> ", 1)[1].strip()
                    changed_files.append(path)

            if not changed_files:
                git_cmd(["checkout", "main"])
                post_callback(
                    callback_url,
                    {
                        "status": "failed",
                        "error_message": "لم يقم الوكيل بأي تعديل على الملفات. راجع سجل التنفيذ للتفاصيل.",
                        "agent_logs": f"[model={info}]\n{output}"[:35000],
                    },
                )
                return

            # Guard against forbidden paths
            for fpath in changed_files:
                for forbidden in FORBIDDEN_PATH_PREFIXES:
                    if fpath == forbidden or fpath.startswith(forbidden):
                        git_cmd(["checkout", "main"])
                        git_cmd(["reset", "--hard", "origin/main"])
                        git_cmd(["clean", "-fd"])
                        post_callback(
                            callback_url,
                            {
                                "status": "failed",
                                "error_message": f"تم رفض الإصلاح أمنياً لأنه حاول تعديل ملف محظور: {fpath}",
                                "agent_logs": output[:35000],
                            },
                        )
                        return

            # Stage and capture full diff
            git_cmd(["add", "-A"])
            _, diff_text, _ = git_cmd(["diff", "--cached"])
            if len(diff_text) > 90000:
                diff_text = diff_text[:90000] + "\n... [diff truncated]"

            # Run automated verification (PHP lint / Nuxt build)
            verified, verify_log = verify_changes(changed_files)
            if not verified:
                git_cmd(["reset", "--hard", "HEAD"])
                git_cmd(["checkout", "main"])
                git_cmd(["branch", "-D", branch_name])
                post_callback(
                    callback_url,
                    {
                        "status": "failed",
                        "error_message": "فشل التحقق التلقائي (Syntax / Build Check) بعد التعديل، تم إلغاء الرفع لحماية السيرفر.",
                        "git_diff": diff_text,
                        "verification_output": verify_log[:35000],
                        "agent_logs": f"[model={info}]\n{output}"[:35000],
                    },
                )
                return

            commit_msg = f"fix(auto): resolve admin log ticket #{ticket_id}"
            rc, c_out, c_err = git_cmd(
                [
                    "-c",
                    "user.name=Smartora AI Fixer",
                    "-c",
                    "user.email=fixer@smartora.orderssoft.com",
                    "commit",
                    "-m",
                    commit_msg,
                ]
            )
            if rc != 0:
                raise RuntimeError(f"git commit failed: {c_err or c_out}")

            _, commit_sha, _ = git_cmd(["rev-parse", "--short", "HEAD"])
            commit_sha = commit_sha.strip()

            if fix_mode == "direct_main":
                rc, p_out, p_err = git_cmd(["push", "origin", f"{branch_name}:main"])
                if rc != 0:
                    raise RuntimeError(f"git push to main failed: {p_err or p_out}")

                post_callback(
                    callback_url,
                    {
                        "status": "fixed",
                        "fix_summary": output[:9000],
                        "git_branch": "main",
                        "git_commit": commit_sha,
                        "git_diff": diff_text,
                        "verification_output": verify_log[:35000],
                        "agent_logs": f"[model={info}]\n{output}"[:35000],
                    },
                )
            else:
                # Default safe mode: push branch + open Pull Request
                rc, p_out, p_err = git_cmd(["push", "-u", "origin", branch_name])
                if rc != 0:
                    raise RuntimeError(f"git push branch failed: {p_err or p_out}")

                pr_title = f"fix(auto): resolve log ticket #{ticket_id}"
                pr_body = (
                    f"## Automated Fix for Admin Log Ticket #{ticket_id}\n\n"
                    f"### Error Summary\n```\n{str(data.get('log_message') or '')[:800]}\n```\n\n"
                    f"### Root Cause\n{data.get('root_cause') or '-'}\n\n"
                    f"### Fix Summary\n{output[:3000]}\n\n"
                    f"### Automated Verification\n```\n{verify_log[:3000]}\n```\n"
                )
                rc, pr_out, pr_err = run_cmd(
                    [
                        "gh",
                        "pr",
                        "create",
                        "--repo",
                        GITHUB_REPO,
                        "--base",
                        "main",
                        "--head",
                        branch_name,
                        "--title",
                        pr_title,
                        "--body",
                        pr_body,
                    ],
                    cwd=REPO_DIR,
                    timeout=60,
                )
                if rc != 0:
                    raise RuntimeError(f"gh pr create failed: {pr_err or pr_out}")

                pr_url = pr_out.strip().splitlines()[-1].strip()
                pr_num_match = re.search(r"/pull/(\d+)", pr_url)
                pr_number = int(pr_num_match.group(1)) if pr_num_match else None

                post_callback(
                    callback_url,
                    {
                        "status": "pr_open",
                        "fix_summary": output[:9000],
                        "git_branch": branch_name,
                        "git_commit": commit_sha,
                        "git_diff": diff_text,
                        "pr_url": pr_url,
                        "pr_number": pr_number,
                        "verification_output": verify_log[:35000],
                        "agent_logs": f"[model={info}]\n{output}"[:35000],
                    },
                )
        except Exception as exc:
            log(f"Fix job #{ticket_id} exception: {exc}")
            try:
                git_cmd(["checkout", "main"])
                git_cmd(["reset", "--hard", "origin/main"])
            except Exception:
                pass
            post_callback(
                callback_url,
                {
                    "status": "failed",
                    "error_message": f"خطأ أثناء تنفيذ الإصلاح: {exc}",
                },
            )
        finally:
            CURRENT_BUSY = False


def handle_merge_pr_job(data: Dict[str, Any]) -> None:
    global CURRENT_BUSY
    ticket_id = data["ticket_id"]
    pr_number = data.get("pr_number")
    callback_url = data["callback_url"]

    with WORKER_LOCK:
        CURRENT_BUSY = True
        try:
            rc, out, err = run_cmd(
                [
                    "gh",
                    "pr",
                    "merge",
                    str(pr_number),
                    "--repo",
                    GITHUB_REPO,
                    "--squash",
                    "--delete-branch",
                ],
                timeout=90,
            )
            if rc != 0:
                raise RuntimeError(f"gh pr merge failed: {err or out}")

            post_callback(
                callback_url,
                {
                    "status": "fixed",
                    "verification_output": f"تم دمج Pull Request #{pr_number} بنجاح وبدأ النشر التلقائي عبر GitHub Actions.\n{(out or '').strip()}",
                },
            )
        except Exception as exc:
            log(f"Merge PR job #{ticket_id} exception: {exc}")
            post_callback(
                callback_url,
                {
                    "status": "pr_open",
                    "error_message": f"تعذر دمج الـ Pull Request: {exc}",
                },
            )
        finally:
            CURRENT_BUSY = False


class FixerHandler(BaseHTTPRequestHandler):
    def log_message(self, format: str, *args: Any) -> None:
        log(f"HTTP {self.address_string()} - " + (format % args))

    def send_json(self, code: int, payload: Dict[str, Any]) -> None:
        raw = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)

    def do_GET(self) -> None:
        if self.path == "/health":
            self.send_json(
                200,
                {
                    "ok": True,
                    "agent": "gemini-cli",
                    "model": GEMINI_MODELS[0] if GEMINI_MODELS else None,
                    "busy": CURRENT_BUSY,
                },
            )
            return
        self.send_json(404, {"message": "Not found"})

    def do_POST(self) -> None:
        length = int(self.headers.get("Content-Length", "0"))
        raw = self.rfile.read(length) if length > 0 else b""
        sig = self.headers.get("X-Fixer-Signature", "")

        if not verify_signature(raw, sig):
            self.send_json(401, {"message": "Invalid signature"})
            return

        try:
            payload = json.loads(raw.decode("utf-8"))
        except Exception:
            self.send_json(400, {"message": "Invalid JSON"})
            return

        if self.path == "/analyze":
            threading.Thread(target=handle_analyze_job, args=(payload,), daemon=True).start()
            self.send_json(202, {"ok": True, "message": "بدأ تحليل الخطأ في وضع القراءة فقط"})
            return

        if self.path == "/fix":
            threading.Thread(target=handle_fix_job, args=(payload,), daemon=True).start()
            self.send_json(202, {"ok": True, "message": "بدأ تنفيذ الإصلاح المعتمد والتحقق منه"})
            return

        if self.path == "/merge-pr":
            threading.Thread(target=handle_merge_pr_job, args=(payload,), daemon=True).start()
            self.send_json(202, {"ok": True, "message": "جاري دمج الـ Pull Request ونشر التحديث"})
            return

        self.send_json(404, {"message": "Not found"})


def main() -> None:
    if not BRIDGE_SECRET:
        log("ERROR: FIXER_BRIDGE_SECRET is required")
        sys.exit(1)

    server = ThreadingHTTPServer((BIND_HOST, BIND_PORT), FixerHandler)
    log(f"Listening on http://{BIND_HOST}:{BIND_PORT} (models={','.join(GEMINI_MODELS)})")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
