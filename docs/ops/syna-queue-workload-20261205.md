# Queue compatibility and remaining cold workload scan

Baseline main/deployed: `926dd341450b60f464f715bf6e0a079cfe6c4efb`.
Owner explicitly approved starting workers and resuming saved jobs.

Observed production error before task consumption: Kombu 5.7 rejects redis-py 5.3.1,
which this service declares. Pin Kombu 5.6.2 in both API and worker requirements to
retain the existing Redis client contract. The compatibility boundary is verified
against the [official 5.6.2 transport source](https://github.com/celery/kombu/blob/v5.6.2/kombu/transport/redis.py)
and the executed startup error. Redis server itself was already healthy.

The pending-order fix reduced its read from 23,622 ms to 1,054 ms (single samples).
Cold work page then measured 9,015 ms TTFB, warm 1,433 ms. Remaining staff chart read
took 4,845 ms because it still loaded all order history. Reuse the existing conservative
date prefilter before its unchanged PHP status/date parser; modern/legacy reply
deduplication and all activity counts remain unchanged.

Verification executed: dedicated local Mongo comparison `AdminThroughputTest.php`
passes existing cases plus five staff workload date-boundary comparisons (legacy
strings, invalid dates, leap years and year 9999); Python broadcast lifecycle suite
passes 40 tests with network disabled and Mongo URI blocked. Graph impact on
getStaffWorkloadTrend was attempted (UNKNOWN), then callers were inspected manually.
Production image import/queue registration and cold/warm page measurements must
be recorded after the compatibility image is ready.

Syna renderer and static Three.js files now return healthy/200 from production.
Product-video JSON read succeeds with 264 cards (13.37 seconds in one sample).
These observations do not prove all historical jobs have rendered successfully.
