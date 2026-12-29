#!/usr/bin/env python3
"""Offline unit tests for scripts/run_conformance.py and scripts/live_sandbox_harness.py.

Runs strictly offline (zero live Wikidot network calls).
"""
from __future__ import annotations

import hashlib
import io
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock
from urllib.error import HTTPError

SCRIPTS_DIR = Path(__file__).resolve().parent
REPO_ROOT = SCRIPTS_DIR.parent
if str(SCRIPTS_DIR) not in sys.path:
    sys.path.insert(0, str(SCRIPTS_DIR))

import conformance_index as index
import conformance_rounds as rounds
import live_sandbox_harness as lsh
import record_live_modules as recorder
import render_diff as rd
import run_coverage as cov


class TestRenderDiff(unittest.TestCase):
    CASES = [{"id": "a", "source": "**bold**"}, {"id": "b", "source": "one\u2028two"}]

    def write(self, root, name, cases):
        path = Path(root) / name
        path.write_text("".join(json.dumps(c, ensure_ascii=False) + "\n" for c in cases), encoding="utf-8")
        return path

    def test_inputs_are_deduplicated_and_keep_unicode_line_separators(self):
        with tempfile.TemporaryDirectory() as root:
            first = self.write(root, "x.jsonl", self.CASES)
            again = self.write(root, "y.jsonl", [{"case_id": "c", "source": "**bold**"}])
            self.assertEqual(sorted(c["source"] for c in rd.load_inputs([first, again])), ["**bold**", "one\u2028two"])
            self.assertEqual([c["source"] for c in lsh.load_cases_jsonl(first)], ["**bold**", "one\u2028two"])

    def test_reports_only_the_cases_whose_output_changed(self):
        with tempfile.TemporaryDirectory() as root:
            tree = Path(root) / "tree"
            tree.mkdir()
            rd.extract_tree("HEAD", tree)
            rule = tree / "text-wiki/Text/Wiki/Render/Xhtml/Strong.php"
            rule.write_text(rule.read_text().replace("<strong", "<b").replace("</strong", "</b"))
            inputs = rd.load_inputs([self.write(root, "x.jsonl", self.CASES)])
            changes = list(rd.compare(REPO_ROOT, tree, ["tokens", "render"], inputs, 2, 60))
            self.assertEqual([(mode, case["source"]) for mode, case, _, _ in changes], [("render", "**bold**")])


class TestCoverage(unittest.TestCase):
    def test_nested_archive_requires_exact_readback_and_both_digests(self):
        with tempfile.TemporaryDirectory() as root, mock.patch.object(cov, "REPO", root):
            path = Path(root) / "conformance/group/subgroup/captures.json"
            path.parent.mkdir(parents=True)
            row = dict(source="測試", html="content", saved_source_matches=True,
                       fullname="page", tags=["tag"])
            for key in ("source", "html"):
                row[key + "_sha256"] = hashlib.sha256(row[key].encode()).hexdigest()
            path.write_text(json.dumps({"records": [row, dict(row, saved_source_matches=False),
                                                      dict(row, html_sha256=None)]}))
            case, = cov.archived_cases()
            self.assertEqual((case["source"], case["page"], case["tags"]), ("測試", "page", ["tag"]))
            for key in ("source", "html"):
                path.write_text(json.dumps([{**row, key: "altered"}]))
                with self.assertRaisesRegex(ValueError, key + " digest"):
                    list(cov.archived_cases())

    def test_split_probe_fixtures_require_matching_source(self):
        with tempfile.TemporaryDirectory() as root, mock.patch.object(cov, "REPO", root):
            path = Path(root) / "conformance/next/iftags/captures.json"
            path.parent.mkdir(parents=True)
            row = dict(source="input", html="output", saved_source_matches=True)
            for key in ("source", "html"):
                row[key + "_sha256"] = hashlib.sha256(row[key].encode()).hexdigest()
            path.write_text(json.dumps({"tagged": row}))
            inputs = path.with_name("probe-cases.jsonl")
            probe = dict(id="tagged", source="input", tags=["alpha"])
            inputs.write_text(json.dumps(probe))
            case, = cov.archived_cases()
            self.assertEqual(case["tags"], ["alpha"])
            inputs.write_text(json.dumps(dict(probe, source="different")))
            with self.assertRaisesRegex(ValueError, "mismatched source"):
                list(cov.archived_cases())

    def test_archived_tag_and_missing_user_replay(self):
        expected = {}
        for group in ("next/iftags", "refval/user"):
            path = Path(group) / "captures.json"
            rows = json.loads((REPO_ROOT / "conformance" / path).read_bytes())
            for index, row in enumerate(rows.values()):
                if group == "next/iftags" or "does not match any existing user name" in row["html"]:
                    expected[f"{path}:{index}"] = row["html"]
        cases = [case for case in cov.archived_cases() if case["id"] in expected]
        self.assertEqual(len(cases), 30)
        output = subprocess.check_output(
            ["php", "harness/batch.php", "render"], cwd=REPO_ROOT, timeout=5, text=True,
            env=dict(os.environ, OFFLINE_LOCK="1", WIKIDOT_LIVE_DISABLED="1"),
            input="".join(json.dumps(case) + "\n" for case in cases))
        actual = [json.loads(line) for line in output.splitlines()]
        self.assertEqual({row["id"]: row["output"] for row in actual}, expected)

    def test_failed_native_validation_stops_before_fault_injection(self):
        with tempfile.TemporaryDirectory() as root, mock.patch.object(sys, "argv", ["cov", "--out", root]), \
                mock.patch.object(cov, "build_corpus", return_value=("corpus", 1)), \
                mock.patch.object(cov, "run_mode", return_value={}) as run:
            with self.assertRaisesRegex(SystemExit, "Stage2Purifier"):
                cov.main()
            self.assertEqual([call.args[1] for call in run.call_args_list], list(cov.MODES))



