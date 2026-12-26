"""Command line: `openregister-client generate --url ... --register ... --out ...`."""

from __future__ import annotations

import argparse
import os
from pathlib import Path

from .generate import generate_models


def main() -> None:
    parser = argparse.ArgumentParser(prog="openregister-client")
    sub = parser.add_subparsers(dest="command", required=True)
    gen = sub.add_parser("generate", help="write pydantic models for one register")
    gen.add_argument("--url", required=True)
    gen.add_argument("--register", required=True)
    gen.add_argument("--out", required=True, type=Path)
    args = parser.parse_args()
    generate_models(
        args.url,
        args.register,
        args.out,
        username=os.environ.get("OPENREGISTER_USER", ""),
        password=os.environ.get("OPENREGISTER_PASSWORD", ""),
        token=os.environ.get("OPENREGISTER_TOKEN", ""),
    )
    print(f"Wrote {args.out}")
