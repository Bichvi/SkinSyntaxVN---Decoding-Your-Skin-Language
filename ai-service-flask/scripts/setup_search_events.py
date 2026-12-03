"""Retired entrypoint: use the guarded MongoDB schema provisioning CLI."""

from __future__ import annotations

import sys


def _setup() -> None:
    raise RuntimeError('Use backend/bin/provision-mongodb.php; implicit schema changes are disabled.')


def main() -> int:
    print('Use backend/bin/provision-mongodb.php --dry-run; apply requires an explicit local/test target and confirmation.',file=sys.stderr)
    return 2


if __name__ == "__main__":
    sys.exit(main())
