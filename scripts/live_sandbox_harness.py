#!/usr/bin/env python3
"""Reusable live-fuzz, live-capture, normalization, and REFCORR scaffolding helper.

Eliminates repeated per-wave boilerplate for wikidot-php-reference Fuzzers and
Fixers by providing a single tested library + CLI for:
  (a) loading existing ``conformance/`` source SHA-256 hashes (0-duplicate fuzzing),
  (b) running local ``harness/batch.php`` (``render``, ``render-raw``, ``tokens``, ``expand``),
  (c) paced (>=2.6s) Account A/B/C save + authenticated saved-page
      ``#page-content`` read + ``viewsource/ViewSourceModule`` ``saved_source_matches``
      verification via ``wikidot_sandbox_accounts.py``,
  (d) standard harness-noise normalization and unified diffing, and
  (e) automatic ``conformance/refcorrNNN`` scaffolding (``cases.jsonl``,
      ``expected.json``, ``captures.json``, ``verify_refcorrNNN.py``).

Offline safety:
  When ``OFFLINE_LOCK=1`` or ``WIKIDOT_LIVE_DISABLED=1`` is set in the environment,
  or when ``--local-only`` is passed, ALL live network operations are hard-blocked
  with ``LiveAccessDisabledError``.
"""
from __future__ import annotations

import argparse
import difflib
import hashlib
import html as html_lib
import http.cookiejar
import json
import os
import re
import secrets
import shlex
import stat
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from dataclasses import dataclass, field
from datetime import date
from pathlib import Path
from typing import Any, Callable, Iterable, Sequence

REPO_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_ACCOUNTS_HELPER = (
    Path.home()
    / ".agents"
    / "skills"
    / "wikidot-sandbox-access"
    / "scripts"
    / "wikidot_sandbox_accounts.py"
)
DEFAULT_SANDBOX_URL = "https://sandbox-for-codex.wikidot.com"
LOGIN_URL = "https://www.wikidot.com/default--flow/login__LoginPopupScreen"
MIN_PACE_SEC = 2.6


def normalize_sandbox_url(url: str) -> str:
    """Normalize a Wikidot sandbox base URL, upgrading ``http://*.wikidot.com`` to HTTPS."""
    cleaned = url.strip().rstrip("/")
    if not cleaned:
        return DEFAULT_SANDBOX_URL
    parsed = urllib.parse.urlsplit(cleaned)
    host = (parsed.hostname or "").lower()
    if parsed.scheme.lower() == "http" and (host == "wikidot.com" or host.endswith(".wikidot.com")):
        cleaned = urllib.parse.urlunsplit(
            ("https", parsed.netloc, parsed.path, parsed.query, parsed.fragment)
        ).rstrip("/")
    return cleaned


class _PreservePostRedirectHandler(urllib.request.HTTPRedirectHandler):
    """Follow HTTP 307/308 redirects while preserving POST method, body, and headers."""

    def redirect_request(
        self,
        req: urllib.request.Request,
        fp: Any,
        code: int,
        msg: str,
        headers: Any,
        newurl: str,
    ) -> urllib.request.Request | None:
        if code in (307, 308):
            newheaders = {
                k: v for k, v in req.headers.items() if k.lower() not in ("host",)
            }
            return urllib.request.Request(
                newurl,
                data=req.data,
                headers=newheaders,
                origin_req_host=req.origin_req_host,
                unverifiable=True,
                method=req.get_method(),
            )
        return super().redirect_request(req, fp, code, msg, headers, newurl)

    http_error_308 = urllib.request.HTTPRedirectHandler.http_error_302

_TRUTHY = frozenset({"1", "true", "yes", "on"})


class LiveAccessDisabledError(RuntimeError):
    """Raised when a live Wikidot call is attempted under offline lock."""


class LiveCaptureError(RuntimeError):
    """Raised when an authenticated AMC save/read/verify operation fails."""


def is_live_disabled(env: dict[str, str] | None = None) -> bool:
    """Return True if OFFLINE_LOCK or WIKIDOT_LIVE_DISABLED blocks live calls."""
    mapping = os.environ if env is None else env
    for key in ("OFFLINE_LOCK", "WIKIDOT_LIVE_DISABLED"):
        if str(mapping.get(key, "")).strip().lower() in _TRUTHY:
            return True
    return False


def assert_live_allowed(*, local_only: bool = False, env: dict[str, str] | None = None) -> None:
    """Hard-block live Wikidot access when offline lock or local-only is active."""
    if local_only:
        raise LiveAccessDisabledError("live Wikidot access disabled (--local-only)")
    if is_live_disabled(env):
        raise LiveAccessDisabledError(
            "live Wikidot access disabled by OFFLINE_LOCK or WIKIDOT_LIVE_DISABLED"
        )


# ---------------------------------------------------------------------------
# (a) Existing conformance/ source hash index for 0-duplicate generation
# ---------------------------------------------------------------------------

def normalize_source_crlf(source: str) -> str:
    return source.replace("\r\n", "\n")


