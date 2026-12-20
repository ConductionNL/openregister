<?php

/**
 * AuditTombstoneLedger: the hash-chained record of every audit-trail tombstone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Service\AuditChainKey;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use RuntimeException;

/**
 * Appends to and verifies the tombstone ledger (#2328).
 *
 * Every entry names the audit row it proves (id and stored hash), why it was
 * purged and when, and links onto the entry before it. From the moment the
 * audit chain is keyed, the link is an HMAC under the same chain key, so whoever
 * can only write the tables cannot forge an entry. An unkeyed entry after a
 * keyed one is a break: the ledger cannot be downgraded.
 *
 * The main chain is left exactly as it is: no canonical form changes and
 * nothing is re-sealed.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */
class AuditTombstoneLedger implements AuditTombstoneLedgerInterface {

	/**
	 * App-config key holding when the pre-ledger tombstones were taken in.
	 */
	public const ADOPTED_KEY = 'audit_tombstone_ledger_adopted';

	/**
	 * The ledger table.
	 */
	private const TABLE = 'openregister_audit_tombstones';

	/**
	 * The audit trail table.
	 */
	private const AUDIT_TABLE = 'openregister_audit_trails';

	/**
	 * The ledger's genesis seed; versioned together with the entry form in entryJson().
	 */
	private const GENESIS_SEED = 'openregister-tombstone-ledger-v1';

	/**
	 * Lock key serialising appends, so two purges never link onto the same entry.
	 */
	private const LOCK_KEY = 'openregister/audit-tombstone-ledger';

	/**
	 * Attempts to take the append lock before a purge gives up.
	 */
	private const LOCK_ATTEMPTS = 20;

	/**
	 * Delay between lock attempts, in microseconds.
	 */
	private const LOCK_RETRY_USEC = 100000;

