<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Server side state of form interactions, addressed by an opaque handle of
 * which only the hash is stored.
 *
 * An interaction is "active" while it accepts submissions, "processing" while
 * exactly one request (the owner) runs its finishers, and "completed" or
 * "failed" afterwards. Every change is a compare-and-swap on revision or
 * owner, so concurrent requests never both proceed. The stored responses are
 * replayed to retries; nothing is ever run a second time.
 *
 * @internal
 */
final readonly class InteractionStore
{
    public const INTERACTIONS = 'tx_tcaapiheadless_form_interaction';

    public const ATTEMPTS = 'tx_tcaapiheadless_form_attempt';

    /** Seconds an interaction accepts submissions after it began. */
    public const TTL = 900;

    /** Seconds a claim lives without a heartbeat. */
    public const LEASE = 30;

    /** Seconds a run may take at most. */
    public const DEADLINE = 120;

    /** Seconds the result of a submission is kept for retries and resumes. */
    public const RETENTION = 86400;

    /** Attempts one interaction accepts. */
    public const MAX_ATTEMPTS = 32;

    public function __construct(private ConnectionPool $connectionPool)
    {
    }

    /**
     * @param array{form: int, site: string, language: int, definition: string, formState: string, honeypot: string, httpStatus: int, response: array<string, mixed>} $interaction
     * @return string the handle; the client's only reference
     */
    public function begin(array $interaction, int $now): string
    {
        $handle = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->connection()->insert(self::INTERACTIONS, [
            'handle' => self::hash($handle),
            'form' => $interaction['form'],
            'site' => $interaction['site'],
            'language' => $interaction['language'],
            'definition' => $interaction['definition'],
            'revision' => 1,
            'status' => 'active',
            'form_state' => $interaction['formState'],
            'honeypot' => $interaction['honeypot'],
            'http_status' => $interaction['httpStatus'],
            'response' => self::encode($interaction['response']),
            'effects' => '[]',
            'expires' => $now + self::TTL,
            'created' => $now,
        ]);

        return $handle;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $handle): ?array
    {
        $row = $this->connection()->select(['*'], self::INTERACTIONS, ['handle' => self::hash($handle)])->fetchAssociative();

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAttempt(int $interaction, string $requestId): ?array
    {
        $row = $this->connection()->select(['*'], self::ATTEMPTS, ['interaction' => $interaction, 'request_id' => $requestId])->fetchAssociative();

        return $row === false ? null : $row;
    }

    public function countAttempts(int $interaction): int
    {
        return (int)$this->connection()->count('*', self::ATTEMPTS, ['interaction' => $interaction]);
    }

    /**
     * The next active revision after a rejected submission, together with the
     * attempt that led to it. False if another request changed the interaction first.
     *
     * @param array<string, mixed> $response
     */
    public function advance(int $interaction, int $revision, string $formState, string $honeypot, string $requestId, string $fingerprint, int $httpStatus, array $response, int $now): bool
    {
        // One transaction: a retry never sees the new revision without the attempt that answers it.
        return $this->connection()->transactional(function (Connection $connection) use ($interaction, $revision, $formState, $honeypot, $requestId, $fingerprint, $httpStatus, $response, $now): bool {
            $changed = $connection->update(
                self::INTERACTIONS,
                ['revision' => $revision + 1, 'form_state' => $formState, 'honeypot' => $honeypot, 'http_status' => $httpStatus, 'response' => self::encode($response)],
                ['uid' => $interaction, 'revision' => $revision, 'status' => 'active'],
            );
            if ($changed !== 1) {
                return false;
            }
            $this->recordAttempt($connection, $interaction, $requestId, $fingerprint, $httpStatus, $response, $now);

            return true;
        });
    }

    /**
     * Makes $owner the only request that may run the finishers. False if the
     * interaction is no longer active in this revision or expired.
     */
    public function claim(int $interaction, int $revision, string $requestId, string $fingerprint, string $owner, int $now): bool
    {
        $query = $this->connection()->createQueryBuilder();
        $query->update(self::INTERACTIONS)
            ->set('status', 'processing')
            ->set('request_id', $requestId)
            ->set('fingerprint', $fingerprint)
            ->set('owner', $owner)
            ->set('lease_until', $now + self::LEASE)
            ->set('deadline', $now + self::DEADLINE)
            ->set('expires', $now + self::RETENTION)
            ->where(
                $query->expr()->eq('uid', $query->createNamedParameter($interaction, Connection::PARAM_INT)),
                $query->expr()->eq('revision', $query->createNamedParameter($revision, Connection::PARAM_INT)),
                $query->expr()->eq('status', $query->createNamedParameter('active')),
                $query->expr()->gte('expires', $query->createNamedParameter($now, Connection::PARAM_INT)),
            );

        return $query->executeStatement() === 1;
    }

    /**
     * Before every further effect: still the owner, and neither lease nor
     * deadline passed. Extends the lease and records the effects so far.
     *
     * @param list<string> $effects identifiers of finishers that took effect
     */
    public function heartbeat(int $interaction, string $owner, array $effects, int $now): bool
    {
        $query = $this->connection()->createQueryBuilder();
        $query->update(self::INTERACTIONS)
            ->set('lease_until', $now + self::LEASE)
            ->set('effects', self::encode($effects))
            // A database counts changed rows only; the counter changes a heartbeat in the same second, too.
            ->set('beats', $query->quoteIdentifier('beats') . ' + 1', false)
            ->where(
                $query->expr()->eq('uid', $query->createNamedParameter($interaction, Connection::PARAM_INT)),
                $query->expr()->eq('owner', $query->createNamedParameter($owner)),
                $query->expr()->eq('status', $query->createNamedParameter('processing')),
                $query->expr()->gte('lease_until', $query->createNamedParameter($now, Connection::PARAM_INT)),
                $query->expr()->gte('deadline', $query->createNamedParameter($now, Connection::PARAM_INT)),
            );

        return $query->executeStatement() === 1;
    }

    /**
     * The terminal result of the owner's run. False if the owner lost the
     * claim meanwhile; the stored result (e.g. the reaper's) stays.
     *
     * @param array<string, mixed> $response
     */
    public function complete(int $interaction, string $owner, string $status, int $httpStatus, array $response, int $now): bool
    {
        return $this->connection()->transactional(function (Connection $connection) use ($interaction, $owner, $status, $httpStatus, $response, $now): bool {
            $row = $connection->select(['request_id', 'fingerprint'], self::INTERACTIONS, ['uid' => $interaction, 'owner' => $owner, 'status' => 'processing'])->fetchAssociative();
            $changed = $connection->update(
                self::INTERACTIONS,
                ['status' => $status, 'http_status' => $httpStatus, 'response' => self::encode($response)],
                ['uid' => $interaction, 'owner' => $owner, 'status' => 'processing'],
            );
            if ($changed !== 1 || $row === false) {
                return false;
            }
            $this->recordAttempt($connection, $interaction, (string)$row['request_id'], (string)$row['fingerprint'], $httpStatus, $response, $now);

            return true;
        });
    }

    /**
     * Ends every run whose lease or deadline passed as failed
     * "processing_orphaned": partial if a finisher took effect before, unknown
     * otherwise. Never releases a claim to be run again.
     *
     * @param \Closure(array<string, mixed>): array<string, mixed> $response the stored response of a reaped run
     * @return int the number of reaped runs
     */
    public function reap(int $now, \Closure $response): int
    {
        $query = $this->connection()->createQueryBuilder();
        $rows = $query->select('*')->from(self::INTERACTIONS)->where(
            $query->expr()->eq('status', $query->createNamedParameter('processing')),
            $query->expr()->or(
                $query->expr()->lt('lease_until', $query->createNamedParameter($now, Connection::PARAM_INT)),
                $query->expr()->lt('deadline', $query->createNamedParameter($now, Connection::PARAM_INT)),
            ),
        )->executeQuery()->fetchAllAssociative();

        $reaped = 0;
        foreach ($rows as $row) {
            $body = $response($row);
            $reaped += (int)$this->connection()->transactional(function (Connection $connection) use ($row, $body, $now): bool {
                // Only the run as read: a heartbeat meanwhile changes lease, beats or effects.
                $changed = $connection->update(
                    self::INTERACTIONS,
                    ['status' => 'failed', 'http_status' => 500, 'response' => self::encode($body)],
                    [
                        'uid' => $row['uid'],
                        'owner' => $row['owner'],
                        'status' => 'processing',
                        'lease_until' => $row['lease_until'],
                        'deadline' => $row['deadline'],
                        'beats' => $row['beats'],
                    ],
                );
                if ($changed !== 1) {
                    return false;
                }
                $this->recordAttempt($connection, (int)$row['uid'], (string)$row['request_id'], (string)$row['fingerprint'], 500, $body, $now);

                return true;
            });
        }

        return $reaped;
    }

    /**
     * Deletes interactions past their expiry (active ones after their TTL,
     * finished ones after the retention) with their attempts. Running ones
     * stay until the reaper ended them.
     *
     * @return int the number of deleted interactions
     */
    public function removeExpired(int $now): int
    {
        $query = $this->connection()->createQueryBuilder();
        $uids = $query->select('uid')->from(self::INTERACTIONS)->where(
            $query->expr()->lt('expires', $query->createNamedParameter($now, Connection::PARAM_INT)),
            $query->expr()->neq('status', $query->createNamedParameter('processing')),
        )->executeQuery()->fetchFirstColumn();

        $deleted = 0;
        foreach (array_map(intval(...), $uids) as $uid) {
            $deleted += (int)$this->connection()->transactional(function (Connection $connection) use ($uid, $now): bool {
                // Checked again in the delete: a claim may have made it a running one meanwhile.
                $delete = $connection->createQueryBuilder();
                $delete->delete(self::INTERACTIONS)->where(
                    $delete->expr()->eq('uid', $delete->createNamedParameter($uid, Connection::PARAM_INT)),
                    $delete->expr()->lt('expires', $delete->createNamedParameter($now, Connection::PARAM_INT)),
                    $delete->expr()->neq('status', $delete->createNamedParameter('processing')),
                );
                if ($delete->executeStatement() !== 1) {
                    return false;
                }
                $connection->delete(self::ATTEMPTS, ['interaction' => $uid]);

                return true;
            });
        }

        return $deleted;
    }

    /**
     * @param array<string, mixed> $response
     */
    private function recordAttempt(Connection $connection, int $interaction, string $requestId, string $fingerprint, int $httpStatus, array $response, int $now): void
    {
        $connection->insert(self::ATTEMPTS, [
            'interaction' => $interaction,
            'request_id' => $requestId,
            'fingerprint' => $fingerprint,
            'http_status' => $httpStatus,
            'response' => self::encode($response),
            'created' => $now,
        ]);
    }

    private static function hash(string $handle): string
    {
        return hash('sha256', $handle);
    }

    private static function encode(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::INTERACTIONS);
    }
}