def sha256_text(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


@dataclass
class SourceHashIndex:
    """Index of existing conformance wikitext sources keyed by SHA-256."""

    hashes: dict[str, list[str]] = field(default_factory=dict)
    normalized_hashes: dict[str, list[str]] = field(default_factory=dict)
    files_scanned: int = 0
    total_records: int = 0

    def add(self, source: str, provenance: str) -> None:
        raw_h = sha256_text(source)
        norm_h = sha256_text(normalize_source_crlf(source))
        self.hashes.setdefault(raw_h, []).append(provenance)
        self.normalized_hashes.setdefault(norm_h, []).append(provenance)
        self.total_records += 1

    def is_duplicate(self, source: str) -> bool:
        raw_h = sha256_text(source)
        if raw_h in self.hashes:
            return True
        return sha256_text(normalize_source_crlf(source)) in self.normalized_hashes

    def lookup(self, source: str) -> list[str]:
        hits = list(self.hashes.get(sha256_text(source), ()))
        if not hits:
            hits = list(
                self.normalized_hashes.get(sha256_text(normalize_source_crlf(source)), ())
            )
        return hits

    def filter_novel(
        self,
        cases: Iterable[dict[str, Any]],
        *,
        dedup_within_batch: bool = True,
    ) -> tuple[list[dict[str, Any]], list[dict[str, Any]]]:
        """Split ``cases`` into ``(novel, duplicates)`` with 0-duplicate guarantee."""
        novel: list[dict[str, Any]] = []
        duplicates: list[dict[str, Any]] = []
        seen_in_batch: set[str] = set()
        for case in cases:
            src = case.get("source", "")
            if not isinstance(src, str):
                continue
            norm_h = sha256_text(normalize_source_crlf(src))
            if self.is_duplicate(src) or (dedup_within_batch and norm_h in seen_in_batch):
                duplicates.append(case)
            else:
                seen_in_batch.add(norm_h)
                novel.append(case)
        return novel, duplicates


def _ingest_jsonl_sources(path: Path, rel: str, index: SourceHashIndex) -> None:
    try:
        text = path.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return
    for lineno, line in enumerate(text.splitlines(), 1):
        line = line.strip()
        if not line:
            continue
        try:
            row = json.loads(line)
        except json.JSONDecodeError:
            continue
        if isinstance(row, dict) and isinstance(row.get("source"), str):
            cid = row.get("id", f"L{lineno}")
            index.add(row["source"], f"{rel}:{cid}")


def _ingest_captures_sources(path: Path, rel: str, index: SourceHashIndex) -> None:
    try:
        data = json.loads(path.read_text(encoding="utf-8", errors="replace"))
    except (OSError, json.JSONDecodeError):
        return
    if isinstance(data, dict):
        cases_obj = data.get("cases")
        if isinstance(cases_obj, dict):
            for cid, entry in cases_obj.items():
                if isinstance(entry, dict) and isinstance(entry.get("source"), str):
                    index.add(entry["source"], f"{rel}:{cid}")
        elif isinstance(cases_obj, list):
            for idx, entry in enumerate(cases_obj):
                if isinstance(entry, dict) and isinstance(entry.get("source"), str):
                    index.add(entry["source"], f"{rel}:{entry.get('id', idx)}")
        else:
            for cid, entry in data.items():
                if isinstance(entry, dict) and isinstance(entry.get("source"), str):
                    index.add(entry["source"], f"{rel}:{cid}")
    elif isinstance(data, list):
        for idx, entry in enumerate(data):
            if isinstance(entry, dict) and isinstance(entry.get("source"), str):
                index.add(entry["source"], f"{rel}:{entry.get('id', idx)}")


def load_conformance_source_hashes(
    repo_root: Path = REPO_ROOT,
    *,
    include_ufffd: bool = False,
) -> SourceHashIndex:
    """Load all existing conformance wikitext source hashes under ``conformance/``."""
    index = SourceHashIndex()
    roots = [repo_root / "conformance"]
    if include_ufffd:
        roots.append(repo_root / "conformance-ufffd")

    resolved_root = repo_root.resolve()
    for base in roots:
        if not base.is_dir():
            continue
        for path in sorted(base.rglob("*")):
            if not path.is_file():
                continue
            name = path.name
            rel = (
                path.resolve().relative_to(resolved_root).as_posix()
                if path.resolve().is_relative_to(resolved_root)
                else str(path)
            )
            if name == "cases.jsonl" or (
                name.endswith(".jsonl")
                and not name.startswith(("before-", "after-"))
            ):
                index.files_scanned += 1
                _ingest_jsonl_sources(path, rel, index)
            elif name == "captures.json":
                index.files_scanned += 1
                _ingest_captures_sources(path, rel, index)
    return index


# ---------------------------------------------------------------------------
# (b) Local harness/batch.php runner
# ---------------------------------------------------------------------------

def load_cases_jsonl(path: Path) -> list[dict[str, Any]]:
    """Read a JSONL file of case dicts (each having at least ``id`` and ``source``)."""
    cases: list[dict[str, Any]] = []
    for lineno, line in enumerate(path.read_text(encoding="utf-8").splitlines(), 1):
        line = line.strip()
        if not line:
            continue
        row = json.loads(line)
        if not isinstance(row, dict) or "id" not in row or "source" not in row:
            raise ValueError(f"{path}:{lineno}: case must be a JSON object with 'id' and 'source'")
        cases.append(row)
    return cases


def _jsonl_record(row: dict[str, Any]) -> str:
    return json.dumps(row, ensure_ascii=False).translate(
        {0x85: "\\u0085", 0x2028: "\\u2028", 0x2029: "\\u2029"}
    )


def write_cases_jsonl(path: Path, cases: Sequence[dict[str, Any]]) -> None:
    """Write case dicts to a JSONL file."""
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8") as fh:
        for case in cases:
            fh.write(_jsonl_record(case) + "\n")


def run_local_batch(
    cases: Sequence[dict[str, Any]],
    *,
    mode: str = "render",
    repo_root: Path = REPO_ROOT,
    timeout_sec: float = 60.0,
    php_bin: str = "php",
) -> dict[str, dict[str, Any]]:
    """Execute ``harness/batch.php <mode>`` on ``cases`` and return ``id -> row``."""
    if mode not in ("render", "render-raw", "tokens", "expand"):
        raise ValueError(f"unsupported batch.php mode: {mode}")
    if not cases:
        return {}

    lines: list[str] = []
    for case in cases:
        rec: dict[str, Any] = {"id": case["id"], "source": case["source"]}
        for key in ("tags", "page", "slug", "users", "files"):
            if case.get(key) is not None:
                rec[key] = case[key]
        lines.append(json.dumps(rec, ensure_ascii=False) + "\n")

    batch_script = repo_root / "harness" / "batch.php"
    proc = subprocess.run(
        [php_bin, "-d", "pcov.enabled=0", str(batch_script), mode],
        input="".join(lines),
        text=True,
        capture_output=True,
        cwd=str(repo_root),
        timeout=timeout_sec,
        check=True,
    )

    results: dict[str, dict[str, Any]] = {}
    for raw_line in proc.stdout.splitlines():
        raw_line = raw_line.strip()
        if not raw_line:
            continue
        row = json.loads(raw_line)
        cid = str(row["id"])
        if "output" in row and isinstance(row["output"], str):
            row["output"] = row["output"].strip()
        results[cid] = row
    return results


def check_stage2_tidy_active(repo_root: Path = REPO_ROOT, php_bin: str = "php") -> bool:
    """Verify PHP CLI FFI + libtidy.so.58 Stage 2 purification is active."""
    probe_code = (
        "require_once 'text-wiki/Text/Wiki/Internal/Stage2Purifier.php';"
        "echo Text_Wiki_Internal_Stage2Purifier::purifyRecoveredHtml('<p><b>x</p>');"
    )
    try:
        proc = subprocess.run(
            [php_bin, "-r", probe_code],
            cwd=str(repo_root),
            capture_output=True,
            text=True,
            timeout=10,
        )
    except (OSError, subprocess.SubprocessError):
        return False
    return proc.returncode == 0 and "</b>" in proc.stdout


# ---------------------------------------------------------------------------
# (d) Standard harness-noise normalization & diffing
# ---------------------------------------------------------------------------

_NOISE_SUBSTITUTIONS: tuple[tuple[re.Pattern[str], str], ...] = (
    (re.compile(r"bibcite-(?:\d+-)?(\d+)-[0-9a-f]+"), r"bibcite-SEED-\1-HEX"),
    (re.compile(r"bibitem-(?:\d+-)?(\d+)"), r"bibitem-SEED-\1"),
    (re.compile(r"footnote-(?:\d+-)?(\d+)"), r"footnote-SEED-\1"),
    (re.compile(r"footnoteref-(?:\d+-)?(\d+)"), r"footnoteref-SEED-\1"),
    (re.compile(r"tabView[0-9a-f]+"), "tabView0"),
    (re.compile(r"wiki-tabview-[0-9a-f]+"), "wiki-tabview-0"),
    (re.compile(r"https?://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/"), "/"),
    (re.compile(r"equation-[0-9a-f]+"), "equation-HEX"),
    (re.compile(r"math-inline-[0-9a-f]+"), "math-inline-HEX"),
)
_IFRAME_HASH_RE = re.compile(r"/local--html/[^\"'\s<>]+")


def normalize_harness_noise(
    html: str,
    *,
    normalize_iframe_urls: bool = False,
) -> str:
    """Normalize deterministic-ignoring harness noise (random IDs, seeds, CDN hashes)."""
    s = html.strip()
    for pattern, repl in _NOISE_SUBSTITUTIONS:
        s = pattern.sub(repl, s)
    if normalize_iframe_urls:
        s = _IFRAME_HASH_RE.sub("/local--html/HASH", s)
    return s


def html_equal_normalized(
    a: str,
    b: str,
    *,
    normalize_iframe_urls: bool = False,
) -> bool:
    return normalize_harness_noise(
        a, normalize_iframe_urls=normalize_iframe_urls
    ) == normalize_harness_noise(b, normalize_iframe_urls=normalize_iframe_urls)


def unified_html_diff(
    local_html: str,
    live_html: str,
    *,
    normalize: bool = True,
    normalize_iframe_urls: bool = False,
) -> str:
    """Return a unified diff between local PHP output and live Wikidot HTML."""
    left = (
        normalize_harness_noise(local_html, normalize_iframe_urls=normalize_iframe_urls)
        if normalize
        else local_html.strip()
    )
    right = (
        normalize_harness_noise(live_html, normalize_iframe_urls=normalize_iframe_urls)
        if normalize
        else live_html.strip()
    )
    if left == right:
        return ""
    return "".join(
        difflib.unified_diff(
            left.splitlines(keepends=True),
            right.splitlines(keepends=True),
            fromfile="local_php",
            tofile="live_wikidot",
        )
    )


# ---------------------------------------------------------------------------
# (c) Paced Account A/B/C AMC live capture client
# ---------------------------------------------------------------------------

@dataclass(frozen=True)
class SandboxAccount:
    """Loaded Wikidot sandbox credentials (password redacted in repr)."""

    label: str
    username: str
    password: str
    site: str = "sandbox-for-codex"
    site_url: str = DEFAULT_SANDBOX_URL
    email: str = ""

    def __repr__(self) -> str:
        return (
            f"SandboxAccount(label={self.label!r}, username={self.username!r}, "
            f"password='***', site={self.site!r}, site_url={self.site_url!r})"
        )


def _parse_shell_exports(stdout: str) -> dict[str, str]:
    values: dict[str, str] = {}
    for line in stdout.splitlines():
        line = line.strip()
        if not line.startswith("export "):
            continue
        body = line[len("export "):]
        if "=" not in body:
            continue
        key, raw_val = body.split("=", 1)
        tokens = shlex.split(raw_val)
        values[key.strip()] = tokens[0] if tokens else ""
    return values


def load_sandbox_account(
    label: str = "A",
    *,
    helper_path: Path | None = None,
    python_bin: str = sys.executable,
) -> SandboxAccount:
    """Load Account A/B/C credentials via ``wikidot_sandbox_accounts.py``."""
    label = label.upper()
    if label not in ("A", "B", "C"):
        raise ValueError(f"account label must be A, B, or C (got {label!r})")
    helper = (
        helper_path
        if helper_path is not None
        else Path(
            os.environ.get("WIKIDOT_SANDBOX_ACCOUNTS_HELPER", str(DEFAULT_ACCOUNTS_HELPER))
        ).expanduser()
    )
    if not helper.is_file():
        raise FileNotFoundError(f"sandbox accounts helper not found: {helper}")
    proc = subprocess.run(
        [python_bin, str(helper), "env", label],
        capture_output=True,
        text=True,
        timeout=15,
        check=True,
    )
    exports = _parse_shell_exports(proc.stdout)
    username = exports.get("WIKIDOT_USERNAME", "")
    password = exports.get("WIKIDOT_PASSWORD", "")
    if not username or not password:
        raise RuntimeError(f"helper returned incomplete credentials for account {label}")
    return SandboxAccount(
        label=label,
        username=username,
        password=password,
        site=exports.get("WIKIDOT_SANDBOX_SITE", "sandbox-for-codex"),
        site_url=normalize_sandbox_url(exports.get("WIKIDOT_SANDBOX_URL", DEFAULT_SANDBOX_URL)),
        email=exports.get("WIKIDOT_EMAIL", ""),
    )


class Pacer:
    """Enforces a minimum inter-mutation delay (>= 2.6s by default)."""

    def __init__(
        self,
        min_interval_sec: float = MIN_PACE_SEC,
        *,
        allow_unsafe_pace: bool = False,
        clock: Callable[[], float] = time.monotonic,
        sleeper: Callable[[float], None] = time.sleep,
    ) -> None:
        if not allow_unsafe_pace and min_interval_sec < MIN_PACE_SEC:
            raise ValueError(
                f"min_interval_sec must be >= {MIN_PACE_SEC}s (got {min_interval_sec}s)"
            )
        self.min_interval_sec = float(min_interval_sec)
        self._clock = clock
        self._sleeper = sleeper
        self._last_ts: float | None = None

    def wait(self) -> float:
        """Sleep if needed to respect ``min_interval_sec``. Returns seconds slept."""
        now = self._clock()
        slept = 0.0
        if self._last_ts is not None:
            remaining = self.min_interval_sec - (now - self._last_ts)
            if remaining > 0:
                self._sleeper(remaining)
                slept = remaining
        self.mark()
        return slept

    def mark(self) -> None:
        """Start the next interval after a mutation has completed."""
        self._last_ts = self._clock()


def extract_listpages_content(amc_body: str) -> str:
    """Extract inner rendered HTML from a ``list/ListPagesModule`` AMC response body."""
    match = re.search(
        r'<div\s+class="list-pages-item"[^>]*>(.*?)</div>\s*</div>\s*$',
        amc_body.strip(),
        flags=re.DOTALL,
    )
    if match:
        return match.group(1).strip()
    # Fallback for single-wrapper ListPagesModule payloads
    match2 = re.search(
        r'<div\s+class="list-pages-item"[^>]*>(.*)</div>',
        amc_body.strip(),
        flags=re.DOTALL,
    )
    if match2:
        return match2.group(1).strip()
    # separate=no can return the box alone, including for nested content.
    box = re.fullmatch(r'<div class="list-pages-box">(.*)</div>', amc_body.strip(), re.DOTALL)
    if box:
        return box.group(1).strip()
    raise LiveCaptureError("could not locate ListPagesModule content")


def extract_saved_page(document: str) -> tuple[str, str]:
    """Read the numeric page ID and rendered fragment without reserializing HTML."""
    page_id = re.search(r"WIKIREQUEST\.info\.pageId\s*=\s*(\d+)\s*;", document)
    # Delimit by the page chrome. The fragment can contain arbitrary nested
    # divs, and cutting at its first </div> silently truncates the evidence.
    content = re.search(
        r'<div id="page-content">(.*?)</div>\s*'
        r'(?:<div class="page-tags">.*?</div>\s*)?'
        r'<div class="page-info-break"></div>'
        r'\s*<div class="page-options-container">',
        document,
        re.DOTALL,
    )
    if not page_id or not content:
        raise LiveCaptureError("missing saved page ID or #page-content boundary")
    return page_id[1], content[1].strip("\r\n\t ")


def extract_viewsource_text(amc_body: str) -> str:
    """Extract raw wikitext source from a ``viewsource/ViewSourceModule`` AMC response."""
    match = re.search(
        r'<div\s+class="page-source"[^>]*>(.*?)</div>',
        amc_body,
        flags=re.DOTALL,
    )
    if not match:
        raise LiveCaptureError("could not locate .page-source in ViewSourceModule response")
    raw = match.group(1)
    # ViewSourceModule encodes newlines as <br /> + literal newline and spaces as &nbsp;
    raw = re.sub(r"<br\s*/?>\r?\n?", "\n", raw)
    # ViewSource turns include targets and page links into clickable
    # anchors. Remove only its markup, before decoding authored entities.
    raw = re.sub(r'<a\b[^>]*>(.*?)</a>', r'\1', raw, flags=re.DOTALL)
    raw = raw.replace("&nbsp;", " ")
    text = html_lib.unescape(raw)
    # ViewSourceModule indents its first line with a single template tab.
    # Preserve any further authored whitespace, including leading blank lines.
    if text.startswith("\n\t"):
        text = text[2:]
    elif text.startswith("\n"):
        text = text[1:]
    if text.endswith("\n"):
        text = text[:-1]
    return text


def verify_saved_source_matches(expected_source: str, saved_source: str) -> bool:
    """Compare saved page source against submitted source after CRLF normalization."""
    return normalize_source_crlf(saved_source) == normalize_source_crlf(expected_source)


class SandboxAMCClient:
    """Authenticated Wikidot Ajax Module Connector client with pacing and offline lock."""

    def __init__(
        self,
        account: SandboxAccount,
        *,
        pace_sec: float = MIN_PACE_SEC,
        timeout_sec: float = 30.0,
        pacer: Pacer | None = None,
    ) -> None:
        self.account = account
        self.site_url = normalize_sandbox_url(account.site_url)
        self.timeout_sec = timeout_sec
        self.pacer = pacer if pacer is not None else Pacer(min_interval_sec=pace_sec)
        self.token7 = secrets.token_hex(16)
        self.cookie_jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
            _PreservePostRedirectHandler(),
            urllib.request.HTTPCookieProcessor(self.cookie_jar)
        )
        self._logged_in = False

    def _cookie_header(self) -> str:
        parts = [f"wikidot_token7={self.token7}"]
        for c in self.cookie_jar:
            if c.name != "wikidot_token7":
                parts.append(f"{c.name}={c.value}")
        return "; ".join(parts)

    def login(self) -> None:
        """Authenticate against Wikidot's Login2Action endpoint."""
        assert_live_allowed()
        form = urllib.parse.urlencode(
            {
                "login": self.account.username,
                "password": self.account.password,
                "action": "Login2Action",
                "event": "login",
                "callbackIndex": "0",
                "wikidot_token7": self.token7,
            }
        ).encode("utf-8")
        req = urllib.request.Request(
            LOGIN_URL,
            data=form,
            headers={
                "Content-Type": "application/x-www-form-urlencoded",
                "Cookie": f"wikidot_token7={self.token7}",
                "User-Agent": "wikidot-php-reference-live-harness/1.0",
            },
        )
        with self.opener.open(req, timeout=self.timeout_sec) as resp:
            resp.read()
        has_session = any(c.name == "WIKIDOT_SESSION_ID" for c in self.cookie_jar)
        if not has_session:
            raise LiveCaptureError(
                f"Wikidot login did not yield WIKIDOT_SESSION_ID for account {self.account.label}"
            )
        self._logged_in = True

    def amc_post(self, fields: dict[str, Any]) -> dict[str, Any]:
        """Issue one authenticated AMC POST to ``ajax-module-connector.php``."""
        assert_live_allowed()
        if not self._logged_in:
            self.login()
        payload = dict(fields)
        payload.setdefault("callbackIndex", "0")
        payload["wikidot_token7"] = self.token7
        encoded = urllib.parse.urlencode(payload).encode("utf-8")
        req = urllib.request.Request(
            f"{self.site_url}/ajax-module-connector.php",
            data=encoded,
            headers={
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
                "Cookie": self._cookie_header(),
                "Referer": f"{self.site_url}/",
                "User-Agent": "wikidot-php-reference-live-harness/1.0",
            },
        )
        with self.opener.open(req, timeout=self.timeout_sec) as resp:
            raw = resp.read().decode("utf-8", errors="replace")
        data = json.loads(raw)
        if not isinstance(data, dict):
            raise LiveCaptureError(f"unexpected AMC response type: {type(data).__name__}")
        return data

    def read_listpages_body(self, slug: str, module_body: str = "%%content%%") -> str:
        data = self.amc_post(
            {
                "moduleName": "list/ListPagesModule",
                "fullname": slug,
                "module_body": module_body,
                "separate": "no",
            }
        )
        if data.get("status") != "ok":
            raise LiveCaptureError(f"ListPagesModule failed for {slug}: {data.get('status')}")
        return str(data.get("body", ""))

    def read_listpages_content(self, slug: str) -> str:
        """Read rendered ``%%content%%`` HTML for ``slug`` via authenticated AMC."""
        body = self.read_listpages_body(slug, module_body="%%content%%")
        return extract_listpages_content(body)

    def read_saved_page(self, slug: str) -> tuple[str, str]:
        """Fetch the actual saved page. A new page can briefly return 404."""
        assert_live_allowed()
        if not self._logged_in:
            self.login()
        url = f"{self.site_url}/{urllib.parse.quote(slug, safe=':')}"
        req = urllib.request.Request(url, headers={
            "User-Agent": "wikidot-php-reference-live-harness/1.0",
        })
        req.add_unredirected_header("Cookie", self._cookie_header())
        for delay in (0, 2, 4):
            if delay:
                time.sleep(delay)
            try:
                with self.opener.open(req, timeout=self.timeout_sec) as resp:
                    return extract_saved_page(resp.read().decode("utf-8"))
            except urllib.error.HTTPError as exc:
                if exc.code != 404:
                    raise
                exc.close()
        raise LiveCaptureError(f"saved page unavailable for {slug}")

    def read_page_id(self, slug: str) -> str:
        return self.read_saved_page(slug)[0]

    def read_viewsource(self, slug: str, *, page_id: str | None = None) -> str:
        """Read saved raw wikitext source via ``viewsource/ViewSourceModule``."""
        if page_id is None:
            page_id = self.read_page_id(slug)
        data = self.amc_post(
            {
                "moduleName": "viewsource/ViewSourceModule",
                "page_id": page_id,
            }
        )
        if data.get("status") != "ok":
            raise LiveCaptureError(f"ViewSourceModule failed for {slug}: {data.get('status')}")
        return extract_viewsource_text(str(data.get("body", "")))

    def save_page(
        self,
        slug: str,
        source: str,
        *,
        title: str | None = None,
        comments: str = "automated parity capture",
        max_retries: int = 2,
    ) -> None:
        """Acquire edit lock and save ``source`` to ``slug`` with >=2.6s pacing."""
        assert_live_allowed()
        page_title = title if title is not None else slug
        for attempt in range(max_retries + 1):
            self.pacer.wait()
            lock = self.amc_post(
                {
                    "moduleName": "edit/PageEditModule",
                    "mode": "page",
                    "wiki_page": slug,
                    "force_lock": "yes",
                }
            )
            if lock.get("status") != "ok":
                if lock.get("status") == "try_again" and attempt < max_retries:
                    continue
                raise LiveCaptureError(f"PageEditModule failed for {slug}: {lock.get('status')}")

            save_fields: dict[str, Any] = {
                "action": "WikiPageAction",
                "event": "savePage",
                "moduleName": "Empty",
                "wiki_page": slug,
                "title": page_title,
                "source": source,
                "comments": comments,
                "lock_id": lock.get("lock_id", ""),
                "lock_secret": lock.get("lock_secret", ""),
            }
            if lock.get("page_revision_id"):
                save_fields["revision_id"] = lock["page_revision_id"]

            res = self.amc_post(save_fields)
            self.pacer.mark()
            if res.get("status") == "ok":
                return
            if res.get("status") == "try_again":
                # Per wikidot-sandbox-access: verify whether save landed before retrying.
                try:
                    existing = self.read_viewsource(slug)
                    if verify_saved_source_matches(source, existing):
                        return
                except LiveCaptureError:
                    pass
                if attempt < max_retries:
                    continue
            raise LiveCaptureError(f"savePage failed for {slug}: {res.get('status')}")

    def save_tags(
        self,
        page_id: str,
        tags: list[str] | tuple[str, ...],
        *,
        max_retries: int = 2,
    ) -> None:
        """Set page tags via ``WikiPageAction/saveTags`` with >=2.6s pacing."""
        assert_live_allowed()
        joined = " ".join(str(t) for t in tags)
        for attempt in range(max_retries + 1):
            self.pacer.wait()
            res = self.amc_post(
                {
                    "action": "WikiPageAction",
                    "event": "saveTags",
                    "moduleName": "Empty",
                    "pageId": str(page_id),
                    "tags": joined,
                }
            )
            self.pacer.mark()
            if res.get("status") == "ok":
                return
            if res.get("status") == "try_again" and attempt < max_retries:
                continue
            detail = res.get("message")
            suffix = f" ({detail})" if detail else ""
            raise LiveCaptureError(
                f"saveTags failed for page {page_id}: {res.get('status')}{suffix}"
            )

    def capture_case(
        self,
        case: dict[str, Any],
        slug: str,
    ) -> dict[str, Any]:
        """Save, optionally set tags, read ``#page-content``, and verify source."""
        source = str(case["source"])
        raw_tags = case.get("tags")
        tags = [str(t) for t in raw_tags] if isinstance(raw_tags, list) else None
        self.save_page(slug, source, title=str(case.get("id", slug)))
        page_id, live_html = self.read_saved_page(slug)
        if tags is not None:
            self.save_tags(page_id, tags)
            page_id, live_html = self.read_saved_page(slug)
        saved_source = self.read_viewsource(slug, page_id=page_id)
        matches = verify_saved_source_matches(source, saved_source)
        rec: dict[str, Any] = {
            "slug": slug,
            "url": f"{self.site_url}/{slug}",
            "page_id": page_id,
            "source": source,
            "source_sha256": sha256_text(source),
            "live_html": live_html,
            "saved_source_matches": matches,
        }
        if tags is not None:
            rec["tags"] = tags
        if not matches:
            rec["saved_source"] = saved_source
        return rec