class TestRunConformance(unittest.TestCase):
    def test_both_kinds_of_suite_run(self) -> None:
        proc = subprocess.run(
            [sys.executable, str(SCRIPTS_DIR / "run_conformance.py"), "--filter", "refcorr(119|408)", "--json", "-"],
            capture_output=True, text=True, timeout=30, check=True,
        )
        data = json.loads(proc.stdout)
        self.assertEqual([row["suite"] for row in data["suites"]], ["conformance/refcorr119/verify_refcorr119.py", "conformance/refcorr408"])
        self.assertEqual((data["passed"], data["failed"]), (2, 0))

    def test_a_damaged_round_fails(self) -> None:
        """Each kind of damage to a good captured round is reported."""
        original = REPO_ROOT / "conformance" / "refcorr387"
        cid = json.loads((original / "cases.jsonl").read_text(encoding="utf-8").split("\n")[0])["id"]

        def edited(name, change):
            def damage(copy):
                data = json.loads((copy / name).read_text(encoding="utf-8"))
                change(data)
                (copy / name).write_text(json.dumps(data), encoding="utf-8")
            return damage

        def capture(field, value):
            return edited("captures.json", lambda data: data["cases"][cid].update({field: value}))

        damages = {
            "differs from expected": edited("expected.json", lambda data: data.update({cid: "x"})),
            "same unique ids": edited("expected.json", lambda data: data.pop(cid)),
            "no capture": edited("captures.json", lambda data: data["cases"].pop(cid)),
            "differs from live": capture("live_html", "x"),
            "captured source differs": capture("source", "x"),
            "no revision_id": capture("revision_id", None),
            "does not confirm": capture("saved_source_matches", False),
            "wrong source_sha256": lambda copy: (copy / "cases.jsonl").write_text(
                (copy / "cases.jsonl").read_text(encoding="utf-8").replace('"source_sha256": "', '"source_sha256": "0'), encoding="utf-8"
            ),
        }
        with tempfile.TemporaryDirectory() as directory:
            copies = {}
            for number, (message, damage) in enumerate(damages.items(), 900):
                copy = Path(directory) / f"refcorr{number}"
                shutil.copytree(original, copy)
                damage(copy)
                copies[copy] = message
            results = rounds.verify_rounds(list(copies), REPO_ROOT)
        for copy, message in copies.items():
            self.assertIn(message, "\n".join(results[copy][1]))

    def test_older_pins_and_saved_source(self) -> None:
        """An older pin may lack Tidy's repair, and a page is rendered from the text Wikidot stored."""
        def round_files(directory, name, source, html, capture=None):
            path = Path(directory) / name
            path.mkdir()
            case = {"id": "c", "source": source, "source_sha256": hashlib.sha256(source.encode()).hexdigest()}
            (path / "cases.jsonl").write_text(json.dumps(case) + "\n", encoding="utf-8")
            (path / "expected.json").write_text(json.dumps({"c": html}), encoding="utf-8")
            (path / "captures.json").write_text(json.dumps({"cases": {"c": capture} if capture else {}}), encoding="utf-8")
            return path

        with tempfile.TemporaryDirectory() as directory:
            unrepaired = round_files(directory, "refcorr001", "a **b** c", "<p>a <strong>b</strong> c")
            wrong = round_files(directory, "refcorr002", "a **b** c", "<p>a <em>b</em> c")
            strict = round_files(directory, "refcorr900", "a **b** c", "<p>a <strong>b</strong> c")
            results = rounds.verify_rounds([unrepaired, wrong, strict], REPO_ROOT)
        self.assertEqual(results[unrepaired], (1, []))
        self.assertIn("differs from expected", results[wrong][1][0])
        self.assertIn("differs from expected", results[strict][1][0])
        self.assertEqual(rounds.batch_input("k", {"source": "a "}, {"saved_source": "a"})["source"], "a")
        self.assertEqual(rounds.batch_input("k", {"source": "a "}, {}, {"saved_source": "a"})["source"], "a")


    def test_a_deliberate_divergence_needs_a_capture_that_differs(self) -> None:
        case = {"id": "c", "source": "a", "source_sha256": hashlib.sha256(b"a").hexdigest()}
        diverging = {**case, "diverges": "a server limit"}
        empty = {"source": "a", "live_html": "", "slug": "s", "page_id": "1", "revision_id": "2", "timestamp": "t", "saved_source_matches": True}

        def problems(case, capture):
            return " ".join(rounds.check_case(case, capture, "<p>a</p>", "<p>a</p>", True))

        self.assertEqual(problems(diverging, empty), "")
        self.assertIn("equals live", problems(diverging, {**empty, "live_html": "<p>a</p>"}))
        self.assertIn("no capture", problems({**diverging, "live": False}, {}))
        self.assertIn("no live_html", problems(diverging, {**empty, "live_html": None}))
        self.assertIn("differs from live", problems(case, empty))
        self.assertIn("no live_html", problems(case, empty))
        self.assertNotIn("no live_html", problems(case, {**empty, "empty_page": True}))


