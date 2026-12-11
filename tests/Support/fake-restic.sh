#!/usr/bin/env bash
# Stands in for the restic binary in one unit test: prints FAKE_RESTIC_STDERR on
# stderr and exits 0. Real restic emits its lock warnings only when the storage
# misbehaves, which no test can arrange on demand. Never used outside tests.
printf '%s\n' "${FAKE_RESTIC_STDOUT:-}"
printf '%s\n' "${FAKE_RESTIC_STDERR:-}" >&2
exit 0