# ---------------------------------------------------------------------------
# (e) Automatic conformance/refcorrNNN scaffolding
# ---------------------------------------------------------------------------

_VERIFY_TEMPLATE = '''#!/usr/bin/env python3
"""Verify REFCORR{round_num}: {summary}

Offline verifier (zero live HTTP calls): validates cases.jsonl SHA-256 pins,
expected.json normalized renders against the current tree{extra_doc}.
"""
from __future__ import annotations

import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

BEFORE_MAP: dict[str, str] = {before_map_json}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_html(html: str) -> str:
    s = html.strip()
    s = re.sub(r"bibcite-(?:\\d+-)?(\\d+)-[0-9a-f]+", r"bibcite-SEED-\\1-HEX", s)
    s = re.sub(r"bibitem-(?:\\d+-)?(\\d+)", r"bibitem-SEED-\\1", s)
    s = re.sub(r"footnote-(?:\\d+-)?(\\d+)", r"footnote-SEED-\\1", s)
    s = re.sub(r"footnoteref-(?:\\d+-)?(\\d+)", r"footnoteref-SEED-\\1", s)
    s = re.sub(r"tabView[0-9a-f]+", "tabView0", s)
    s = re.sub(r"wiki-tabview-[0-9a-f]+", "wiki-tabview-0", s)
    s = re.sub(r"https?://d3g0gp89917ko0\\.cloudfront\\.net/v--[0-9a-f]+/", "/", s)
    return s


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps(
            {{k: c[k] for k in ("id", "source", "tags", "page", "slug", "users", "files") if k in c}},
            ensure_ascii=False,
        )
        + "\\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", "-d", "pcov.enabled=0", str(repo_root / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=repo_root,
        timeout=60,
        check=True,
    )
    out: dict[str, str] = {{}}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").strip()
    return out


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    assert len(cases) == {case_count}, f"expected {case_count} cases, got {{len(cases)}}"

    captures_path = HERE / "captures.json"
    cap_cases: dict = {{}}
    if captures_path.is_file():
        captures = json.loads(captures_path.read_text(encoding="utf-8"))
        prov = captures.get("provenance", {{}})
        assert prov.get("round") == "REFCORR{round_num}", f"unexpected round: {{prov.get('round')}}"
        assert prov.get("saved_source_matches") is True
        cap_cases = captures.get("cases", {{}})

    for c in cases:
        cid = c["id"]
        assert sha256(c["source"]) == c["source_sha256"], f"sha256 mismatch for {{cid}}"
        assert cid in expected, f"missing expected for {{cid}}"
        if cap_cases:
            assert cid in cap_cases, f"missing capture for {{cid}}"
            assert cap_cases[cid]["source"] == c["source"], f"capture source mismatch for {{cid}}"
            assert cap_cases[cid]["saved_source_matches"] is True, f"saved_source_matches false for {{cid}}"
            assert norm_html(cap_cases[cid]["live_html"]) == norm_html(expected[cid]), (
                f"live != expected for {{cid}}"
            )

    current = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        assert norm_html(current[cid]) == norm_html(expected[cid]), (
            f"current != expected for {{cid}}:\\n  got={{current[cid]!r}}\\n  exp={{expected[cid]!r}}"
        )

    after_path = HERE / "after-render.jsonl"
    if after_path.is_file():
        after_rec = {{
            row["id"]: row.get("output", "").strip()
            for row in (
                json.loads(line)
                for line in after_path.read_text(encoding="utf-8").splitlines()
                if line.strip()
            )
        }}
        for c in cases:
            cid = c["id"]
            assert norm_html(after_rec[cid]) == norm_html(expected[cid]), (
                f"after-render != expected for {{cid}}"
            )

    before_path = HERE / "before-render.jsonl"
    if BEFORE_MAP and before_path.is_file():
        before_rec = {{
            row["id"]: row.get("output", "").strip()
            for row in (
                json.loads(line)
                for line in before_path.read_text(encoding="utf-8").splitlines()
                if line.strip()
            )
        }}
        with tempfile.TemporaryDirectory(prefix="refcorr{round_num}_before_") as td:
            tmp_root = Path(td)
            for sub in ("text-wiki", "wikidot-root", "harness"):
                shutil.copytree(ROOT / sub, tmp_root / sub)
            for src_name, rel_dst in BEFORE_MAP.items():
                shutil.copy2(HERE / src_name, tmp_root / rel_dst)
            replayed = run_batch(tmp_root, cases)
            for c in cases:
                cid = c["id"]
                assert norm_html(replayed[cid]) == norm_html(before_rec[cid]), (
                    f"before-render replay mismatch for {{cid}}"
                )
                if c.get("role") == "correction":
                    assert norm_html(replayed[cid]) != norm_html(expected[cid]), (
                        f"correction case {{cid}} did not change between before and after"
                    )

    print("PASS: REFCORR{round_num} verified {{}}/{{}} cases.".format(len(cases), len(cases)))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
'''