class TestRestrictedRender(unittest.TestCase):
    def test_bibliography_without_entries_does_not_need_the_bibitem_rule(self) -> None:
        source = "[[bibliography]]\nSources consulted\n[[/bibliography]]"
        proc = subprocess.run(
            ["php", "harness/render-restricted.php", "Bibliography"], cwd=REPO_ROOT, text=True,
            input=json.dumps({"id": "a", "source": source}) + "\n", capture_output=True, timeout=30,
        )
        row = json.loads(proc.stdout)
        self.assertNotIn("error", row)
        self.assertIn("Sources consulted", row["output"])


class TestConformanceIndex(unittest.TestCase):
    def test_check_finds_no_problem(self) -> None:
        self.assertEqual(index.check(index.build(REPO_ROOT)), [])


class TestRecordLiveModules(unittest.TestCase):
    def test_only_ids_made_per_render_may_differ(self) -> None:
        page = '<p>a.b</p><div id="u-tab1">x</div><span id="wiki-tab-0-1">y</span><a id="toc0">z</a>'
        self.assertRegex(page, f"^{recorder.literal(page)}$")
        self.assertNotRegex(page.replace("a.b", "acb"), f"^{recorder.literal(page)}$")
        embed = '<div id="wiki-tabview-0a1b2c3d4e5f" class="yui-navset">'
        other = embed.replace("0a1b2c3d", "ffffffff")
        self.assertRegex(other, f"^{recorder.literal(embed)}$")

    def test_a_listing_without_a_wrapper_needs_no_box(self) -> None:
        self.assertIn("list-pages-box", recorder.gap('þmodule "listpages" x%3D%22y%22 þ'))
        self.assertNotIn("list-pages-box", recorder.gap('þmodule "listpages" wrapper%3D%22no%22 þ'))


