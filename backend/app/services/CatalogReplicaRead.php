<?php

/** Bulk public catalogue reads only; commerce writes and stock validation stay on primary. */
final class CatalogReplicaRead
{
    public static function aggregate($db, string $name, array $pipeline, array $options): array
    {
        $collection = $db->{$name};
        $primary = static fn(): array => iterator_to_array($collection->aggregate($pipeline, array_replace($options, [
            'readPreference' => new \MongoDB\Driver\ReadPreference('primary'),
        ])), false);
        $database = method_exists($db, 'raw') ? $db->raw() : $db;
        if (!is_object($database) || (!method_exists($database, 'getManager') && !method_exists($database, 'startReadOnlySession'))) {
            return $primary();
        }

        // The diagnostic facade exposes a session factory, never its writable manager.
        if (method_exists($database, 'startReadOnlySession')) {
            $session = $database->startReadOnlySession();
        } else {
            $manager = $database->getManager();
            if ($manager->selectServer(new \MongoDB\Driver\ReadPreference('primary'))->getType() === \MongoDB\Driver\Server::TYPE_STANDALONE) return $primary();
            $session = $manager->startSession(['causalConsistency' => true]);
        }
        if ($session === null) return $primary();

        try {
            // Capture the primary's current applied operation time, including recent w:1
            // catalogue edits. The next majority read must wait until that point is applied.
            $collection->findOne([], [
                'projection' => ['_id' => 1], 'session' => $session,
                'readPreference' => new \MongoDB\Driver\ReadPreference('primary'),
                'readConcern' => new \MongoDB\Driver\ReadConcern('local'),
                'maxTimeMS' => 2000,
            ]);
            if ($session->getOperationTime() === null) return $primary();

            try {
                // A replica connection error must not trip the application's global
                // primary breaker. Primary anchor/fallback retain the normal guard;
                // the read-only profiling database still returns guarded collections.
                $replica = method_exists($database, 'selectCollection') ? $database->selectCollection($name) : $collection;
                // Causal sessions add afterClusterTime from the primary anchor. Do not
                // serve an unfenced secondary read if a replica is lagging/unavailable.
                return iterator_to_array($replica->aggregate($pipeline, array_replace($options, [
                    'session' => $session,
                    'readPreference' => new \MongoDB\Driver\ReadPreference('secondaryPreferred', null, ['maxStalenessSeconds' => 90]),
                    'readConcern' => new \MongoDB\Driver\ReadConcern('majority'),
                    'maxTimeMS' => 2000,
                ])), false);
            } catch (\MongoDB\Driver\Exception\RuntimeException $error) {
                error_log(json_encode(['event' => 'catalog_replica_primary_fallback', 'code' => $error->getCode()]));
                return $primary();
            }
        } finally {
            $session->endSession();
        }
    }
}