def scaffold_refcorr(
    round_num: int,
    cases: Sequence[dict[str, Any]],
    expected: dict[str, str],
    *,
    out_dir: Path,
    captures: dict[str, Any] | None = None,
    before_renders: dict[str, str] | None = None,
    after_renders: dict[str, str] | None = None,
    before_map: dict[str, str] | None = None,
    summary: str = "live-parity conformance suite",
    write_doc: bool = False,
) -> Path:
    """Scaffold a self-contained ``conformance/refcorrNNN`` directory."""
    out_dir.mkdir(parents=True, exist_ok=True)

    pinned_cases: list[dict[str, Any]] = []
    for c in cases:
        row = dict(c)
        row["source_sha256"] = sha256_text(str(row["source"]))
        row.setdefault("role", "correction")
        pinned_cases.append(row)
    write_cases_jsonl(out_dir / "cases.jsonl", pinned_cases)

    ordered_expected = {str(c["id"]): expected[str(c["id"])] for c in pinned_cases}
    (out_dir / "expected.json").write_text(
        json.dumps(ordered_expected, indent=2, ensure_ascii=False) + "\n",
        encoding="utf-8",
    )

    if captures is not None:
        (out_dir / "captures.json").write_text(
            json.dumps(captures, indent=2, ensure_ascii=False) + "\n",
            encoding="utf-8",
        )

    if before_renders is not None:
        write_cases_jsonl(
            out_dir / "before-render.jsonl",
            [{"id": str(c["id"]), "output": before_renders[str(c["id"])]} for c in pinned_cases],
        )

    if after_renders is not None:
        write_cases_jsonl(
            out_dir / "after-render.jsonl",
            [{"id": str(c["id"]), "output": after_renders[str(c["id"])]} for c in pinned_cases],
        )

    extra_parts: list[str] = []
    if captures is not None:
        extra_parts.append("captures.json provenance")
    if before_map:
        extra_parts.append("temporary-directory before-render replay")
    extra_doc = (", " + ", ".join(extra_parts)) if extra_parts else ""

    verifier_path = out_dir / f"verify_refcorr{round_num}.py"
    verifier_src = _VERIFY_TEMPLATE.format(
        round_num=round_num,
        summary=summary,
        extra_doc=extra_doc,
        before_map_json=json.dumps(before_map or {}, indent=4, ensure_ascii=False),
        case_count=len(pinned_cases),
    )
    verifier_path.write_text(verifier_src, encoding="utf-8")
    verifier_path.chmod(verifier_path.stat().st_mode | stat.S_IXUSR | stat.S_IXGRP | stat.S_IXOTH)

    if write_doc:
        doc_path = out_dir / f"CORRECTION-REFCORR{round_num}.md"
        doc_path.write_text(
            f"# REFCORR{round_num}\n\n"
            f"Date: {date.today().isoformat()}\n\n"
            f"Summary: {summary}\n\n"
            f"Cases: {len(pinned_cases)}\n",
            encoding="utf-8",
        )

    return out_dir


