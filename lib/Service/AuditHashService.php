<?php

/**
 * Service for cryptographic hash chaining on audit trail entries.
 *
 * Provides SHA-256 hash computation, chain verification, and genesis hash management
 * for the audit trail. The chain is unkeyed: it shows an entry changed without its
 * successors being rehashed, not that whoever can write the table did not rechain it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Audit\AuditChainWindow;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Audit\AuditSealWindowInterface;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use InvalidArgumentException;

/**
 * Handles cryptographic hash chaining for audit trail entries.
 *
 * @package OCA\OpenRegister\Service
 *
 * @psalm-suppress UnusedClass
 *
 * Complexity is over phpmd's threshold (49 before the self-ownership guard in
 * acquireSealLock(), 50 with it; the sweep pass, its backlog counter and the
 * re-chain repair take it higher again). Suppressed rather than restructured:
 * the concerns here — canonical hashing, chain verification, the seal lock, the
 * sweep and the re-chain — are one cohesive job, and splitting an
 * audit-INTEGRITY class risks the property it exists to guarantee for no
 * behavioural gain. If it grows further it wants decomposing properly, not a
 * wider threshold.
 *
 * Length is over the 1000-line threshold for the same reason and with the same
 * caveat. The two long methods it used to carry are gone — rechainAll() and
 * verifyChain() now delegate their per-window work to rechainWindow() and
 * readChainWindow() — so what remains is breadth, not depth: one class holding
 * one property. The honest next step if it grows again is moving the
 * operator-initiated re-chain repair out to its own service, since a
 * destructive one-off is genuinely a different concern from the continuous
 * hash/seal/verify path. That is a refactor, not a threshold change.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.TooManyMethods) Same breadth, counted per method: the
 * class implements three interfaces over one hash chain, and most of its methods
 * are small private steps of the seal and verify walks. The re-chain split named
 * above is the refactor that brings this down.
 *
 * @phpstan-type ChainWalk array{
 *     from: int|null,
 *     to: int|null,
 *     afterId: int,
 *     previousHash: string|null,
 *     brokenAt: int|null,
 *     entriesVerified: int,
 *     skippedNullHashes: int,
 *     purgedTombstones: int,
 *     unprovenTombstones: int,
 *     unkeyedEntries: int,
 *     unsealedAfterCutover: int
 * }
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The archive window helper adds one more collaborator to the chain walk.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
class AuditHashService implements
	AuditHashServiceInterface,
	AuditSealInterface,
	AuditRechainInterface,
	AuditResealInterface,
	AuditSealWindowInterface
{
	/**
	 * The genesis seed used for the first entry in the hash chain.
	 *
	 * ⚠️ VERSIONED, and versioned TOGETHER WITH the canonical form. The seed and
	 * the set of fields {@see getCanonicalJson()} covers are jointly the chain's
	 * identity: change either and every previously stored hash stops being
	 * re-derivable. ADR-003 Rule 4 therefore treats a change to either as a
	 * migration event — verify under the outgoing form, record the verdict,
	 * then re-seal — never an in-place edit.
	 *
	 * v1 → v2 (2026-08-28): the flow attribution fields joined the canonical
	 * form so that re-pointing an audit row at a different flow run breaks
	 * verification instead of going unnoticed. The v1 form is preserved in
	 * {@see AuditCanonicalV1} solely so the migration could verify what it was
	 * about to overwrite; see
	 * {@see \OCA\OpenRegister\Migration\RechainAuditTrailForFlowAttribution}.
	 *
	 * @var string
	 */
	/**
	 * The counters of a re-chain window before its first row.
	 *
	 * @var array{rechained: int, tombstonesPreserved: int, lastId: int}
	 */
	private const EMPTY_RECHAIN_WINDOW = [
		'rechained' => 0,
		'tombstonesPreserved' => 0,
		'lastId' => 0,
	];

	private const GENESIS_SEED = 'openregister-genesis-v2';

	/**
	 * Well-known advisory lock key serializing ALL seal passes.
	 *
	 * Seal passes race each other across requests: each reads a predecessor
	 * hash and then UPDATEs, so two interleaved passes can chain a boundary
	 * row over a stale predecessor —
	 * a false tamper alarm on the next verifyChain(). A single exclusive
	 * lock on this key makes seal passes strictly sequential.
	 *
	 * @var string
	 */
	private const SEAL_LOCK_KEY = 'openregister/audit-seal';

	/**
	 * Number of acquisition attempts before giving up on the seal lock.
	 *
	 * @var int
	 */
	private const SEAL_LOCK_ATTEMPTS = 3;

	/**
	 * Delay between seal-lock acquisition attempts, in microseconds.
	 *
	 * @var int
	 */
	private const SEAL_LOCK_RETRY_DELAY_USEC = 50000;

	/**
	 * Rows sealed per sweep pass.
	 *
	 * Bounded so one cron tick cannot hold the seal lock for an unbounded time
	 * while a large backlog drains — the sweep is resumable by construction,
	 * since it always selects the oldest unsealed rows.
	 *
	 * @var integer
	 */
	private const SWEEP_BATCH_SIZE = 500;

	/**
	 * Whether the audit archive table exists; null until first asked.
	 *
	 * @var boolean|null
	 */
	private ?bool $archiveExists = null;

	/**
	 * The highest archived id the current chain walk verified, or null when it read none.
	 *
	 * @var integer|null
	 */
	private ?int $archiveBoundaryId = null;

	/**
	 * Most ids in one IN list when a seal reads the payload of unsealed rows.
	 *
	 * @var integer
	 */
	private const PAYLOAD_CHUNK = 1000;

	/**
	 * Most rows one sweep will re-chain in a single pass.
	 *
	 * The sweep cannot seal a gap in place. If a row was left unsealed and LATER
	 * rows were then sealed inline, those later rows chained onto the newest
	 * SEALED row — skipping the gap. Filling the gap afterwards gives it that
	 * same predecessor, so two rows share one parent: a fan-out, which is
	 * exactly the corruption this whole subsystem exists to detect. Observed
	 * live: rows 455956 and 455957 both chained onto 455955.
	 *
	 * So the sweep re-chains from the oldest gap FORWARD, rewriting the tail.
	 * That is only acceptable while the tail is small, hence this bound. A gap
	 * with more rows after it than this is a backlog rather than a hiccup, and
	 * belongs to the deliberate operator repair, not to a five-minute cron.
	 *
	 * @var integer
	 */
	private const MAX_SWEEP_RECHAIN = 5000;

	/**
	 * App-config key recording when the seal lock was last acquired.
	 *
	 * @var string
	 */
	private const SEAL_LOCK_SINCE_KEY = 'audit_seal_lock_since';

	/**
	 * Age past which a held seal lock is treated as abandoned, in seconds.
	 *
	 * A genuine pass is bounded by MAX_SWEEP_RECHAIN rows and finishes in
	 * seconds, so fifteen minutes is far beyond anything legitimate while still
	 * leaving a wide margin on a loaded instance.
	 *
	 * @var integer
	 */
	private const STALE_SEAL_LOCK_SECONDS = 900;

	/**
	 * App-config key holding the hash-chain cutover marker: the first audit id
	 * written after the cutover migration ran.
	 *
	 * A row below it with no hash predates the cutover and is legacy; a row at or
	 * past it with no hash should have been sealed by the current code, so it
	 * fails verification. Absent (0): no cutover recorded, every unsealed row is
	 * legacy, as before. Written once by Version1Date20261124193002.
	 *
	 * @var string
	 */
	public const SEAL_CUTOVER_KEY = 'audit_seal_cutover_id';

	/**
	 * A chain walk before its first window; `from` and `to` go in front.
	 *
	 * @var array<string, mixed>
	 */
	private const FRESH_CHAIN_WALK = [
		'afterId' => 0,
		'previousHash' => null,
		'brokenAt' => null,
		'entriesVerified' => 0,
		'skippedNullHashes' => 0,
		'purgedTombstones' => 0,
		'unprovenTombstones' => 0,
		'unkeyedEntries' => 0,
		'unsealedAfterCutover' => 0,
	];

	/**
	 * Whether THIS service instance currently holds the seal lock.
	 *
	 * The seal lock is not re-entrant: acquiring it twice without releasing
	 * throws LockedException (verified against DBLockingProvider). So when a
	 * batch seal is in progress and a nested seal pass is reached, the
	 * acquisition cannot succeed — the holder is us, and we are further up
	 * our own call stack, so waiting is waiting for ourselves.
	 *
	 * Tracking ownership lets acquireSealLock() answer that case immediately
	 * instead of sleeping through its whole retry budget first.
	 *
	 * @var boolean
	 */
	private bool $holdsSealLock = false;

	/**
	 * The cutover marker once read: false before the first read, null when none is recorded.
	 *
	 * @var int|null|false
	 */
	private int|null|false $sealCutover = false;

	/**
	 * Constructor for AuditHashService.
	 *
	 * @param IDBConnection $db The database connection
	 * @param ILockingProvider $lockingProvider Advisory lock provider serializing seal passes
	 * @param LoggerInterface $logger Logger for fail-soft lock warnings
	 * @param IAppConfig $appConfig Records when the seal lock was taken, to detect an abandoned one
	 * @param AuditChainKey|null $chainKey Keys the chain from its keyed-from row on; without it every link is unkeyed
	 * @param AuditTombstoneLedgerInterface|null $tombstoneLedger Proves tombstones; without it a tombstone is counted, not proven
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ILockingProvider $lockingProvider,
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $appConfig,
		private readonly ?AuditChainKey $chainKey = null,
		private readonly ?AuditTombstoneLedgerInterface $tombstoneLedger = null,
	) {
	}//end __construct()

	/**
	 * Compute the genesis hash (used as previousHash for the first entry).
	 *
	 * @return string The SHA-256 hex digest of the genesis seed
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function getGenesisHash(): string {
		return hash('sha256', self::GENESIS_SEED);
	}//end getGenesisHash()

	/**
	 * Get the canonical JSON representation of an audit trail entry for hashing.
	 *
	 * Excludes the `hash` and `previousHash` fields and uses sorted keys
	 * with no whitespace (compact canonical form).
	 *
	 * @param AuditTrail $entry The audit trail entry
	 *
	 * @return string The canonical JSON string
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function getCanonicalJson(AuditTrail $entry): string {
		$data = $entry->jsonSerialize();

		// Remove hash chain fields from the canonical representation.
		unset($data['hash'], $data['previousHash']);

		// Sort keys for deterministic output.
		ksort($data);

		return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	}//end getCanonicalJson()

	/**
	 * Compute the chain link for an audit trail entry.
	 *
	 * From the keyed-from row on, the link is an HMAC-SHA256 under the chain
	 * key, so it cannot be recomputed by someone who can only write the table.
	 * Rows before it keep their unkeyed SHA-256 link.
	 *
	 * @param AuditTrail $entry The audit trail entry to hash
	 * @param string $previousHash The hash of the previous entry in the chain
	 *
	 * @return string The hex digest
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function computeHash(AuditTrail $entry, string $previousHash): string {
		$canonicalJson = $this->getCanonicalJson(entry: $entry);

		if ($this->isKeyedRow(id: $entry->getId()) === true) {
			return $this->chainKey->hmac(data: $previousHash . $canonicalJson);
		}

		return hash('sha256', $previousHash . $canonicalJson);
	}//end computeHash()

	/**
	 * Whether a row is chained with the key.
	 *
	 * @param int|null $id The row id.
	 *
	 * @return bool
	 */
	private function isKeyedRow(?int $id): bool {
		return $this->chainKey?->isKeyed(id: $id) === true;
	}//end isKeyedRow()

	/**
	 * Start the keyed chain after the last existing row, once.
	 *
	 * The existing rows keep their unkeyed links and are verified first, so the
	 * verdict on them is on record; the next row links onto the last of them
	 * under the key. Runs under the seal lock, so no row is sealed in between.
	 *
	 * @return array{started: bool, keyedFrom: int|null, unkeyedChain: array<string, mixed>|null}
	 *
	 * @throws RuntimeException When the seal lock cannot be taken.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function startKeyedChain(): array {
		if ($this->chainKey === null || $this->chainKey->keyedFrom() !== null) {
			return ['started' => false, 'keyedFrom' => $this->chainKey?->keyedFrom(), 'unkeyedChain' => null];
		}

		if ($this->acquireSealLock() === false) {
			throw new RuntimeException('The audit seal lock is unavailable; the keyed chain was not started.');
		}

		try {
			return $this->startKeyedChainLocked(chainKey: $this->chainKey);
		} finally {
			$this->releaseSealLock();
		}
	}//end startKeyedChain()

	/**
	 * Verify the unkeyed rows and start the keyed chain after the last of them; the seal lock is held.
	 *
	 * @param AuditChainKey $chainKey The chain key to start.
	 *
	 * @return array{started: bool, keyedFrom: int|null, unkeyedChain: array<string, mixed>|null}
	 */
	private function startKeyedChainLocked(AuditChainKey $chainKey): array {
		$unkeyedChain = $this->verifyChain();
		$keyedFrom    = ($this->maxAuditId() + 1);
		$chainKey->startAt(id: $keyedFrom);

		return ['started' => true, 'keyedFrom' => $keyedFrom, 'unkeyedChain' => $unkeyedChain];
	}//end startKeyedChainLocked()

	/**
	 * The highest audit row id, or 0 when there are none.
	 *
	 * @return int
	 */
	private function maxAuditId(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('id'))->from('openregister_audit_trails');
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();

		return (int)$max;
	}//end maxAuditId()

	/**
	 * Seal a batch of already-inserted audit-trail rows into the hash chain.
	 *
	 * Runs one range SELECT, one previous-hash SELECT, and one CASE-based
	 * UPDATE for the whole batch. To keep the chain verifiable when foreign
	 * rows interleave with the batch (concurrent writers), ALL unsealed rows
	 * in the id range [min(ids), max(ids)] are sealed — the hash computed for
	 * any row is deterministic (same canonical JSON + same predecessor).
	 * Already-sealed rows are left untouched and only contribute their stored
	 * hash as the chain link.
	 *
	 * Seal passes are serialized under the exclusive
	 * {@see self::SEAL_LOCK_KEY} advisory lock: without it a concurrent writer could seal a boundary row between our
	 * getHashBefore() read and our UPDATE (or vice versa), chaining one link
	 * over a stale predecessor — a false tamper alarm on the next
	 * verifyChain(). Fail-soft on contention: when the lock cannot be
	 * acquired within a short bounded wait the rows are left unsealed (a
	 * later seal pass chains them; unsealed rows are skipped by both
	 * verifyChain() and getHashBefore()) rather than blocking the write
	 * path. Rows inserted by a concurrent uncommitted transaction that land
	 * inside the range after our range SELECT stay unsealed too — harmless
	 * for the same reason.
	 *
	 * @param int[] $ids The audit-trail row ids to seal.
	 *
	 * @return int Number of rows sealed.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-the-seal-pass-shall-never-re-hash-an-already-sealed-row
	 */
	#[\Override]
	public function sealRows(array $ids): int {
		$ids = self::positiveIds(ids: $ids);

		if ($ids === []) {
			return 0;
		}

		if ($this->acquireSealLock() === false) {
			$this->logRowsLeftUnsealed(count: count($ids));

			return 0;
		}

		try {
			return $this->sealRowsLocked(ids: $ids);
		} finally {
			$this->releaseSealLock();
		}
	}//end sealRows()

	/**
	 * The ids as integers, without the ones that are not positive.
	 *
	 * @param array $ids The ids as given.
	 *
	 * @return list<int>
	 */
	private static function positiveIds(array $ids): array {
		return array_values(
			array_filter(
				array_map('intval', $ids),
				static function (int $id): bool {
					return $id > 0;
				}
			)
		);
	}//end positiveIds()

	/**
	 * Warn that rows were left unsealed because the seal lock was unavailable.
	 *
	 * @param int $count How many rows were left unsealed.
	 *
	 * @return void
	 */
	private function logRowsLeftUnsealed(int $count): void {
		$this->logger->warning(
			'[AuditHashService] seal lock unavailable, leaving ' . $count . ' audit rows unsealed (a later seal pass will chain them)'
		);
	}//end logRowsLeftUnsealed()

	/**
	 * Seal rows that were left unsealed, oldest first.
	 *
	 * This is the "later seal pass" that the fail-soft log messages promise. Until now it did not exist:
	 * nothing swept unsealed rows, so every fail-soft skip was permanent. On the
	 * instance this was written against, 49,123 of 308,937 audit rows — 15.9% —
	 * had no hash, and never would have.
	 *
	 * That matters more than it sounds. The chain's whole purpose is to make
	 * tampering DETECTABLE; a row with no hash is a row nobody can vouch for.
	 *
	 * Works oldest-first and in id order so each batch chains onto an already
	 * settled predecessor, so a batch derives its predecessor once and chains
	 * forward rather than re-deriving it per row.
	 *
	 * @param int $limit Maximum rows to seal in one pass.
	 *
	 * @return int The number of rows sealed.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function sealUnsealed(int $limit = self::SWEEP_BATCH_SIZE): int {
		$fromId = $this->sweepStart(limit: $limit);
		if ($fromId === null) {
			return 0;
		}

		if ($this->acquireSealLock() === false) {
			$this->logSweepSkipped();

			return 0;
		}

		try {
			return $this->sweepFrom(fromId: $fromId, limit: $limit);
		} finally {
			$this->releaseSealLock();
		}

	}//end sealUnsealed()

	/**
	 * Warn that a seal sweep stood down because another holds the seal lock.
	 *
	 * @return void
	 */
	private function logSweepSkipped(): void {
		$this->logger->warning(
			message: '[AuditHashService] Seal sweep skipped: seal lock unavailable.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);
	}//end logSweepSkipped()

	/**
	 * The id a sweep starts from, or null when the sweep has nothing it may do.
	 *
	 * @param int $limit Maximum rows to seal in one pass.
	 *
	 * @return int|null The oldest unsealed id, or null for no sweep.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function sweepStart(int $limit): ?int {
		if ($limit < 1) {
			return null;
		}

		$fromId = $this->getEarliestUnsealedId();
		if ($fromId === null || $this->tailTooLong(fromId: $fromId) === true) {
			return null;
		}

		return $fromId;
	}//end sweepStart()

	/**
	 * Whether the rows from the oldest gap on are more than the sweep may rewrite.
	 *
	 * Re-chaining the tail is bounded, because this runs on a five-minute
	 * cron and must not turn into a 300k-row rewrite. A gap older than the
	 * window is a backlog, not a hiccup, and belongs to the operator repair.
	 *
	 * @param int $fromId The oldest unsealed id.
	 *
	 * @return bool True (and logged) when the sweep must stand down.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function tailTooLong(int $fromId): bool {
		$tail = $this->countRowsFrom(fromId: $fromId);
		if ($tail <= self::MAX_SWEEP_RECHAIN) {
			return false;
		}

		$this->logTailTooLong(fromId: $fromId, tail: $tail);

		return true;
	}//end tailTooLong()

	/**
	 * Warn that the sweep stands down because sealing would rewrite too long a tail.
	 *
	 * @param int $fromId The oldest unsealed row.
	 * @param int $tail   How many rows follow it.
	 *
	 * @return void
	 */
	private function logTailTooLong(int $fromId, int $tail): void {
		$this->logger->warning(
			message: sprintf(
				'[AuditHashService] Oldest unsealed audit row is id %d, with %d row(s) after it — '
				. 'beyond the %d the sweep may rewrite in one pass. Sealing it in place would fan the '
				. 'chain out, so the sweep is standing down. Run occ openregister:rechain-audit-trail.',
				$fromId,
				$tail,
				self::MAX_SWEEP_RECHAIN
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);
	}//end logTailTooLong()

	/**
	 * Re-chain every row from the oldest gap forward, window by window.
	 *
	 * The caller holds the seal lock.
	 *
	 * @param int $fromId The oldest unsealed id.
	 * @param int $limit  Rows per window.
	 *
	 * @return int The number of rows sealed.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function sweepFrom(int $fromId, int $limit): int {
		$previousHash = ($this->getHashBefore(id: $fromId) ?? $this->getGenesisHash());
		$sealed = 0;
		$afterId = ($fromId - 1);

		$rows = $this->rowsAfter(afterId: $afterId, limit: $limit);
		while ($rows !== []) {
			$window = $this->rechainWindow(rows: $rows, previousHash: $previousHash);
			$previousHash = $window['previousHash'];
			$sealed += $window['rechained'];
			$afterId = $window['lastId'];
			$rows = $this->rowsAfter(afterId: $afterId, limit: $limit);
		}

		return $sealed;
	}//end sweepFrom()

	/**
	 * Up to `$limit` rows after the given id, oldest first.
	 *
	 * @param int $afterId Exclusive lower bound on `id`.
	 * @param int $limit   Most rows to return.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function rowsAfter(int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_audit_trails')
			->where($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rowsAfter()

	/**
	 * The id of the oldest row still missing a hash.
	 *
	 * @return int|null The id, or null when every row is sealed.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function getEarliestUnsealedId(): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_audit_trails')
			->where($qb->expr()->isNull('hash'))
			->orderBy('id', 'ASC')
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$id = $result->fetchOne();
		$result->closeCursor();

		if ($id === false || $id === null) {
			return null;
		}

		return (int)$id;
	}//end getEarliestUnsealedId()

	/**
	 * How many rows sit at or after the given id.
	 *
	 * @param int $fromId The inclusive lower bound.
	 *
	 * @return int The row count.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function countRowsFrom(int $fromId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'tail'))
			->from('openregister_audit_trails')
			->where($qb->expr()->gte('id', $qb->createNamedParameter($fromId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$count = $result->fetchOne();
		$result->closeCursor();

		return (int)$count;
	}//end countRowsFrom()

	/**
	 * Count rows still awaiting a seal.
	 *
	 * Exposed so the sweep job can report progress and so an operator can see
	 * whether the backlog is draining. A backlog that only grows means sealing
	 * is failing somewhere, which is exactly the condition that went unnoticed
	 * for as long as no sweeper existed.
	 *
	 * @return int The number of unsealed rows.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function countUnsealed(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'unsealed'))
			->from('openregister_audit_trails')
			->where($qb->expr()->isNull('hash'));

		$result = $qb->executeQuery();
		$count = $result->fetchOne();
		$result->closeCursor();

		return (int)$count;
	}//end countUnsealed()

	/**
	 * A cheap, page-load-safe summary of chain health.
	 *
	 * Deliberately NOT a verification. {@see verifyChain()} reads every row and
	 * recomputes every hash — on the instance this was written against that is
	 * 308,937 SHA-256 computations, far too slow to run because somebody opened
	 * a settings page. This is three COUNT/MAX queries, so an admin sees the one
	 * number that actually rots over time — how many rows the chain cannot vouch
	 * for — without paying for a full walk.
	 *
	 * Verification stays an explicit, operator-initiated action. The distinction
	 * matters: "no rows are unsealed" says the sweeper is keeping up, and says
	 * nothing at all about whether the hashes that ARE stored still agree with
	 * their rows. Only verifyChain() can answer that, and the UI must not let
	 * the cheap number stand in for the expensive one.
	 *
	 * @return array{total: int, sealed: int, unsealed: int, coverage: float, lastSealedId: int|null}
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function getIntegrityStatus(): array {
		$total = $this->countAuditRows();
		$unsealed = $this->countUnsealed();
		$sealed = ($total - $unsealed);
		$lastSealedId = $this->lastSealedId();

		return [
			'total' => $total,
			'sealed' => $sealed,
			'unsealed' => $unsealed,
			'coverage' => $this->sealedCoverage(sealed: $sealed, total: $total),
			'lastSealedId' => $lastSealedId,
		];
	}//end getIntegrityStatus()


	/**
	 * Count every audit row, sealed or not.
	 *
	 * @return int The number of rows.
	 */
	private function countAuditRows(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'total'))
			->from('openregister_audit_trails');
		$result = $qb->executeQuery();
		$total = (int)$result->fetchOne();
		$result->closeCursor();

		return $total;
	}//end countAuditRows()

	/**
	 * The highest id that carries a hash.
	 *
	 * @return int|null The id, or null when no row is sealed.
	 */
	private function lastSealedId(): ?int {
		$qb = $this->db->getQueryBuilder();
		// The max() function builder takes only the field — unlike count(), it
		// has no alias parameter. A second argument is silently swallowed by
		// PHP rather than aliasing anything, so it reads as intent that never
		// happened. fetchOne() takes the first column regardless.
		$qb->select($qb->func()->max('id'))
			->from('openregister_audit_trails')
			->where($qb->expr()->isNotNull('hash'));
		$result = $qb->executeQuery();
		$lastSealed = $result->fetchOne();
		$result->closeCursor();

		if ($lastSealed === false || $lastSealed === null) {
			return null;
		}

		return (int)$lastSealed;
	}//end lastSealedId()

	/**
	 * The sealed share of the trail as a percentage; an empty trail is fully covered.
	 *
	 * @param int $sealed The sealed rows.
	 * @param int $total  All rows.
	 *
	 * @return float The coverage, rounded to two decimals.
	 */
	private function sealedCoverage(int $sealed, int $total): float {
		if ($total > 0) {
			return round((((float) $sealed / (float) $total) * 100.0), 2);
		}

		return 100.0;
	}//end sealedCoverage()

	/**
	 * Re-chain EVERY row from genesis, replacing any stored hash.
	 *
	 * A deliberate, destructive repair — the only operation here that rewrites
	 * hashes that already exist. It is exposed as an occ command and never runs
	 * on a schedule, because "something rewrote the audit hashes" is precisely
	 * the event the chain is built to make suspicious. An operator must ask for
	 * it, and the run is logged at warning level so the rewrite is itself part
	 * of the record.
	 *
	 * It exists because sealing predates the seal lock. Before
	 * {@see self::SEAL_LOCK_KEY} was introduced, concurrent passes could each
	 * read the same predecessor and then write, so many rows ended up chained
	 * onto ONE predecessor — 5,314 such rows over 2,413 predecessors on the
	 * instance this was written against, one of them shared by 442 rows. That is
	 * a fan-out, not a chain, and verifyChain() rightly calls it broken.
	 * sealUnsealed() cannot repair it: it seals rows with NO hash, not rows with
	 * a WRONG one.
	 *
	 * Walks in id order under the seal lock, deriving each row's previousHash
	 * from the row actually before it, so the result is a single chain by
	 * construction rather than by luck.
	 *
	 * Re-chains every row that CAN be re-chained, including rows that never had
	 * a hash, so a single run repairs both failure modes at once: the gaps the
	 * sweeper exists to close, and the mis-chained rows it cannot touch.
	 *
	 * The one exception is a retention tombstone. Its payload was lawfully
	 * destroyed, so it cannot re-hash; its stored hash is carried forward as the
	 * next row's predecessor and left untouched, exactly as verifyChain() treats
	 * it. Rewriting it would hash the emptied row and destroy the only evidence
	 * the tombstone still carries.
	 *
	 * @param int $batchSize Rows re-chained per query window.
	 *
	 * @return array{rechained: int, tombstonesPreserved: int} Rows rewritten, and tombstones left alone.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	#[\Override]
	public function rechainAll(int $batchSize = self::SWEEP_BATCH_SIZE): array {
		$this->logRechainStarted();

		if ($this->acquireSealLock() === false) {
			return $this->refuseRechain();
		}

		try {
			return $this->rechainAllLocked(batchSize: $batchSize);
		} finally {
			$this->releaseSealLock();
		}
	}//end rechainAll()

	/**
	 * Re-chain every row from genesis and log the totals; the seal lock is held.
	 *
	 * @param int $batchSize Rows re-chained per query window.
	 *
	 * @return array{rechained: int, tombstonesPreserved: int} Rows rewritten, and tombstones left alone.
	 */
	private function rechainAllLocked(int $batchSize): array {
		$totals = $this->rechainEveryWindow(
			batchSize: $batchSize,
			window: ['previousHash' => $this->getGenesisHash(), 'lastId' => 0]
		);
		$this->logRechainComplete(totals: $totals);

		return $totals;
	}//end rechainAllLocked()


	/**
	 * Re-seal the chain from one row to its end, after a lawful rewrite of that row.
	 *
	 * The narrow form of {@see rechainAll()}: a row whose stored content was
	 * rewritten on purpose (the anonymisation's redacted diff) no longer hashes
	 * to its stored link, and every row after it committed to that old link. So
	 * the rewritten row and everything after it are re-derived, chained onto the
	 * last sealed row before it; nothing before it is touched. Retention
	 * tombstones are carried forward exactly as rechainAll() carries them.
	 *
	 * Unlike a seal pass this is not fail-soft. A caller that rewrote a row and
	 * cannot re-seal has to know, because the chain is broken until it does.
	 *
	 * @param int $fromId The first row whose content changed.
	 *
	 * @return array{rechained: int, tombstonesPreserved: int} Rows rewritten, and tombstones left alone.
	 *
	 * @throws \InvalidArgumentException When the id is not a row id.
	 * @throws \RuntimeException         When the seal lock cannot be taken; nothing is re-sealed then.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-the-trail-keeps-the-act-and-loses-the-values-req-aao-006
	 */
	#[\Override]
	public function resealFrom(int $fromId): array {
		if ($fromId < 1) {
			throw new InvalidArgumentException(sprintf('Cannot re-seal the audit chain from row %d: it is not a row id.', $fromId));
		}

		if ($this->acquireSealLock() === false) {
			throw new RuntimeException(sprintf('The audit seal lock is unavailable; the chain was not re-sealed from row %d.', $fromId));
		}

		try {
			return $this->resealFromLocked(fromId: $fromId);
		} finally {
			$this->releaseSealLock();
		}
	}//end resealFrom()

	/**
	 * Re-chain from one row to the end, onto the last sealed row before it, and log it; the seal lock is held.
	 *
	 * @param int $fromId The first row whose content changed.
	 *
	 * @return array{rechained: int, tombstonesPreserved: int} Rows rewritten, and tombstones left alone.
	 */
	private function resealFromLocked(int $fromId): array {
		$totals = $this->rechainEveryWindow(
			batchSize: self::SWEEP_BATCH_SIZE,
			window: ['previousHash' => ($this->getHashBefore(id: $fromId) ?? $this->getGenesisHash()), 'lastId' => ($fromId - 1)]
		);
		$this->logger->info(
			message: sprintf('[AuditHashService] Re-sealed %d audit row(s) from row %d after a recorded rewrite.', $totals['rechained'], $fromId),
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);

		return $totals;
	}//end resealFromLocked()

	/**
	 * Log, at warning level, that a full re-chain starts.
	 *
	 * @return void
	 */
	private function logRechainStarted(): void {
		$this->logger->warning(
			message: '[AuditHashService] FULL RE-CHAIN STARTED — every audit hash will be recomputed. '
				. 'This rewrites stored hashes and must only ever run as a deliberate operator repair.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);
	}//end logRechainStarted()

	/**
	 * Refuse a re-chain because the seal lock is unavailable.
	 *
	 * @return array{rechained: int, tombstonesPreserved: int} Nothing re-chained.
	 */
	private function refuseRechain(): array {
		$this->logger->error(
			message: '[AuditHashService] Re-chain aborted: seal lock unavailable. '
				. 'Refusing to re-chain while another seal pass may be writing.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);

		return [
			'rechained' => 0,
			'tombstonesPreserved' => 0,
		];
	}//end refuseRechain()

	/**
	 * Walk every window in id order from genesis, carrying the chain across windows.
	 *
	 * The caller holds the seal lock.
	 *
	 * @param int                                         $batchSize Rows re-chained per query window.
	 * @param array{previousHash: string, lastId: int}     $window    Where the walk starts: the link before it and the id it starts after.
	 *
	 * @return array{rechained: int, tombstonesPreserved: int} Rows rewritten, and tombstones left alone.
	 */
	private function rechainEveryWindow(int $batchSize, array $window): array {
		$totals = ['rechained' => 0, 'tombstonesPreserved' => 0];

		while (true) {
			$rows = $this->auditRowsAfter(afterId: $window['lastId'], batchSize: $batchSize);
			if ($rows === []) {
				return $totals;
			}

			$window = $this->rechainWindow(rows: $rows, previousHash: $window['previousHash']);
			$totals['rechained'] += $window['rechained'];
			$totals['tombstonesPreserved'] += $window['tombstonesPreserved'];
		}
	}//end rechainEveryWindow()

	/**
	 * The next window of audit rows after an id, in id order.
	 *
	 * @param int $afterId   The last id of the previous window (0 to start).
	 * @param int $batchSize Rows per window.
	 *
	 * @return array<int, array<string, mixed>> The rows; empty when the walk is done.
	 */
	private function auditRowsAfter(int $afterId, int $batchSize): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_audit_trails')
			->where($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($batchSize);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end auditRowsAfter()

	/**
	 * Log, at warning level, how many rows a full re-chain rewrote.
	 *
	 * @param array{rechained: int, tombstonesPreserved: int} $totals The re-chain totals.
	 *
	 * @return void
	 */
	private function logRechainComplete(array $totals): void {
		$this->logger->warning(
			message: sprintf(
				'[AuditHashService] FULL RE-CHAIN COMPLETE — %d audit row(s) re-chained from genesis, '
				. '%d retention tombstone(s) left untouched.',
				$totals['rechained'],
				$totals['tombstonesPreserved']
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);
	}//end logRechainComplete()

	/**
	 * Re-chain one window of rows, carrying the chain across it.
	 *
	 * Split out of {@see rechainAll()} so the outer method reads as the repair's
	 * shape — acquire the lock, walk windows, report — and this one holds the
	 * per-row rule. The caller holds the seal lock.
	 *
	 * @param array<int, array<string, mixed>> $rows One window, in id order.
	 * @param string $previousHash Hash of the row before this window.
	 *
	 * @return array{previousHash: string, rechained: int, tombstonesPreserved: int, lastId: int}
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function rechainWindow(array $rows, string $previousHash): array {
		$window = ['previousHash' => $previousHash] + self::EMPTY_RECHAIN_WINDOW;

		foreach ($rows as $row) {
			$window['lastId'] = (int)$row['id'];

			// A retention tombstone must NOT be re-chained: see tombstoneLink().
			if (($row['purged_at'] ?? null) !== null) {
				$window['previousHash'] = $this->tombstoneLink(row: $row, previousHash: $window['previousHash']);
				$window['tombstonesPreserved']++;
				continue;
			}

			$window['previousHash'] = $this->rechainRow(row: $row, previousHash: $window['previousHash']);
			$window['rechained']++;
		}

		return $window;
	}//end rechainWindow()


	/**
	 * The link a retention tombstone hands to the next row: its stored hash, if it has one.
	 *
	 * A retention tombstone must NOT be re-chained. Its payload was lawfully
	 * destroyed, so recomputing its hash would hash the emptied row and
	 * silently replace the one piece of evidence the tombstone still carries —
	 * under a banner reading "repair". Its stored hash is also the link the
	 * next row committed to, so carrying it forward keeps the chain continuous:
	 * verifyChain() treats a tombstone exactly this way, and the two must agree
	 * or a re-chain would manufacture the break it was run to fix.
	 *
	 * @param array<string, mixed> $row          The tombstone row.
	 * @param string               $previousHash Hash of the row before it.
	 *
	 * @return string The hash the next row chains onto.
	 */
	private function tombstoneLink(array $row, string $previousHash): string {
		$storedHash = ($row['hash'] ?? null);
		if ($storedHash !== null && $storedHash !== '') {
			return $storedHash;
		}

		return $previousHash;
	}//end tombstoneLink()

	/**
	 * Recompute one row's hash on its predecessor and store both.
	 *
	 * @param array<string, mixed> $row          The row.
	 * @param string               $previousHash Hash of the row before it.
	 *
	 * @return string The row's new hash, which the next row chains onto.
	 */
	private function rechainRow(array $row, string $previousHash): string {
		$entry = new AuditTrail();
		$entry->hydrate(object: $this->mapRowToEntity(row: $row));

		$row['hash'] = $this->computeHash(entry: $entry, previousHash: $previousHash);
		$row['previous_hash'] = $previousHash;
		$this->storeChainLink(row: $row);

		// Every row becomes the predecessor of the next, which is what makes
		// the result one chain rather than a fan-out.
		return $row['hash'];
	}//end rechainRow()

	/**
	 * Write a row's hash and previous hash.
	 *
	 * @param array<string, mixed> $row The row, carrying its new `hash` and `previous_hash`.
	 *
	 * @return void
	 */
	private function storeChainLink(array $row): void {
		$update = $this->db->getQueryBuilder();
		$update->update('openregister_audit_trails')
			->set('hash', $update->createNamedParameter($row['hash']))
			->set('previous_hash', $update->createNamedParameter($row['previous_hash']))
			->where(
				$update->expr()->eq(
					'id',
					$update->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)
				)
			);
		$update->executeStatement();
	}//end storeChainLink()

	/**
	 * Seal a batch of rows — body of {@see sealRows()}, caller holds the
	 * seal lock and has already normalised `$ids` to positive integers.
	 *
	 * @param int[] $ids The audit-trail row ids to seal (non-empty).
	 *
	 * @return int Number of rows sealed.
	 */
	private function sealRowsLocked(array $ids): int {
		$minId = min($ids);

		// Walk every row in the id range so interleaved foreign rows keep
		// their place in the chain. A sealed row contributes only its hash as
		// a chain link, so the range is read as an `id, hash` skeleton and the
		// full payload is fetched for the unsealed rows alone: bytes read stay
		// proportional to what is sealed, not to the window's id span.
		$rows = $this->withUnsealedPayloads(links: $this->linksBetween(minId: $minId, maxId: max($ids)));
		if ($rows === []) {
			return 0;
		}

		$previousHash = ($this->getHashBefore(id: $minId) ?? $this->getGenesisHash());

		$updates = $this->chainUnsealed(rows: $rows, previousHash: $previousHash);
		if ($updates === []) {
			return 0;
		}

		$this->writeSeals(updates: $updates);

		return count($updates);
	}//end sealRowsLocked()

	/**
	 * The `id` and `hash` of every row in the inclusive range, oldest first.
	 *
	 * @param int $minId Inclusive lower bound.
	 * @param int $maxId Inclusive upper bound.
	 *
	 * @return array<int, array<string, mixed>> The skeleton rows.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function linksBetween(int $minId, int $maxId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'hash')
			->from('openregister_audit_trails')
			->where($qb->expr()->gte('id', $qb->createNamedParameter($minId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->lte('id', $qb->createNamedParameter($maxId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end linksBetween()

	/**
	 * The skeleton with each unsealed row replaced by its full row, in the
	 * skeleton's order. Sealed rows stay `id, hash` only. An unsealed row that
	 * is gone by the time its payload is read is left out, as the full-range
	 * read would have missed it too.
	 *
	 * @param array<int, array<string, mixed>> $links The skeleton, oldest first.
	 *
	 * @return array<int, array<string, mixed>> The rows to chain.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function withUnsealedPayloads(array $links): array {
		$unsealed = self::unsealedIds(links: $links);
		if ($unsealed === []) {
			return $links;
		}

		return self::replacedByFullRows(links: $links, full: $this->rowsWithIds(ids: $unsealed));
	}//end withUnsealedPayloads()

	/**
	 * The ids of the skeleton's unsealed rows, in its order.
	 *
	 * @param array<int, array<string, mixed>> $links The skeleton.
	 *
	 * @return array<int, int>
	 */
	private static function unsealedIds(array $links): array {
		$unsealed = [];
		foreach ($links as $link) {
			if (self::isUnsealed(row: $link) === true) {
				$unsealed[] = (int)$link['id'];
			}
		}

		return $unsealed;
	}//end unsealedIds()

	/**
	 * The skeleton with each unsealed row replaced by its full row; one whose full row is gone is left out.
	 *
	 * @param array<int, array<string, mixed>> $links The skeleton, oldest first.
	 * @param array<int, array<string, mixed>> $full  The full rows of the unsealed ones, by id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function replacedByFullRows(array $links, array $full): array {
		$rows = [];
		foreach ($links as $link) {
			if (self::isUnsealed(row: $link) === false) {
				$rows[] = $link;
				continue;
			}

			if (isset($full[(int)$link['id']]) === true) {
				$rows[] = $full[(int)$link['id']];
			}
		}

		return $rows;
	}//end replacedByFullRows()

	/**
	 * Whether a row carries no hash yet.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return bool
	 */
	private static function isUnsealed(array $row): bool {
		$hash = ($row['hash'] ?? null);

		return ($hash === null || $hash === '');
	}//end isUnsealed()

	/**
	 * The full rows with the given ids, keyed by id. Read in chunks so the IN
	 * list stays within every supported database's parameter limit.
	 *
	 * @param list<int> $ids The ids (non-empty).
	 *
	 * @return array<int, array<string, mixed>> The rows by id.
	 */
	private function rowsWithIds(array $ids): array {
		$rows = [];
		foreach (array_chunk($ids, self::PAYLOAD_CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from('openregister_audit_trails')
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));

			$result = $qb->executeQuery();
			foreach ($result->fetchAll() as $row) {
				$rows[(int)$row['id']] = $row;
			}

			$result->closeCursor();
		}

		return $rows;
	}//end rowsWithIds()

	/**
	 * The hash and predecessor of each unsealed row, walking the range in id order.
	 *
	 * An already sealed row is not rewritten; its hash becomes the next chain link.
	 *
	 * @param array<int, array<string, mixed>> $rows         The range, oldest first.
	 * @param string                           $previousHash Hash of the sealed row before the range.
	 *
	 * @return array<int, array{hash: string, previousHash: string}> Keyed by row id.
	 */
	private function chainUnsealed(array $rows, string $previousHash): array {
		$updates = [];
		foreach ($rows as $row) {
			$storedHash = ($row['hash'] ?? null);
			if ($storedHash !== null && $storedHash !== '') {
				// Already sealed — adopt its hash as the next chain link.
				$previousHash = $storedHash;
				continue;
			}

			$updates[(int)$row['id']] = $this->sealOf(row: $row, previousHash: $previousHash);
			$previousHash = $updates[(int)$row['id']]['hash'];
		}

		return $updates;
	}//end chainUnsealed()

	/**
	 * The seal of one unsealed row: its hash, chained to the hash before it.
	 *
	 * @param array  $row          The audit row.
	 * @param string $previousHash The hash of the row before it.
	 *
	 * @return array{hash: string, previousHash: string}
	 */
	private function sealOf(array $row, string $previousHash): array {
		$entry = new AuditTrail();
		$entry->hydrate(object: $this->mapRowToEntity(row: $row));

		return [
			'hash' => $this->computeHash(entry: $entry, previousHash: $previousHash),
			'previousHash' => $previousHash,
		];
	}//end sealOf()

	/**
	 * Write a batch of seals as a single CASE-based UPDATE.
	 *
	 * @param array<int, array{hash: string, previousHash: string}> $updates Keyed by row id (non-empty).
	 *
	 * @return void
	 */
	private function writeSeals(array $updates): void {
		$tableName = $this->db->getQueryBuilder()->getTableName('openregister_audit_trails');
		[$hashCases, $hashParameters] = self::caseClauses(updates: $updates, field: 'hash');
		[$prevCases, $prevParameters] = self::caseClauses(updates: $updates, field: 'previousHash');

		$idList = implode(',', array_map('intval', array_keys($updates)));

		$sql = 'UPDATE ' . $tableName
			. ' SET hash = CASE id ' . implode(' ', $hashCases) . ' ELSE hash END,'
			. ' previous_hash = CASE id ' . implode(' ', $prevCases) . ' ELSE previous_hash END'
			. ' WHERE id IN (' . $idList . ')';

		$this->db->executeStatement($sql, array_merge($hashParameters, $prevParameters));
	}//end writeSeals()

	/**
	 * The `WHEN id THEN ?` clauses of one column, with their parameters in the same order.
	 *
	 * @param array<int, array{hash: string, previousHash: string}> $updates The seals by row id.
	 * @param string                                                 $field   The seal field to write.
	 *
	 * @return array{0: list<string>, 1: list<string>}
	 */
	private static function caseClauses(array $updates, string $field): array {
		$cases = [];
		$parameters = [];
		foreach ($updates as $id => $values) {
			$cases[] = 'WHEN ' . ((int)$id) . ' THEN ?';
			$parameters[] = $values[$field];
		}

		return [$cases, $parameters];
	}//end caseClauses()

	/**
	 * Try to acquire the exclusive advisory lock serializing seal passes.
	 *
	 * Bounded, short wait: {@see self::SEAL_LOCK_ATTEMPTS} attempts with
	 * {@see self::SEAL_LOCK_RETRY_DELAY_USEC} between them. Sealing is
	 * fail-soft, so on sustained contention the caller logs and leaves the
	 * rows unsealed instead of blocking the surrounding write path.
	 *
	 * @return bool True when the lock was acquired.
	 */
	private function acquireSealLock(): bool {
		// We already hold it: refuse WITHOUT waiting.
		//
		// The lock is exclusive and not re-entrant, so a second acquisition from
		// inside our own critical section can never succeed. Retrying means
		// sleeping SEAL_LOCK_ATTEMPTS x SEAL_LOCK_RETRY_DELAY_USEC — 100 ms —
		// for a holder that is this same call stack, and which cannot release
		// until we return.
		//
		// This is the common case during a configuration import, not an edge
		// case: a seal pass takes the lock for a batch and an object write
		// inside that batch reaches a seal pass of its own. One import produced 1,041 of these, each paying the
		// full 100 ms — roughly 100 seconds of a repair run spent in usleep(),
		// which is why the process looked busy while the database sat idle.
		//
		// Returning false is the SAME outcome as before, reached immediately.
		// Sealing is fail-soft by design: the caller logs, leaves the row
		// unsealed, and a later seal pass chains it.
		if ($this->holdsSealLock === true) {
			return false;
		}

		if ($this->tryAcquireSealLock() === true) {
			return true;
		}

		return $this->breakStaleSealLock();
	}//end acquireSealLock()

	/**
	 * Try to take the seal lock a few times, waiting between attempts for another holder to finish.
	 *
	 * @return bool True when the lock was taken.
	 */
	private function tryAcquireSealLock(): bool {
		for ($attempt = 1; $attempt <= self::SEAL_LOCK_ATTEMPTS; $attempt++) {
			try {
				$this->lockingProvider->acquireLock(self::SEAL_LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
				$this->holdsSealLock = true;
				$this->appConfig->setValueInt('openregister', self::SEAL_LOCK_SINCE_KEY, time());

				return true;
			} catch (LockedException) {
				// Held by ANOTHER process — a concurrent cron seal pass, say.
				// That holder can finish and release, so waiting is worthwhile.
				if ($attempt < self::SEAL_LOCK_ATTEMPTS) {
					usleep(self::SEAL_LOCK_RETRY_DELAY_USEC);
				}
			}
		}

		return false;
	}//end tryAcquireSealLock()

	/**
	 * Release a seal lock whose holder died, and take it.
	 *
	 * ILockingProvider has no owner and no liveness check: a process killed
	 * inside its critical section never reaches `releaseSealLock()`, and
	 * DBLockingProvider only reaps expired rows from a separate cleanup job. The
	 * lock therefore survives its holder for the remainder of its TTL — measured
	 * here at 46 minutes after an interrupted upgrade.
	 *
	 * That is worse than an outage, because it is a SILENT one. Every sweep in
	 * that window returns 0, which is also the value meaning "nothing to seal",
	 * so a dead sweeper and an idle one are indistinguishable from the outside
	 * while the backlog grows.
	 *
	 * Hence our own timestamp. A live holder refreshes it on each acquisition,
	 * so a timestamp older than STALE_SEAL_LOCK_SECONDS means no living process
	 * is inside the section — a real seal pass is bounded by
	 * MAX_SWEEP_RECHAIN rows and cannot run that long. Breaking the lock is then
	 * safe, and is announced at warning level because "something took a lock and
	 * died" is worth seeing even when recovered from.
	 *
	 * @return bool True when the stale lock was broken and acquired.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function breakStaleSealLock(): bool {
		$since = $this->appConfig->getValueInt('openregister', self::SEAL_LOCK_SINCE_KEY, 0);
		if ($since === 0 || (time() - $since) < self::STALE_SEAL_LOCK_SECONDS) {
			return false;
		}

		$this->logBreakingStaleLock(heldFor: (time() - $since));
		if ($this->retakeSealLock() === false) {
			return false;
		}

		$this->holdsSealLock = true;
		$this->appConfig->setValueInt('openregister', self::SEAL_LOCK_SINCE_KEY, time());

		return true;
	}//end breakStaleSealLock()


	/**
	 * Announce, at warning level, that an abandoned seal lock is being broken.
	 *
	 * @param int $heldFor Seconds since the holder last took the lock.
	 *
	 * @return void
	 */
	private function logBreakingStaleLock(int $heldFor): void {
		$this->logger->warning(
			message: sprintf(
				'[AuditHashService] Seal lock has been held for %d seconds, longer than any real seal pass '
				. 'can run. Treating it as abandoned by a process that died inside its critical section, '
				. 'and breaking it so sealing resumes.',
				$heldFor
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
		);
	}//end logBreakingStaleLock()

	/**
	 * Release the abandoned seal lock and take it for this process.
	 *
	 * @return bool False when the lock could not be broken (logged).
	 */
	private function retakeSealLock(): bool {
		try {
			$this->lockingProvider->releaseLock(self::SEAL_LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
			$this->lockingProvider->acquireLock(self::SEAL_LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[AuditHashService] Could not break the stale seal lock: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'app' => 'openregister']
			);

			return false;
		}

		return true;
	}//end retakeSealLock()

	/**
	 * Release the exclusive seal lock acquired by {@see acquireSealLock()}.
	 *
	 * @return void
	 */
	private function releaseSealLock(): void {
		// Ownership is cleared FIRST, and unconditionally.
		//
		// Both callers release from a `finally`, so this runs even when sealing
		// threw. If the flag were cleared only after a successful
		// releaseLock(), a throwing release would leave it stuck true and every
		// subsequent seal in this process would refuse instantly — turning a
		// performance guard into a silent stop-sealing switch.
		$this->holdsSealLock = false;
		$this->appConfig->setValueInt('openregister', self::SEAL_LOCK_SINCE_KEY, 0);

		$this->lockingProvider->releaseLock(self::SEAL_LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
	}//end releaseSealLock()

	/**
	 * Verify the integrity of the hash chain.
	 *
	 * Iterates audit trail entries in order and validates that each entry's
	 * stored hash matches the recomputed hash.
	 *
	 * ## Retention tombstones
	 *
	 * A row purged under a retention policy keeps its `id`, `created`, `hash`
	 * and `previous_hash` and is stamped with `purged_at`; its payload is
	 * blanked (see {@see \OCA\OpenRegister\Db\AuditTrailMapper::clearLogs()}).
	 * Its content therefore no longer re-hashes to the stored value, but the
	 * stored value is still the link the NEXT row committed to — so the chain
	 * is carried forward across it and the row is counted as a declared
	 * tombstone rather than reported as a break.
	 *
	 * This is what makes a lawful purge distinguishable from tampering. Before
	 * tombstoning, a purge physically removed the row and verification failed
	 * at the row AFTER it, producing exactly the symptom an attacker would
	 * (or#2265): the audit trail could not tell the two apart.
	 *
	 * `purgedAt` is not part of the canonical JSON: adding any key to it would
	 * change the hash of every row ever written. The tombstone ledger proves the
	 * flag instead (#2328): every purge appends an entry naming the row's id and
	 * stored hash to a hash chain of its own, keyed once the audit chain is. A
	 * tombstone with no matching entry, such as a `purged_at` set by a direct
	 * UPDATE, is reported as a break at that row. Tombstones from before the
	 * ledger existed were taken in once, as `pre-ledger`, and are reported as
	 * `unprovenTombstones`: counted, not proven.
	 *
	 * @param int|null $from Start entry ID (inclusive), null for beginning
	 * @param int|null $to End entry ID (inclusive), null for end
	 *
	 * @return array{
	 *     valid: bool,
	 *     entriesVerified: int,
	 *     brokenAt: int|null,
	 *     skippedNullHashes: int,
	 *     purgedTombstones: int,
	 *     unprovenTombstones: int,
	 *     unkeyedEntries: int,
	 *     keyedFrom: int|null,
	 *     keyBoundaryIntact: bool,
	 *     unsealedAfterCutover: int,
	 *     sealCutoverId: int|null,
	 *     tombstoneLedger: array{valid: bool, entriesVerified: int, brokenAt: int|null, unkeyedEntries: int}|null,
	 *     archiveBoundaryId: int|null,
	 *     range?: array{from: int, to: int}
	 * }
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	#[\Override]
	public function verifyChain(?int $from = null, ?int $to = null): array {
		$this->archiveBoundaryId = null;
		$walk = $this->startChainWalk(from: $from, to: $to);

		// Walk in windows rather than one unbounded query. The DB is not the
		// constraint here — Postgres returns the whole trail by index scan in
		// ~350 ms — but the CLIENT is: libpq buffers an entire result set before
		// PHP sees the first row, so `select *` over 309,090 rows at ~5.8 KB
		// wide pulls ~1.8 GB into the driver. That memory is invisible to
		// memory_get_peak_usage() because it is held in C, so the failure mode
		// is not a clean PHP fatal but the OS killing the process — measured
		// here as an occ run dying with SIGKILL while PHP still reported a 57 MB
		// peak. Windowing keeps the driver's buffer bounded and, incidentally,
		// cuts a partial walk from ~129 s to under a second.
		while ($walk['brokenAt'] === null) {
			$rows = $this->readChainWindow(afterId: $walk['afterId'], to: $to);
			if (empty($rows) === true) {
				break;
			}

			$walk = $this->verifyChainWindow(walk: $walk, rows: $rows);
		}

		return $this->buildChainReport(walk: $walk);
	}//end verifyChain()

	/**
	 * The state a chain walk starts in.
	 *
	 * When starting from a specific id, the walk carries on from the hash of
	 * the nearest sealed entry before it.
	 *
	 * @param int|null $from Start entry ID (inclusive), null for beginning.
	 * @param int|null $to   End entry ID (inclusive), null for end.
	 *
	 * @return array
	 *
	 * @phpstan-return ChainWalk
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function startChainWalk(?int $from, ?int $to): array {
		$walk = ['from' => $from, 'to' => $to] + self::FRESH_CHAIN_WALK;

		if ($from !== null) {
			$walk['previousHash'] = $this->getHashBefore(id: $from);
			$walk['afterId'] = ($from - 1);
		}

		return $walk;
	}//end startChainWalk()

	/**
	 * Verify one window of the chain, stopping at the first break.
	 *
	 * @param array $walk The walk so far.
	 * @param array<int, array<string, mixed>> $rows The window's rows, oldest first.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array
	 *
	 * @phpstan-return ChainWalk
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function verifyChainWindow(array $walk, array $rows): array {
		$ledger = $this->ledgerEntriesFor(rows: $rows);
		foreach ($rows as $row) {
			$walk = $this->verifyChainRow(walk: $walk, row: $row, ledger: $ledger);
			if ($walk['brokenAt'] !== null) {
				return $walk;
			}
		}

		return $walk;
	}//end verifyChainWindow()

	/**
	 * Carry the walk over one row.
	 *
	 * Entries without hashes (pre-migration entries) are skipped. A retention
	 * tombstone: the payload was lawfully destroyed, so it cannot re-hash, but
	 * its stored hash is still the link the next row committed to. Carry it
	 * forward and count it. Reporting this as a break would recreate the exact
	 * ambiguity the tombstone exists to remove.
	 *
	 * @param array $walk The walk so far.
	 * @param array<string, mixed> $row The row.
	 * @param array<int, array{auditHash: string, reason: string}>|null $ledger The window's ledger entries, or null when tombstones are not proven.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array
	 *
	 * @phpstan-return ChainWalk
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function verifyChainRow(array $walk, array $row, ?array $ledger = null): array {
		$walk['afterId'] = (int)$row['id'];
		$storedHash = ($row['hash'] ?? null);

		if ($storedHash === null || $storedHash === '') {
			return $this->countUnsealedRow(walk: $walk, id: (int)$row['id']);
		}

		if (($row['purged_at'] ?? null) !== null) {
			return $this->verifyTombstone(walk: $walk, row: $row, ledger: $ledger);
		}

		return $this->verifySealedRow(walk: $walk, row: $row);
	}//end verifyChainRow()

	/**
	 * Carry the walk over a tombstone, which the ledger must prove once adopted.
	 *
	 * A tombstone whose ledger entry is missing or names another hash was not
	 * written by a purge: it is a break at that row (#2328).
	 *
	 * @param array $walk The walk so far.
	 * @param array<string, mixed> $row The tombstoned row, carrying a non-empty hash.
	 * @param array<int, array{auditHash: string, reason: string}>|null $ledger The window's ledger entries, or null when tombstones are not proven.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array
	 *
	 * @phpstan-return ChainWalk
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	private function verifyTombstone(array $walk, array $row, ?array $ledger): array {
		$id = (int)$row['id'];
		if ($ledger !== null && self::provesTombstone(entry: ($ledger[$id] ?? null), row: $row) === false) {
			$walk['brokenAt'] = $id;
			return $walk;
		}

		if ($ledger !== null && $ledger[$id]['reason'] === AuditTombstoneLedgerInterface::REASON_PRE_LEDGER) {
			$walk['unprovenTombstones']++;
		}

		$walk['purgedTombstones']++;
		$walk['previousHash'] = (string)$row['hash'];
		return $walk;
	}//end verifyTombstone()

	/**
	 * Whether a ledger entry exists for a tombstoned row and names its hash.
	 *
	 * @param array{auditHash: string, reason: string}|null $entry The row's ledger entry, or null when it has none.
	 * @param array<string, mixed>                          $row   The tombstoned row.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true array{auditHash: string, reason: string} $entry
	 */
	private static function provesTombstone(?array $entry, array $row): bool {
		return $entry !== null && $entry['auditHash'] === (string)$row['hash'];
	}//end provesTombstone()

	/**
	 * The ledger entries of a window's tombstones, or null when tombstones are not proven.
	 *
	 * Null without a ledger, or before it adopted the tombstones that predate
	 * it: until then a missing entry proves nothing, and the walk counts
	 * tombstones as it always did.
	 *
	 * @param array<int, array<string, mixed>> $rows The window's rows.
	 *
	 * @return array<int, array{auditHash: string, reason: string}>|null
	 */
	private function ledgerEntriesFor(array $rows): ?array {
		if ($this->tombstoneLedger === null || $this->tombstoneLedger->isAdopted() === false) {
			return null;
		}

		$ids = self::tombstoneIds(rows: $rows);
		if ($ids === []) {
			return [];
		}

		return $this->tombstoneLedger->entriesFor(auditIds: $ids);
	}//end ledgerEntriesFor()

	/**
	 * The ids of a window's tombstoned (purged) rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The window's rows.
	 *
	 * @return array<int, int>
	 */
	private static function tombstoneIds(array $rows): array {
		$ids = [];
		foreach ($rows as $row) {
			if (($row['purged_at'] ?? null) !== null) {
				$ids[] = (int)$row['id'];
			}
		}

		return $ids;
	}//end tombstoneIds()

	/**
	 * Count a row without a hash: legacy before the cutover marker, a failure after it.
	 *
	 * Neither kind is a chain link, so the walk's previous hash stays where it is.
	 * A post-cutover row is not a tamper break (nothing stored disagrees), so the
	 * walk carries on and the report counts every such row.
	 *
	 * @param array $walk The walk so far.
	 * @param int   $id   The unsealed row's id.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array
	 *
	 * @phpstan-return ChainWalk
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-verification-shall-distinguish-legacy-unsealed-rows-from-unsealed-rows-written-after-the-cutover
	 */
	private function countUnsealedRow(array $walk, int $id): array {
		$cutover = $this->sealCutoverId();
		if ($cutover !== null && $id >= $cutover) {
			$walk['unsealedAfterCutover']++;
			return $walk;
		}

		$walk['skippedNullHashes']++;

		return $walk;
	}//end countUnsealedRow()

	/**
	 * The first audit id written after the hash-chain cutover, or null when none is recorded.
	 *
	 * Read once per service instance: the marker is written by a migration and never moves.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-verification-shall-distinguish-legacy-unsealed-rows-from-unsealed-rows-written-after-the-cutover
	 */
	private function sealCutoverId(): ?int {
		if ($this->sealCutover === false) {
			$marker = $this->appConfig->getValueInt('openregister', self::SEAL_CUTOVER_KEY, 0);
			$this->sealCutover = null;
			if ($marker > 0) {
				$this->sealCutover = $marker;
			}
		}

		return $this->sealCutover;
	}//end sealCutoverId()

	/**
	 * Re-hash a sealed row over the walk's previous hash and compare.
	 *
	 * @param array $walk The walk so far.
	 * @param array<string, mixed> $row The row, carrying a non-empty hash.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array
	 *
	 * @phpstan-return ChainWalk
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function verifySealedRow(array $walk, array $row): array {
		if ($this->rowHashMatches(walk: $walk, row: $row) === false) {
			$walk['brokenAt'] = (int)$row['id'];
			return $walk;
		}

		$walk['previousHash'] = $row['hash'];
		$walk['entriesVerified']++;
		if ($this->isKeyedRow(id: (int)$row['id']) === false) {
			$walk['unkeyedEntries']++;
		}

		return $walk;
	}//end verifySealedRow()

	/**
	 * Whether a sealed row's stored hash is its content re-hashed over the walk's previous hash.
	 *
	 * @param array                $walk The walk so far.
	 * @param array<string, mixed> $row  The row, carrying a non-empty hash.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return bool True when the hashes match.
	 */
	private function rowHashMatches(array $walk, array $row): bool {
		$entry = new AuditTrail();
		$entry->hydrate(object: $this->mapRowToEntity(row: $row));
		$previousHash = ($walk['previousHash'] ?? $this->getGenesisHash());

		return $this->computeHash(entry: $entry, previousHash: $previousHash) === $row['hash'];
	}//end rowHashMatches()

	/**
	 * Read one window of the chain, in id order, after the given id.
	 *
	 * Split out of {@see verifyChain()} so the walk reads as the verification
	 * rule rather than as query construction. See verifyChain() for why the walk
	 * is windowed at all: the driver buffers a whole result set in C, so one
	 * unbounded query gets the process OS-killed on a real trail.
	 *
	 * @param int $afterId Exclusive lower bound on `id`.
	 * @param int|null $to Inclusive upper bound on `id`, or null for none.
	 *
	 * @return array<int, array<string, mixed>> The window's rows, oldest first.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AuditChainWindow holds the pure merge of the two windows.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function readChainWindow(int $afterId, ?int $to): array {
		$range = ['afterId' => $afterId, 'to' => $to];
		$rows  = $this->fetchWindow(qb: $this->chainWindowQuery(range: $range, table: AuditChainWindow::LIVE));
		if ($this->hasArchive() === false) {
			return $rows;
		}

		$archived = $this->fetchWindow(qb: $this->chainWindowQuery(range: $range, table: AuditChainWindow::ARCHIVE));
		$window   = array_slice(AuditChainWindow::merge(live: $rows, archive: $archived), 0, self::SWEEP_BATCH_SIZE);
		$reads   = ['archive' => $archived, 'window' => $window];
		$this->archiveBoundaryId = AuditChainWindow::lastArchivedId(reads: $reads, current: $this->archiveBoundaryId);

		return $window;
	}//end readChainWindow()

	/**
	 * Run a window query and return its rows.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fetchWindow(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end fetchWindow()

	/**
	 * Whether the audit archive table exists, read once per service.
	 *
	 * @return bool
	 */
	private function hasArchive(): bool {
		if ($this->archiveExists === null) {
			$this->archiveExists = $this->db->tableExists(AuditChainWindow::ARCHIVE);
		}

		return $this->archiveExists;
	}//end hasArchive()

	/**
	 * The nearer predecessor row of a live candidate and the archive's own, when there is an archive.
	 *
	 * @param int                        $id   The entry ID.
	 * @param array<string, mixed>|false $live The live candidate, or false.
	 *
	 * @return array<string, mixed>|false
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AuditChainWindow::latest() is the pure pick of the nearer predecessor.
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private function withArchivedPredecessor(int $id, array|false $live): array|false {
		if ($this->hasArchive() === false) {
			return $live;
		}

		return AuditChainWindow::latest(live: $live, archive: $this->fetchFirst(qb: $this->hashBeforeQuery(id: $id, table: AuditChainWindow::ARCHIVE)));
	}//end withArchivedPredecessor()

	/**
	 * The query for the next window of audit rows, in id order, up to an optional last id.
	 *
	 * @param array{afterId: int, to: int|null} $range The id the window starts after, and the last id to read (null for no end).
	 * @param string                            $table The live audit table or the archive.
	 *
	 * @return IQueryBuilder
	 */
	private function chainWindowQuery(array $range, string $table=AuditChainWindow::LIVE): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($table)
			->where($qb->expr()->gt('id', $qb->createNamedParameter($range['afterId'], IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults(self::SWEEP_BATCH_SIZE);

		if ($range['to'] !== null) {
			$qb->andWhere(
				$qb->expr()->lte('id', $qb->createNamedParameter($range['to'], IQueryBuilder::PARAM_INT))
			);
		}

		return $qb;
	}//end chainWindowQuery()

	/**
	 * Assemble the verifyChain() result.
	 *
	 * Both exits of the walk return the same shape, differing only in whether
	 * `brokenAt` is set, so building it in one place keeps them from drifting
	 * apart — which for a tamper-evidence report would mean the "valid" and
	 * "broken" answers disagreeing about what they counted.
	 *
	 * @param array $walk The finished walk: where it broke (null when the range
	 *                   is intact), the rows that re-hashed, carried no hash or
	 *                   were lawfully purged, and the requested range.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array{
	 *     valid: bool,
	 *     entriesVerified: int,
	 *     brokenAt: int|null,
	 *     skippedNullHashes: int,
	 *     purgedTombstones: int,
	 *     unprovenTombstones: int,
	 *     unkeyedEntries: int,
	 *     keyedFrom: int|null,
	 *     keyBoundaryIntact: bool,
	 *     unsealedAfterCutover: int,
	 *     sealCutoverId: int|null,
	 *     tombstoneLedger: array{valid: bool, entriesVerified: int, brokenAt: int|null, unkeyedEntries: int}|null,
	 *     archiveBoundaryId: int|null,
	 *     range?: array{from: int|null, to: int|null}
	 * }
	 */
	private function buildChainReport(array $walk): array {
		$boundaryIntact = ($this->chainKey?->boundaryIntact() ?? true);
		$ledger         = $this->tombstoneLedger?->verify();
		$response       = array_merge(
			['valid' => self::chainValid(walk: $walk, boundaryIntact: $boundaryIntact, ledger: $ledger)],
			self::walkCounters(walk: $walk),
			$this->keyAndCutoverFields(walk: $walk, boundaryIntact: $boundaryIntact, ledger: $ledger)
		);

		return self::withRange(response: $response, walk: $walk);
	}//end buildChainReport()

	/**
	 * Whether a finished walk, the key boundary and the tombstone ledger together make an intact chain.
	 *
	 * @param array                     $walk           The finished walk.
	 * @param bool                      $boundaryIntact Whether the key boundary is intact.
	 * @param array<string, mixed>|null $ledger         The tombstone ledger's verdict, or null without a ledger.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return bool True when the chain is valid.
	 */
	private static function chainValid(array $walk, bool $boundaryIntact, ?array $ledger): bool {
		$ledgerValid = ($ledger === null || $ledger['valid'] === true);

		return ($walk['brokenAt'] === null && $boundaryIntact === true && $walk['unsealedAfterCutover'] === 0 && $ledgerValid === true);
	}//end chainValid()

	/**
	 * The walk's counters as the report carries them, in report order.
	 *
	 * @param array $walk The finished walk.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array<string, int|null> The counters.
	 */
	private static function walkCounters(array $walk): array {
		$counters = [];
		foreach (['entriesVerified', 'brokenAt', 'skippedNullHashes', 'purgedTombstones', 'unprovenTombstones', 'unkeyedEntries'] as $key) {
			$counters[$key] = $walk[$key];
		}

		return $counters;
	}//end walkCounters()

	/**
	 * The report's key-boundary, cutover and ledger fields, in report order.
	 *
	 * @param array                     $walk           The finished walk.
	 * @param bool                      $boundaryIntact Whether the key boundary is intact.
	 * @param array<string, mixed>|null $ledger         The tombstone ledger's verdict, or null without a ledger.
	 *
	 * @phpstan-param ChainWalk $walk
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function keyAndCutoverFields(array $walk, bool $boundaryIntact, ?array $ledger): array {
		return [
			'keyedFrom' => $this->chainKey?->keyedFrom(),
			'keyBoundaryIntact' => $boundaryIntact,
			'unsealedAfterCutover' => $walk['unsealedAfterCutover'],
			'sealCutoverId' => $this->sealCutoverId(),
			'tombstoneLedger' => $ledger,
			'archiveBoundaryId' => $this->archiveBoundaryId,
		];
	}//end keyAndCutoverFields()

	/**
	 * A chain report with the range it covered, when the walk was bounded.
	 *
	 * @param array<string, mixed> $response The report.
	 * @param array<string, mixed> $walk     The finished walk.
	 *
	 * @return array<string, mixed>
	 */
	private static function withRange(array $response, array $walk): array {
		if ($walk['from'] !== null || $walk['to'] !== null) {
			$response['range'] = [
				'from' => ($walk['from'] ?? $walk['brokenAt']),
				'to' => ($walk['to'] ?? $walk['brokenAt']),
			];
		}

		return $response;
	}//end withRange()

	/**
	 * Get the hash of the nearest SEALED entry before the given ID.
	 *
	 * Unsealed rows (hash NULL/empty — fail-soft leftovers or
	 * pre-migration entries) are skipped, exactly mirroring how
	 * {@see verifyChain()} walks the chain: it skips null-hash rows and
	 * carries the last SEALED hash forward. Chaining a new seal from the
	 * immediately-prior row instead would fall back to genesis whenever
	 * that row happens to be unsealed, permanently breaking verification
	 * at that link.
	 *
	 * @param int $id The entry ID
	 *
	 * @return string|null The hash of the nearest prior sealed entry, or null if none
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function getHashBefore(int $id): ?string {
		$row = $this->withArchivedPredecessor(id: $id, live: $this->fetchFirst(qb: $this->hashBeforeQuery(id: $id, table: AuditChainWindow::LIVE)));
		if ($row === false || $row['hash'] === null || $row['hash'] === '') {
			return null;
		}

		return $row['hash'];
	}//end getHashBefore()

	/**
	 * The query for the hash of the last sealed row before an id.
	 *
	 * @param int    $id    The id.
	 * @param string $table The live audit table or the archive.
	 *
	 * @return IQueryBuilder
	 */
	private function hashBeforeQuery(int $id, string $table=AuditChainWindow::LIVE): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('id', 'hash')
			->from($table)
			->where(
				$qb->expr()->lt('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT))
			)
			->andWhere($qb->expr()->isNotNull('hash'))
			->andWhere(
				$qb->expr()->neq('hash', $qb->createNamedParameter(''))
			)
			->orderBy('id', 'DESC')
			->setMaxResults(1);

		return $qb;
	}//end hashBeforeQuery()

	/**
	 * The first row a query returns, or false.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<string, mixed>|false
	 */
	private function fetchFirst(IQueryBuilder $qb): array|false {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return $row;
	}//end fetchFirst()

	/**
	 * Map a database row to entity-compatible array with camelCase keys.
	 *
	 * @param array $row The database row
	 *
	 * @return array The mapped array with camelCase keys
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	private function mapRowToEntity(array $row): array {
		$mapped = [];
		foreach ($row as $key => $value) {
			// Convert snake_case to camelCase.
			$camelKey = lcfirst(
				str_replace('_', '', ucwords($key, '_'))
			);
			$mapped[$camelKey] = $value;
		}

		return $mapped;
	}//end mapRowToEntity()
}//end class
