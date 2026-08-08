#!/usr/bin/env python3
"""Count TOON vs JSON tokens for the datasets produced by generate.php.

    php benchmarks/generate.php
    pip install tiktoken
    python3 benchmarks/tokens.py

Prints the markdown tables used in the README. Numbers there were produced by
this script; re-run it before changing them.
"""

import json
import os

import tiktoken

ENCODINGS = {
    "cl100k_base (GPT-4 / 3.5)": "cl100k_base",
    "o200k_base (GPT-4o / o-series)": "o200k_base",
}

rows = json.load(open(os.path.join(os.path.dirname(__file__), "bench.json")))

for title, name in ENCODINGS.items():
    enc = tiktoken.get_encoding(name)
    print(f"\n### {title}\n")
    print("| Dataset | JSON (minified) | JSON (pretty) | TOON (comma) | TOON (tab) | vs minified JSON |")
    print("|---|--:|--:|--:|--:|--:|")

    for row in rows:
        minified = len(enc.encode(row["json_min"]))
        pretty = len(enc.encode(row["json_pretty"]))
        comma = len(enc.encode(row["toon_comma"]))
        tab = len(enc.encode(row["toon_tab"]))
        delta = (1 - min(comma, tab) / minified) * 100
        verdict = f"**−{delta:.1f}%**" if delta >= 0 else f"+{-delta:.1f}%"
        print(f"| {row['label']} | {minified:,} | {pretty:,} | {comma:,} | {tab:,} | {verdict} |")
