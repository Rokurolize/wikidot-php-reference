#!/usr/bin/env python3
"""Verify REFCORR393 against its saved-page capture (offline)."""

import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from captured_case import verify

if __name__ == "__main__":
    verify(HERE)
