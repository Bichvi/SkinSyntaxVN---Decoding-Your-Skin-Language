"""Run the original benchmark on the normalized Atlas snapshot."""
import json
import sys

import benchmark
from prepare_atlas import ATLAS, CATALOG

if __name__ == "__main__":
    snapshot = json.loads((ATLAS / "snapshot_manifest.json").read_text(encoding="utf-8"))
    if benchmark.sha(CATALOG) != snapshot["normalized_catalog_sha256"]:
        raise ValueError("Atlas catalog differs from the prepared snapshot")
    benchmark.ROOT = ATLAS
    benchmark.CSV_SOURCE = CATALOG
    benchmark.CONFIG = json.loads((ATLAS / "configs/benchmark.json").read_text(encoding="utf-8"))
    sys.exit(benchmark.main())