# ---------------------------------------------------------------------------
# CLI interface
# ---------------------------------------------------------------------------

def _cmd_dedup(args: argparse.Namespace) -> int:
    index = load_conformance_source_hashes(
        repo_root=args.repo_root,
        include_ufffd=args.include_ufffd,
    )
    cases = load_cases_jsonl(args.input)
    novel, dupes = index.filter_novel(cases)
    if args.out:
        write_cases_jsonl(args.out, novel)
    print(
        json.dumps(
            {
                "files_scanned": index.files_scanned,
                "existing_unique_hashes": len(index.normalized_hashes),
                "input_cases": len(cases),
                "novel_cases": len(novel),
                "duplicate_cases": len(dupes),
                "duplicate_ids": [c["id"] for c in dupes],
            },
            indent=2,
        )
    )
    return 0


def _cmd_render(args: argparse.Namespace) -> int:
    cases = load_cases_jsonl(args.input)
    rendered = run_local_batch(
        cases,
        mode=args.mode,
        repo_root=args.repo_root,
        timeout_sec=args.timeout,
    )
    rows = [rendered[str(c["id"])] for c in cases if str(c["id"]) in rendered]
    if args.out:
        write_cases_jsonl(args.out, rows)
    else:
        for row in rows:
            print(_jsonl_record(row))
    return 0


