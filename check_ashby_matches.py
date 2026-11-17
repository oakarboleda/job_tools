#!/usr/bin/env python3
"""Backward-compatible entry point — prefer check_ats_matches.py. """

from check_ats_matches import main

if __name__ == "__main__":
    # Preserve old default of Ashby-only when invoked via this filename
    import sys

    if "--ats" not in sys.argv:
        sys.argv[1:1] = ["--ats", "ashby"]
    main()