class TestLiveSandboxHarness(unittest.TestCase):
    def test_offline_lock_blocks_live(self) -> None:
        with self.assertRaises(lsh.LiveAccessDisabledError):
            lsh.assert_live_allowed(local_only=True)
        with self.assertRaises(lsh.LiveAccessDisabledError):
            lsh.assert_live_allowed(env={"OFFLINE_LOCK": "1"})
        with self.assertRaises(lsh.LiveAccessDisabledError):
            lsh.assert_live_allowed(env={"WIKIDOT_LIVE_DISABLED": "1"})

    def test_source_hash_index_dedup(self) -> None:
        index = lsh.load_conformance_source_hashes(repo_root=REPO_ROOT)
        self.assertGreater(index.files_scanned, 100)
        self.assertGreater(len(index.normalized_hashes), 1000)

        # Known case from conformance/refcorr214/cases.jsonl
        existing_src = "x[[footnote]]\n[[ul]]\n[[li]]a[[/li]]\n[[/ul]]\n\ntail\n[[/footnote]]"
        self.assertTrue(index.is_duplicate(existing_src))
        self.assertTrue(index.is_duplicate(existing_src.replace("\n", "\r\n")))

        novel_src = "wave93-slot7-unique-offline-sentinel-source-9a8b7c6d"
        self.assertFalse(index.is_duplicate(novel_src))

        novel, dupes = index.filter_novel(
            [
                {"id": "dup1", "source": existing_src},
                {"id": "nov1", "source": novel_src},
                {"id": "nov1-batch-dup", "source": novel_src},
            ]
        )
        self.assertEqual([c["id"] for c in novel], ["nov1"])
        self.assertEqual([c["id"] for c in dupes], ["dup1", "nov1-batch-dup"])

    def test_local_batch_preserves_attachment_fixture(self) -> None:
        suite = REPO_ROOT / "conformance" / "refcorr378"
        case = json.loads((suite / "cases.jsonl").read_text(encoding="utf-8"))
        expected = json.loads((suite / "expected.json").read_text(encoding="utf-8"))
        rendered = lsh.run_local_batch([case], repo_root=REPO_ROOT)
        self.assertEqual(rendered[case["id"]]["output"], expected[case["id"]])

    def test_local_batch_and_stage2_tidy(self) -> None:
        self.assertTrue(lsh.check_stage2_tidy_active(REPO_ROOT))
        cases = [
            {"id": "c1", "source": "Hello **bold** world."},
            {"id": "c2", "source": "[[iftags +alpha]]yes[[/iftags]]", "tags": ["alpha"]},
        ]
        rendered = lsh.run_local_batch(cases, mode="render", repo_root=REPO_ROOT)
        self.assertEqual(rendered["c1"]["output"], "<p>Hello <strong>bold</strong> world.</p>")
        self.assertEqual(rendered["c2"]["output"], "<p>yes</p>")

        tokens = lsh.run_local_batch([cases[0]], mode="tokens", repo_root=REPO_ROOT)
        self.assertIn("Strong", tokens["c1"]["output"])

    def test_pacer_enforces_minimum_interval(self) -> None:
        with self.assertRaises(ValueError):
            lsh.Pacer(min_interval_sec=1.0)

        now = [100.0]
        sleeps: list[float] = []

        def fake_clock() -> float:
            return now[0]

        def fake_sleep(dt: float) -> None:
            sleeps.append(dt)
            now[0] += dt

        pacer = lsh.Pacer(min_interval_sec=2.6, clock=fake_clock, sleeper=fake_sleep)
        self.assertEqual(pacer.wait(), 0.0)
        now[0] += 0.6
        slept = pacer.wait()
        self.assertAlmostEqual(slept, 2.0, places=5)
        self.assertEqual(len(sleeps), 1)
        now[0] += 1.4  # lock and save latency
        pacer.mark()
        now[0] += 0.5
        self.assertAlmostEqual(pacer.wait(), 2.1)

    def test_account_repr_redacts_password(self) -> None:
        acct = lsh.SandboxAccount(label="A", username="tester", password="super-secret-value")
        self.assertNotIn("super-secret-value", repr(acct))

    def test_amc_html_extractors_and_saved_source_check(self) -> None:
        lp_body = (
            '<div class="list-pages-box">'
            '<div class="list-pages-item"><p>Hello <strong>world</strong></p></div>'
            "</div>"
        )
        self.assertEqual(
            lsh.extract_listpages_content(lp_body),
            "<p>Hello <strong>world</strong></p>",
        )

        vs_body = (
            '<h1>Page source</h1><div class="page-source">\n'
            "line&nbsp;1<br />\n&lt;tag&gt; &amp; **bold**\n"
            "</div>"
        )
        extracted = lsh.extract_viewsource_text(vs_body)
        self.assertEqual(extracted, "line 1\n<tag> & **bold**")
        self.assertTrue(lsh.verify_saved_source_matches("line 1\r\n<tag> & **bold**", extracted))

    def test_viewsource_removes_link_markup_before_entity_decoding(self) -> None:
        body = (
            '<div class="page-source">\n\t[[include <a href="/sample">sample</a> | v=1]]<br />\n'
            '[[include <a href="/alt">alt</a>]] &lt;a href=&quot;/x&quot;&gt;x&lt;/a&gt;\n</div>'
        )
        self.assertEqual(
            lsh.extract_viewsource_text(body),
            '[[include sample | v=1]]\n[[include alt]] <a href="/x">x</a>',
        )

    def test_saved_page_boundaries_and_source_indentation(self) -> None:
        nested = '<div><div>inner</div></div>\n<div class="page-info-break"></div>\n<p>tail</p>'
        chrome = '<div class="page-info-break"></div>\n <div class="page-options-container">'
        for fragment in (nested, "", "<pre>  x\n </pre>"):
            document = (
                'WIKIREQUEST.info.pageId = 123;\n<div id="page-content">\n\n'
                + fragment + '\n</div>\n\n  ' + chrome
            )
            self.assertEqual(lsh.extract_saved_page(document), ("123", fragment))
            with self.assertRaises(lsh.LiveCaptureError):
                lsh.extract_saved_page(document.split(";", 1)[1])
            with self.assertRaises(lsh.LiveCaptureError):
                lsh.extract_saved_page(document.removesuffix(chrome))

        source = '<div class="page-source">\n\t\t &amp;nbsp;<br />\n&lt;x&gt;<br />\n\n</div>'
        self.assertEqual(lsh.extract_viewsource_text(source), "\t &nbsp;\n<x>\n")
        box = '<div class="list-pages-box">\n  ' + nested + '\n</div>'
        self.assertEqual(lsh.extract_listpages_content(box), nested)

    def test_capture_reads_saved_page_once_after_transient_404(self) -> None:
        account = lsh.SandboxAccount("A", "tester", "fixture")
        client = lsh.SandboxAMCClient(account)
        client._logged_in = True
        document = (
            b'WIKIREQUEST.info.pageId = 456;\n<div id="page-content">\n<p>x</p>\n</div>\n'
            b'<div class="page-info-break"></div> <div class="page-options-container">'
        )
        missing = HTTPError("https://example.invalid", 404, "Not Found", {}, None)
        with (
            mock.patch.object(client, "save_page") as save,
            mock.patch.object(client.opener, "open", side_effect=[missing, io.BytesIO(document)]) as get,
            mock.patch.object(client, "amc_post", return_value={
                "status": "ok", "body": '<div class="page-source">\n\tx\n</div>',
            }) as amc,
            mock.patch.object(lsh.time, "sleep") as sleep,
            mock.patch.dict(os.environ, {"OFFLINE_LOCK": "0", "WIKIDOT_LIVE_DISABLED": "0"}),
        ):
            rec = client.capture_case({"id": "one", "source": "x"}, "case-01")
        save.assert_called_once_with("case-01", "x", title="one")
        sleep.assert_called_once_with(2)
        self.assertEqual(get.call_count, 2)
        self.assertEqual(get.call_args.args[0].full_url, rec["url"])
        amc.assert_called_once_with({"moduleName": "viewsource/ViewSourceModule", "page_id": "456"})
        self.assertTrue(rec["saved_source_matches"])
        self.assertEqual(rec["live_html"], "<p>x</p>")
        with mock.patch.dict(os.environ, {"OFFLINE_LOCK": "1"}):
            with self.assertRaises(lsh.LiveAccessDisabledError):
                client.read_saved_page("case-01")

    def test_extract_saved_page_strips_page_tags_chrome(self) -> None:
        doc = (
            'WIKIREQUEST.info.pageId = 1470374991;\n'
            '<div id="page-content">\n'
            '<div><p>yes</p></div>\n'
            '</div>\n\n\n'
            '<div class="page-tags"><a href="/system:page-tags/tag/a#pages">a</a></div>\n'
            '<div class="page-info-break"></div>\n'
            '<div class="page-options-container">'
        )
        pid, html = lsh.extract_saved_page(doc)
        self.assertEqual(pid, "1470374991")
        self.assertEqual(html, "<div><p>yes</p></div>")

    def test_capture_case_records_saved_source_on_mismatch(self) -> None:
        acct = lsh.SandboxAccount(label="A", username="u", password="p")
        client = lsh.SandboxAMCClient(acct)
        client._logged_in = True
        document = (
            b'WIKIREQUEST.info.pageId = 789;\n<div id="page-content">\n<p>x</p>\n</div>\n'
            b'<div class="page-info-break"></div> <div class="page-options-container">'
        )
        with (
            mock.patch.object(client, "save_page"),
            mock.patch.object(client.opener, "open", return_value=io.BytesIO(document)),
            mock.patch.object(client, "amc_post", return_value={
                "status": "ok", "body": '<div class="page-source">\n\tx\n</div>',
            }),
            mock.patch.dict(os.environ, {"OFFLINE_LOCK": "0", "WIKIDOT_LIVE_DISABLED": "0"}),
        ):
            rec = client.capture_case({"id": "ws", "source": "x\n"}, "case-ws")
        self.assertFalse(rec["saved_source_matches"])
        self.assertEqual(rec["saved_source"], "x")

    def test_capture_case_sets_tags_via_save_tags(self) -> None:
        acct = lsh.SandboxAccount(label="A", username="u", password="p")
        client = lsh.SandboxAMCClient(acct)
        client._logged_in = True
        before_doc = (
            b'WIKIREQUEST.info.pageId = 321;\n<div id="page-content">\n<p>before</p>\n</div>\n'
            b'<div class="page-info-break"></div> <div class="page-options-container">'
        )
        after_doc = (
            b'WIKIREQUEST.info.pageId = 321;\n<div id="page-content">\n<p>yes</p>\n</div>\n'
            b'<div class="page-info-break"></div> <div class="page-options-container">'
        )
        with (
            mock.patch.object(client, "save_page") as save,
            mock.patch.object(
                client.opener,
                "open",
                side_effect=[io.BytesIO(before_doc), io.BytesIO(after_doc)],
            ),
            mock.patch.object(
                client,
                "amc_post",
                side_effect=[
                    {"status": "ok"},
                    {"status": "ok", "body": '<div class="page-source">\n\tx\n</div>'},
                ],
            ) as amc,
            mock.patch.dict(os.environ, {"OFFLINE_LOCK": "0", "WIKIDOT_LIVE_DISABLED": "0"}),
        ):
            rec = client.capture_case({"id": "tag-one", "source": "x", "tags": ["a", "b"]}, "tag-01")
        save.assert_called_once_with("tag-01", "x", title="tag-one")
        self.assertEqual(
            amc.call_args_list[0].args[0],
            {
                "action": "WikiPageAction",
                "event": "saveTags",
                "moduleName": "Empty",
                "pageId": "321",
                "tags": "a b",
            },
        )
        self.assertEqual(
            amc.call_args_list[1].args[0],
            {"moduleName": "viewsource/ViewSourceModule", "page_id": "321"},
        )
        self.assertEqual(rec["tags"], ["a", "b"])
        self.assertEqual(rec["live_html"], "<p>yes</p>")
        self.assertTrue(rec["saved_source_matches"])

    def test_save_tags_raises_with_message_on_error(self) -> None:
        acct = lsh.SandboxAccount(label="A", username="u", password="p")
        client = lsh.SandboxAMCClient(acct)
        client._logged_in = True
        with (
            mock.patch.object(
                client,
                "amc_post",
                return_value={"status": "form_errors", "message": "bad tag"},
            ),
            mock.patch.dict(os.environ, {"OFFLINE_LOCK": "0", "WIKIDOT_LIVE_DISABLED": "0"}),
        ):
            with self.assertRaisesRegex(lsh.LiveCaptureError, r"saveTags failed.*form_errors \(bad tag\)"):
                client.save_tags("321", ["a"])

    def test_capture_case_empty_tags_clears_tags(self) -> None:
        acct = lsh.SandboxAccount(label="A", username="u", password="p")
        client = lsh.SandboxAMCClient(acct)
        client._logged_in = True
        doc = (
            b'WIKIREQUEST.info.pageId = 654;\n<div id="page-content">\n<p>x</p>\n</div>\n'
            b'<div class="page-info-break"></div> <div class="page-options-container">'
        )
        with (
            mock.patch.object(client, "save_page"),
            mock.patch.object(client.opener, "open", side_effect=[io.BytesIO(doc), io.BytesIO(doc)]),
            mock.patch.object(
                client,
                "amc_post",
                side_effect=[
                    {"status": "ok"},
                    {"status": "ok", "body": '<div class="page-source">\n\tx\n</div>'},
                ],
            ) as amc,
            mock.patch.dict(os.environ, {"OFFLINE_LOCK": "0", "WIKIDOT_LIVE_DISABLED": "0"}),
        ):
            rec = client.capture_case({"id": "clear-tags", "source": "x", "tags": []}, "tag-clear")
        self.assertEqual(
            amc.call_args_list[0].args[0],
            {
                "action": "WikiPageAction",
                "event": "saveTags",
                "moduleName": "Empty",
                "pageId": "654",
                "tags": "",
            },
        )
        self.assertEqual(rec["tags"], [])
        self.assertTrue(rec["saved_source_matches"])

    def test_normalize_harness_noise(self) -> None:
        live = (
            '<a id="footnoteref-721728-1" onclick="scroll(\'footnote-721728-1\')">1</a>'
            '<span id="bibcite-55123-2-a1b2c3"></span>'
            '<div id="bibitem-55123-2"></div>'
            '<div id="wiki-tabview-deadbeef"><script>var tabViewdeadbeef=1;</script></div>'
            '<img src="https://d3g0gp89917ko0.cloudfront.net/v--abc123/common/x.png" />'
            '<span id="equation-0123abcd"></span>'
            '<iframe src="/page/html/e6b8347d447e02ed383a3e96986815d576fb2a5a-994266252300764913"></iframe>'
        )
        local = (
            '<a id="footnoteref-1" onclick="scroll(\'footnote-1\')">1</a>'
            '<span id="bibcite-2-ffffff"></span>'
            '<div id="bibitem-2"></div>'
            '<div id="wiki-tabview-00000001"><script>var tabView00000001=1;</script></div>'
            '<img src="/common/x.png" />'
            '<span id="equation-fedcba98"></span>'
            '<iframe src="/page/html/e6b8347d447e02ed383a3e96986815d576fb2a5a-1"></iframe>'
        )
        self.assertTrue(lsh.html_equal_normalized(local, live))
        self.assertEqual(lsh.unified_html_diff(local, live), "")
        self.assertFalse(lsh.html_equal_normalized(local, live.replace("/html/e6b8", "/html/0000")))
        self.assertNotEqual(lsh.unified_html_diff("<p>a</p>", "<p>b</p>"), "")

    def test_cli_capture_local_only_and_scaffold_end_to_end(self) -> None:
        with tempfile.TemporaryDirectory(prefix="w93_s7_test_") as td:
            tmp = Path(td)
            in_cases = tmp / "in_cases.jsonl"
            cap_out = tmp / "local_capture.json"
            cases = [
                {
                    "id": "t1",
                    "role": "correction",
                    "source": "Hello **offline** test. [[user xay]] [[user xiy]]\u2029end",
                    "users": {"xay": {"id": 123, "name": "Recorded"}, "xiy": None},
                },
                {
                    "id": "t2",
                    "role": "control",
                    "source": "x[[footnote]]note[[/footnote]]",
                },
            ]
            lsh.write_cases_jsonl(in_cases, cases)

            env = os.environ.copy()
            env["OFFLINE_LOCK"] = "1"
            env["WIKIDOT_LIVE_DISABLED"] = "1"

            subprocess.run(
                [
                    sys.executable,
                    str(SCRIPTS_DIR / "live_sandbox_harness.py"),
                    "capture",
                    "--input",
                    str(in_cases),
                    "--local-only",
                    "--out",
                    str(cap_out),
                ],
                cwd=str(REPO_ROOT),
                env=env,
                check=True,
                capture_output=True,
                text=True,
                timeout=30,
            )
            cap_data = json.loads(cap_out.read_text(encoding="utf-8"))
            self.assertEqual(cap_data["mode"], "local-only")
            self.assertTrue(cap_data["stage2_tidy_active"])
            self.assertEqual(cap_data["case_count"], 2)
            html = cap_data["cases"]["t1"]["local_html"]
            self.assertIn("userInfo(123)", html)
            self.assertIn(">Recorded</a>", html)
            self.assertIn("<em>xiy</em> does not match", html)
            self.assertIn("\u2029end", html)

            round_dir = lsh.scaffold_refcorr(
                999,
                cases,
                {cid: row["local_html"] for cid, row in cap_data["cases"].items()},
                out_dir=tmp / "refcorr999",
            )
            self.assertEqual(rounds.verify_rounds([round_dir], REPO_ROOT), {round_dir: (2, [])})

    def test_capture_writes_date_in_live_provenance(self) -> None:
        with tempfile.TemporaryDirectory(prefix="w93_date_test_") as td:
            tmp = Path(td)
            cases_path = tmp / "cases.jsonl"
            out_path = tmp / "capture.json"
            cases_path.write_text(json.dumps({"id": "c1", "source": "x"}) + "\n", encoding="utf-8")
            client = mock.Mock()
            client.capture_case.return_value = {
                "live_html": "<p>x</p>",
                "saved_source_matches": True,
            }
            args = mock.Mock(
                input=cases_path,
                dedup=False,
                local_only=False,
                repo_root=REPO_ROOT,
                slug_prefix="date-test-",
                normalize_iframe_urls=False,
                account="fixture",
                pace=2.6,
                round_label="DATE-TEST",
                out=out_path,
            )
            with (
                mock.patch.object(lsh, "assert_live_allowed"),
                mock.patch.object(lsh, "load_sandbox_account", return_value=mock.Mock(site_url="https://example.invalid", label="A")),
                mock.patch.object(lsh, "SandboxAMCClient", return_value=client),
                mock.patch.object(lsh, "run_local_batch", return_value={"c1": {"output": "<p>x</p>"}}),
            ):
                self.assertEqual(lsh._cmd_capture(args), 0)
            payload = json.loads(out_path.read_text(encoding="utf-8"))
            self.assertEqual(payload["provenance"]["date"], lsh.date.today().isoformat())

    def test_line_boundary_policy_preserves_native_operations(self) -> None:
        policy = REPO_ROOT / "text-wiki/Text/Wiki/Internal/WikidotLineBoundaryPolicy.php"
        self.assertTrue(policy.exists())
        proc = subprocess.run(
            ["php", "-r", f'require {json.dumps(str(policy))}; echo json_encode([wikidotLineBoundaryTrim("  x  "), wikidotLineBoundarySplit("a\\nb"), wikidotLineBoundaryRemoveNewlines("a\\nb"), wikidotLineBoundarySingleNewlinePattern()]);'],
            capture_output=True, text=True, check=True,
        )
        self.assertEqual(json.loads(proc.stdout), ["x", ["a", "b"], "ab", r"/([^\n])\n(?!\n)/m"])

    def test_sandbox_url_defaults_and_upgrades_http_to_https(self) -> None:
        self.assertEqual(lsh.DEFAULT_SANDBOX_URL, "https://sandbox-for-codex.wikidot.com")
        self.assertEqual(
            lsh.normalize_sandbox_url("http://sandbox-for-codex.wikidot.com/"),
            "https://sandbox-for-codex.wikidot.com",
        )
        self.assertEqual(
            lsh.normalize_sandbox_url("https://sandbox-for-codex.wikidot.com/"),
            "https://sandbox-for-codex.wikidot.com",
        )
        self.assertEqual(
            lsh.normalize_sandbox_url("http://127.0.0.1:8797/"),
            "http://127.0.0.1:8797",
        )
        acct = lsh.SandboxAccount(
            label="A",
            username="u",
            password="p",
            site_url="http://sandbox-for-codex.wikidot.com/",
        )
        client = lsh.SandboxAMCClient(acct)
        self.assertEqual(client.site_url, "https://sandbox-for-codex.wikidot.com")

    def test_preserve_post_redirect_handler_handles_308(self) -> None:
        import urllib.request

        handler = lsh._PreservePostRedirectHandler()
        req = urllib.request.Request(
            "http://sandbox-for-codex.wikidot.com/ajax-module-connector.php",
            data=b"moduleName=Empty",
            headers={"Content-Type": "application/x-www-form-urlencoded"},
            method="POST",
        )
        redirected = handler.redirect_request(
            req,
            None,
            308,
            "Permanent Redirect",
            {},
            "https://sandbox-for-codex.wikidot.com/ajax-module-connector.php",
        )
        self.assertIsNotNone(redirected)
        assert redirected is not None
        self.assertEqual(redirected.get_method(), "POST")
        self.assertEqual(redirected.data, b"moduleName=Empty")
        self.assertEqual(
            redirected.full_url,
            "https://sandbox-for-codex.wikidot.com/ajax-module-connector.php",
        )


if __name__ == "__main__":
    unittest.main()