def _cmd_capture(args: argparse.Namespace) -> int:
    cases = load_cases_jsonl(args.input)
    if args.dedup:
        index = load_conformance_source_hashes(repo_root=args.repo_root, include_ufffd=True)
        cases, dupes = index.filter_novel(cases)
        if dupes:
            print(
                f"Filtered {len(dupes)} duplicate case(s); {len(cases)} novel remaining.",
                file=sys.stderr,
            )

    if not args.local_only:
        # Page-relative resources and self-links depend on the saved slug.
        cases = [dict(case, page=f"{args.slug_prefix}{idx:02d}") for idx, case in enumerate(cases, 1)]
    local_results = run_local_batch(cases, mode="render", repo_root=args.repo_root)

    if args.local_only:
        payload: dict[str, Any] = {
            "mode": "local-only",
            "stage2_tidy_active": check_stage2_tidy_active(args.repo_root),
            "case_count": len(cases),
            "cases": {
                str(c["id"]): {
                    "source": c["source"],
                    "source_sha256": sha256_text(str(c["source"])),
                    "local_html": local_results[str(c["id"])].get("output", ""),
                    "local_normalized": normalize_harness_noise(
                        local_results[str(c["id"])].get("output", ""),
                        normalize_iframe_urls=args.normalize_iframe_urls,
                    ),
                }
                for c in cases
            },
        }
        encoded = json.dumps(payload, indent=2, ensure_ascii=False) + "\n"
        if args.out:
            args.out.parent.mkdir(parents=True, exist_ok=True)
            args.out.write_text(encoded, encoding="utf-8")
        else:
            sys.stdout.write(encoded)
        return 0

    assert_live_allowed(local_only=False)
    account = load_sandbox_account(args.account)
    client = SandboxAMCClient(account, pace_sec=args.pace)
    client.login()

    captured_cases: dict[str, Any] = {}
    mismatches: list[str] = []
    all_sources_matched = True
    for case in cases:
        cid = str(case["id"])
        slug = case["page"]
        rec = client.capture_case(case, slug)
        local_html = local_results[cid].get("output", "")
        diff = unified_html_diff(
            local_html,
            rec["live_html"],
            normalize_iframe_urls=args.normalize_iframe_urls,
        )
        rec["local_html"] = local_html
        rec["matches_local"] = (diff == "")
        if diff:
            rec["diff"] = diff
            mismatches.append(cid)
        if not rec["saved_source_matches"]:
            all_sources_matched = False
            hint = (
                " (submitted source has trailing whitespace, which Wikidot savePage trims)"
                if str(case["source"]) != str(case["source"]).rstrip()
                else ""
            )
            sys.stderr.write(
                f"WARNING: saved_source_matches=False for {cid} ({slug}){hint}\n"
            )
        captured_cases[cid] = rec

    out_payload = {
        "provenance": {
            "round": args.round_label or "LIVE-CAPTURE",
            "date": date.today().isoformat(),
            "site": account.site_url,
            "account": account.label,
            "slug_prefix": args.slug_prefix,
            "pace_seconds": args.pace,
            "capture_method": "authenticated GET #page-content + viewsource/ViewSourceModule",
            "saved_source_matches": all_sources_matched,
        },
        "summary": {
            "total": len(cases),
            "local_mismatches": len(mismatches),
            "mismatch_ids": mismatches,
        },
        "cases": captured_cases,
    }
    encoded = json.dumps(out_payload, indent=2, ensure_ascii=False) + "\n"
    if args.out:
        args.out.parent.mkdir(parents=True, exist_ok=True)
        args.out.write_text(encoded, encoding="utf-8")
    else:
        sys.stdout.write(encoded)
    return 0 if all_sources_matched else 1


