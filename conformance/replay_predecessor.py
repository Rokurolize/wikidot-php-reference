"""Rebuild a historical PHP parser in isolation for before-render replay."""

from pathlib import Path
import subprocess
import tempfile


def replay_predecessor(here, revision, before_map, run_batch, cases):
    """Check frozen before-copies against their original, mutually compatible tree."""
    root = here.parents[1]
    with tempfile.TemporaryDirectory() as td:
        tree = Path(td)
        archive = subprocess.check_output(
            ["git", "archive", "--format=tar", revision, "text-wiki", "wikidot-root", "harness"],
            cwd=root,
        )
        subprocess.run(["tar", "-xf", "-"], cwd=tree, input=archive, check=True)
        for frozen, target in before_map.items():
            if (here / frozen).read_bytes() != (tree / target).read_bytes():
                raise ValueError(f"{frozen} differs from {revision} in {target}")
        return run_batch(tree, cases)