	/**
	 * Rows read per window, and ids per IN list.
	 */
	private const WINDOW = 500;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection    $db              The database connection.
	 * @param ILockingProvider $lockingProvider Serialises appends.
	 * @param IAppConfig       $appConfig       Holds the adoption marker.
	 * @param AuditChainKey|null $chainKey      Keys the ledger once the audit chain is keyed.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ILockingProvider $lockingProvider,
		private readonly IAppConfig $appConfig,
		private readonly ?AuditChainKey $chainKey = null,
	) {
	}//end __construct()

	/**
	 * Whether the tombstones that predate the ledger were taken in.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	#[\Override]
	public function isAdopted(): bool {
		return $this->appConfig->getValueString('openregister', self::ADOPTED_KEY, '') !== '';
	}//end isAdopted()

	/**
	 * Take in the tombstones that predate the ledger, once.
	 *
	 * Runs once per instance: a later tombstone without an entry is never
	 * adopted, it is a break. Those adopted are recorded as `pre-ledger`, so the
	 * report can say how many tombstones are counted rather than proven.
	 *
	 * @return int The tombstones recorded as pre-ledger; 0 when adopted before.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 *
	 * @SuppressWarnings(PHPMD.CountInLoopExpression) paging loop: the count is a new page on every pass.
	 */
	#[\Override]
	public function adopt(): int {
		if ($this->isAdopted() === true) {
			return 0;
		}

		$this->lock();
		try {
			if ($this->isAdopted() === true) {
				return 0;
			}

			return $this->adoptAll();
		} finally {
			$this->unlock();
		}
	}//end adopt()

	/**
	 * Append every existing tombstone, window by window, and mark the ledger adopted.
	 *
	 * Runs under the ledger lock.
	 *
	 * @return int The number of entries appended.
	 */
	private function adoptAll(): int {
		$adopted = 0;
		$afterId = 0;
		do {
			$rows = $this->tombstonesAfter(afterId: $afterId);
			$windowFull = count($rows) === self::WINDOW;
			$hashes = self::hashesById(rows: $rows);
			$afterId = max([$afterId, ...array_keys($hashes)]);
			$adopted += $this->append(hashesById: $hashes, reason: self::REASON_PRE_LEDGER);
		} while ($windowFull === true);

		$this->appConfig->setValueString('openregister', self::ADOPTED_KEY, gmdate('Y-m-d\TH:i:s\Z'));
		return $adopted;
	}//end adoptAll()

	/**
	 * The hash of each tombstone row, keyed by its id.
	 *
	 * @param array<int, array<string, mixed>> $rows The tombstone rows.
	 *
	 * @return array<int, string> The hashes by id.
	 */
	private static function hashesById(array $rows): array {
		$hashes = [];
		foreach ($rows as $row) {
			$hashes[(int)$row['id']] = (string)$row['hash'];
		}

		return $hashes;
	}//end hashesById()

	/**
	 * Append an entry for each audit row a purge has just tombstoned.
	 *
	 * @param array<int, string> $hashesById The stored hash of each tombstoned row, by audit id.
	 * @param string             $reason     Why the rows were purged.
	 *
	 * @return int The entries appended.
	 *
	 * @throws RuntimeException When the append lock cannot be taken; the purge must then roll back.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	#[\Override]
	public function record(array $hashesById, string $reason): int {
		if ($hashesById === []) {
			return 0;
		}

		$this->lock();
		try {
			return $this->append(hashesById: $hashesById, reason: $reason);
		} finally {
			$this->unlock();
		}
	}//end record()

	/**
	 * The recorded audit hash and reason of each given audit id that has an entry.
	 *
	 * @param array<int> $auditIds The audit row ids.
	 *
	 * @return array<int, array{auditHash: string, reason: string}> By audit id.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	#[\Override]
	public function entriesFor(array $auditIds): array {
		$entries = [];
		foreach (array_chunk(array_values(array_unique($auditIds)), self::WINDOW) as $chunk) {
			$entries = array_replace($entries, $this->entriesInChunk(auditIds: $chunk));
		}

		return $entries;
	}//end entriesFor()

	/**
	 * The ledger entries of one window of audit ids.
	 *
	 * @param list<int> $auditIds At most WINDOW audit ids.
	 *
	 * @return array<int, array{auditHash: string, reason: string}>
	 */
	private function entriesInChunk(array $auditIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('audit_id', 'audit_hash', 'reason')
			->from(self::TABLE)
			->where($qb->expr()->in('audit_id', $qb->createNamedParameter($auditIds, IQueryBuilder::PARAM_INT_ARRAY)));
		$result = $qb->executeQuery();
		$entries = [];
		foreach ($result->fetchAll() as $row) {
			$entries[(int)$row['audit_id']] = ['auditHash' => (string)$row['audit_hash'], 'reason' => (string)$row['reason']];
		}

		$result->closeCursor();
		return $entries;
	}//end entriesInChunk()

	/**
	 * Walk the ledger's own chain, oldest entry first, stopping at the first break.
	 *
	 * @return array{valid: bool, entriesVerified: int, brokenAt: int|null, unkeyedEntries: int}
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 *
	 * @SuppressWarnings(PHPMD.CountInLoopExpression) paging loop: the count is a new page on every pass.
	 */
	#[\Override]
	public function verify(): array {
		$walk = $this->walkLedger();

		return [
			'valid' => $walk['brokenAt'] === null,
			'entriesVerified' => $walk['verified'],
			'brokenAt' => $walk['brokenAt'],
			'unkeyedEntries' => $walk['unkeyed'],
		];
	}//end verify()

	/**
	 * Walk the ledger from genesis, window by window, until the end or the first broken link.
	 *
	 * @return array{previousHash: string, seenKeyed: bool, verified: int, unkeyed: int, brokenAt: int|null}
	 */
	private function walkLedger(): array {
		$walk = ['previousHash' => $this->genesisHash(), 'seenKeyed' => false, 'verified' => 0, 'unkeyed' => 0, 'brokenAt' => null];
		$afterId = 0;
		do {
			$rows = $this->ledgerAfter(afterId: $afterId);
			$windowFull = count($rows) === self::WINDOW;
			[$walk, $afterId] = $this->walkWindow(walk: $walk, rows: $rows, afterId: $afterId);
		} while ($windowFull === true && $walk['brokenAt'] === null);

		return $walk;
	}//end walkLedger()

	/**
	 * Carry the ledger walk over one window, stopping at the first broken link.
	 *
	 * @param array{previousHash: string, seenKeyed: bool, verified: int, unkeyed: int, brokenAt: int|null} $walk    The walk so far.
	 * @param array<int, array<string, mixed>>                                                           $rows    The window's ledger rows.
	 * @param int                                                                                        $afterId The last id walked.
	 *
	 * @return array{0: array{previousHash: string, seenKeyed: bool, verified: int, unkeyed: int, brokenAt: int|null}, 1: int}
	 *     The walk and the last id walked.
	 */
	private function walkWindow(array $walk, array $rows, int $afterId): array {
		foreach ($rows as $row) {
			$afterId = (int)$row['id'];
			$walk = $this->verifyEntry(walk: $walk, row: $row);
			if ($walk['brokenAt'] !== null) {
				break;
			}
		}

		return [$walk, $afterId];
	}//end walkWindow()

	/**
	 * Carry the ledger walk over one entry.
	 *
	 * @param array{previousHash: string, seenKeyed: bool, verified: int, unkeyed: int, brokenAt: int|null} $walk The walk so far.
	 * @param array<string, mixed> $row The ledger row.
	 *
	 * @return array{previousHash: string, seenKeyed: bool, verified: int, unkeyed: int, brokenAt: int|null}
	 */
	private function verifyEntry(array $walk, array $row): array {
		$keyed = self::isTrue(value: ($row['keyed'] ?? false));
		if ($this->breaksChain(walk: $walk, row: $row, keyed: $keyed) === true) {
			$walk['brokenAt'] = (int)$row['id'];
			return $walk;
		}

		$walk['previousHash'] = (string)$row['hash'];
		$walk['seenKeyed'] = ($walk['seenKeyed'] || $keyed);
		$walk['verified']++;
		if ($keyed === false) {
			$walk['unkeyed']++;
		}

		return $walk;
	}//end verifyEntry()

	/**
	 * Whether a row breaks the chain: a keyed-to-unkeyed downgrade, a keyed row
	 * this instance cannot check, a wrong back link or a wrong hash.
	 *
	 * @param array<string, mixed> $walk  The walk so far.
	 * @param array<string, mixed> $row   The ledger row.
	 * @param bool                 $keyed Whether the row is keyed.
	 *
	 * @return bool
	 */
	private function breaksChain(array $walk, array $row, bool $keyed): bool {
		$downgraded = ($keyed === false && $walk['seenKeyed'] === true);
		$unverifiable = ($keyed === true && $this->canKey() === false);
		return $downgraded === true || $unverifiable === true
			|| (string)$row['previous_hash'] !== $walk['previousHash']
			|| $this->link(previousHash: $walk['previousHash'], entry: self::entryOf(row: $row), keyed: $keyed) !== (string)$row['hash'];
	}//end breaksChain()

	/**
	 * Append entries for the given rows onto the ledger head; the caller holds the lock.
	 *
	 * Rows that already have an entry are skipped, so a repeated call adds nothing.
	 *
	 * @param array<int, string> $hashesById The stored hash of each row, by audit id.
	 * @param string             $reason     Why the rows were purged.
	 *
	 * @return int The entries appended.
	 */
	private function append(array $hashesById, string $reason): int {
		$hashesById = array_filter($hashesById, static fn ($hash): bool => $hash !== '');
		if ($hashesById === []) {
			return 0;
		}

		ksort($hashesById);
		$known = $this->entriesFor(auditIds: array_keys($hashesById));
		return $this->chain(fresh: array_diff_key($hashesById, $known), reason: $reason);
	}//end append()

	/**
	 * Link each fresh audit hash onto the head of the ledger, in id order.
	 *
	 * @param array<int, string> $fresh  Audit hashes by audit id, none in the ledger yet.
	 * @param string             $reason Why the rows were purged.
	 *
	 * @return int The number of entries appended.
	 */
	private function chain(array $fresh, string $reason): int {
		$previousHash = $this->headHash();
		$keyed = $this->canKey();
		$purgedAt = gmdate('Y-m-d H:i:s');
		$appended = 0;

		foreach ($fresh as $auditId => $auditHash) {
			$entry = ['auditHash' => $auditHash, 'auditId' => (int)$auditId, 'purgedAt' => $purgedAt, 'reason' => $reason];
			$hash = $this->link(previousHash: $previousHash, entry: $entry, keyed: $keyed);
			$this->insertEntry(entry: $entry, keyed: $keyed, previousHash: $previousHash, hash: $hash);
			$previousHash = $hash;
			$appended++;
		}

		return $appended;
	}//end chain()

	/**
	 * Write one ledger row.
	 *
	 * @param array{auditHash: string, auditId: int, purgedAt: string, reason: string} $entry The entry.
	 * @param bool   $keyed        Whether the link is an HMAC.
	 * @param string $previousHash The link it chains onto.
	 * @param string $hash         Its own link.
	 *
	 * @return void
	 */
	private function insertEntry(array $entry, bool $keyed, string $previousHash, string $hash): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)->values([
			'audit_id' => $qb->createNamedParameter($entry['auditId'], IQueryBuilder::PARAM_INT),
			'audit_hash' => $qb->createNamedParameter($entry['auditHash']),
			'reason' => $qb->createNamedParameter($entry['reason']),
			'purged_at' => $qb->createNamedParameter($entry['purgedAt']),
			'keyed' => $qb->createNamedParameter($keyed, IQueryBuilder::PARAM_BOOL),
			'previous_hash' => $qb->createNamedParameter($previousHash),
			'hash' => $qb->createNamedParameter($hash),
		]);
		$qb->executeStatement();
	}//end insertEntry()

	/**
	 * The link of one entry onto the one before it.
	 *
	 * @param string               $previousHash The previous entry's link, or the genesis hash.
	 * @param array<string, mixed> $entry        The entry.
	 * @param bool                 $keyed        Whether to HMAC under the chain key.
	 *
	 * @return string The hex digest.
	 */
	private function link(string $previousHash, array $entry, bool $keyed): string {
		$data = $previousHash . self::entryJson(entry: $entry);
		if ($keyed === true && $this->chainKey !== null) {
			return $this->chainKey->hmac(data: $data);
		}

		return hash('sha256', $data);
	}//end link()

	/**
	 * The canonical form of an entry: sorted keys, no whitespace.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return string
	 */
	private static function entryJson(array $entry): string {
		$canonical = [
			'auditHash' => (string)$entry['auditHash'],
			'auditId' => (int)$entry['auditId'],
			'purgedAt' => (string)$entry['purgedAt'],
			'reason' => (string)$entry['reason'],
		];

		return (string)json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}//end entryJson()

	/**
	 * The entry a ledger row records.
	 *
	 * @param array<string, mixed> $row The ledger row.
	 *
	 * @return array<string, mixed>
	 */
	private static function entryOf(array $row): array {
		return [
			'auditHash' => $row['audit_hash'],
			'auditId' => $row['audit_id'],
			'purgedAt' => self::dateText(value: $row['purged_at']),
			'reason' => $row['reason'],
		];
	}//end entryOf()

	/**
	 * A stored datetime as `Y-m-d H:i:s`, whatever shape the driver returns.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return string
	 */
	private static function dateText(mixed $value): string {
		if ($value instanceof \DateTimeInterface) {
			return $value->format('Y-m-d H:i:s');
		}

		return substr((string)$value, 0, 19);
	}//end dateText()

	/**
	 * Whether a boolean column value is true, whatever shape the driver returns.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return bool
	 */
	private static function isTrue(mixed $value): bool {
		return in_array($value, [true, 1, '1', 't', 'true'], true);
	}//end isTrue()

	/**
	 * Whether new links are keyed: the audit chain is keyed.
	 *
	 * @return bool
	 */
	private function canKey(): bool {
		return $this->chainKey !== null && $this->chainKey->keyedFrom() !== null;
	}//end canKey()

	/**
	 * The ledger's genesis hash.
	 *
	 * @return string
	 */
	private function genesisHash(): string {
		return hash('sha256', self::GENESIS_SEED);
	}//end genesisHash()

	/**
	 * The newest entry's link, or the genesis hash on an empty ledger.
	 *
	 * @return string
	 */
	private function headHash(): string {
		$qb = $this->db->getQueryBuilder();
		$qb->select('hash')
			->from(self::TABLE)
			->orderBy('id', 'DESC')
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$hash = $result->fetchOne();
		$result->closeCursor();

		if (is_string($hash) === true && $hash !== '') {
			return $hash;
		}

		return $this->genesisHash();
	}//end headHash()

	/**
	 * The next window of sealed tombstones in the audit trail, in id order.
	 *
	 * @param int $afterId The id the window starts after.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function tombstonesAfter(int $afterId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'hash')
			->from(self::AUDIT_TABLE)
			->where($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('purged_at'))
			->andWhere($qb->expr()->isNotNull('hash'))
			->orderBy('id', 'ASC')
			->setMaxResults(self::WINDOW);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end tombstonesAfter()

	/**
	 * The next window of ledger entries, in id order.
	 *
	 * @param int $afterId The id the window starts after.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function ledgerAfter(int $afterId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults(self::WINDOW);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end ledgerAfter()

	/**
	 * Take the append lock, retrying briefly.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When it stays held.
	 */
	private function lock(): void {
		for ($attempt = 1; $attempt <= self::LOCK_ATTEMPTS; $attempt++) {
			try {
				$this->lockingProvider->acquireLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
				return;
			} catch (LockedException) {
				usleep(self::LOCK_RETRY_USEC);
			}
		}

		throw new RuntimeException('The audit tombstone ledger is locked; the purge was not recorded.');
	}//end lock()

	/**
	 * Release the append lock.
	 *
	 * @return void
	 */
	private function unlock(): void {
		$this->lockingProvider->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
	}//end unlock()
}//end class