def _cmd_scaffold(args: argparse.Namespace) -> int:
    cases = load_cases_jsonl(args.cases)
    if args.expected:
        expected = json.loads(args.expected.read_text(encoding="utf-8"))
    else:
        rendered = run_local_batch(cases, mode="render", repo_root=args.repo_root)
        expected = {str(c["id"]): rendered[str(c["id"])].get("output", "") for c in cases}

    captures = (
        json.loads(args.captures.read_text(encoding="utf-8"))
        if args.captures is not None
        else None
    )
    before_map: dict[str, str] = {}
    for item in args.before_map or []:
        if "=" not in item:
            raise ValueError(f"--before-map entry must be SNAP_FILE=REL_PATH (got {item!r})")
        snap, rel = item.split("=", 1)
        before_map[snap] = rel

    out_dir = (
        args.out_dir
        if args.out_dir is not None
        else args.repo_root / "conformance" / f"refcorr{args.round_num}"
    )
    scaffold_refcorr(
        args.round_num,
        cases,
        expected,
        out_dir=out_dir,
        captures=captures,
        before_map=before_map or None,
        summary=args.summary,
        write_doc=args.write_doc,
    )
    print(f"Scaffolded REFCORR{args.round_num} at {out_dir}")
    return 0


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        description="Reusable live-fuzz, local-render, AMC capture, and REFCORR scaffolding helper.",
    )
    parser.add_argument(
        "--repo-root",
        type=Path,
        default=REPO_ROOT,
        help="Repository root directory (default: auto-detected).",
    )
    sub = parser.add_subparsers(dest="command", required=True)

    p_dedup = sub.add_parser("dedup", help="Filter cases against existing conformance/ source hashes.")
    p_dedup.add_argument("--input", type=Path, required=True, help="Input cases.jsonl file.")
    p_dedup.add_argument("--out", type=Path, default=None, help="Output path for novel cases.jsonl.")
    p_dedup.add_argument("--include-ufffd", action="store_true", help="Also scan conformance-ufffd/.")
    p_dedup.set_defaults(func=_cmd_dedup)

    p_render = sub.add_parser("render", help="Render cases locally via harness/batch.php.")
    p_render.add_argument("--input", type=Path, required=True, help="Input cases.jsonl file.")
    p_render.add_argument(
        "--mode",
        choices=("render", "render-raw", "tokens", "expand"),
        default="render",
    )
    p_render.add_argument("--timeout", type=float, default=60.0)
    p_render.add_argument("--out", type=Path, default=None, help="Output JSONL path.")
    p_render.set_defaults(func=_cmd_render)

    p_cap = sub.add_parser(
        "capture",
        help="Run local render + paced live AMC capture (or --local-only offline dry run).",
    )
    p_cap.add_argument("--input", type=Path, required=True, help="Input cases.jsonl file.")
    p_cap.add_argument("--account", choices=("A", "B", "C"), default="A")
    p_cap.add_argument("--slug-prefix", default="probe-")
    p_cap.add_argument("--round-label", default=None)
    p_cap.add_argument("--pace", type=float, default=MIN_PACE_SEC, help="Seconds between saves (>=2.6).")
    p_cap.add_argument("--dedup", action="store_true", help="Drop cases already in conformance/.")
    p_cap.add_argument("--local-only", action="store_true", help="Offline mode: never contact Wikidot.")
    p_cap.add_argument("--normalize-iframe-urls", action="store_true")
    p_cap.add_argument("--out", type=Path, default=None, help="Output JSON path.")
    p_cap.set_defaults(func=_cmd_capture)

    p_scaf = sub.add_parser("scaffold", help="Scaffold a conformance/refcorrNNN directory.")
    p_scaf.add_argument("--round", dest="round_num", type=int, required=True)
    p_scaf.add_argument("--cases", type=Path, required=True)
    p_scaf.add_argument("--expected", type=Path, default=None)
    p_scaf.add_argument("--captures", type=Path, default=None)
    p_scaf.add_argument("--before-map", action="append", default=None)
    p_scaf.add_argument("--summary", default="live-parity conformance suite")
    p_scaf.add_argument("--write-doc", action="store_true")
    p_scaf.add_argument("--out-dir", type=Path, default=None)
    p_scaf.set_defaults(func=_cmd_scaffold)

    return parser


def main(argv: Sequence[str] | None = None) -> int:
    parser = build_parser()
    args = parser.parse_args(argv)
    return int(args.func(args))


if __name__ == "__main__":
    raise SystemExit(main())
