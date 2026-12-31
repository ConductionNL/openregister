<?php

/**
 * OpenRegister ObjectSlugBackfillWriter
 *
 * Writes a slug backfill plan in chunked transactions and hands what was
 * written to the ledger (#4037).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapper\MagicSlugStoreInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Exception\SlugBackfillWriteException;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The write side of the slug backfill.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */
class ObjectSlugBackfillWriter {

	/**
	 * Rows per write transaction, so a large table does not hold its row locks
	 * for the whole write and one failure does not roll back every row.
	 */
	private const WRITE_CHUNK = 500;

	/**
	 * Constructor.
	 *
	 * @param MagicSlugStoreInterface              $magicMapper Writes the slug column.
	 * @param IDBConnection            $db          Wraps each chunk in a transaction.
	 * @param ObjectSlugBackfillLedger $ledger      Audits the run and evicts the cache.
	 * @param LoggerInterface          $logger      Receives the skipped-row warnings.
	 */
	public function __construct(
		private readonly MagicSlugStoreInterface $magicMapper,
		private readonly IDBConnection $db,
		private readonly ObjectSlugBackfillLedger $ledger,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write a plan in chunked transactions, evict the schema's cached objects and
	 * record the run in the audit trail (one entry when at least one slug changed).
	 *
	 * Each write only applies when the row still has no slug, as the plan was
	 * made against; a row a normal save gave a slug meanwhile is skipped and
	 * logged. A chunk that fails is rolled back, the chunks before it stay
	 * written and the audit entry lists exactly those.
	 *
	 * @param ObjectSlugChangeSet $planned The planned writes, their table and the run's counters
	 *                                     (copied into the audit entry).
	 *
	 * @return int The number of planned writes skipped because the row changed.
	 *
	 * @throws SlugBackfillWriteException When a write fails (that chunk is rolled back first; the
	 *                                     earlier chunks are audited and evicted before it is thrown).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	public function write(ObjectSlugChangeSet $planned): int {
		$tally   = ['applied' => [], 'skipped' => 0];
		$failure = $this->writeChunks(planned: $planned, tally: $tally);
		$applied = $tally['applied'];
		$skipped = $tally['skipped'];

		// Also after a failed chunk: what the earlier chunks wrote is real, so the
		// entry must list it and the cache must not keep serving the old slugs. A run
		// that changed nothing leaves no entry (the console summary still says so).
		if ($applied !== []) {
			$this->ledger->record(applied: $planned->withChanges(changes: $applied)->withCounters(counters: ['skipped' => $skipped]));
		}

		if ($failure !== null) {
			throw new SlugBackfillWriteException(applied: count($applied), skipped: $skipped, previous: $failure);
		}

		return $skipped;
	}//end write()

	/**
	 * Write the plan chunk by chunk, stopping at the first chunk that fails.
	 *
	 * @param ObjectSlugChangeSet                       $planned The planned writes and their table.
	 * @param array{applied: list<array>, skipped: int} $tally   Steps written and skipped, by reference.
	 *
	 * @return Throwable|null Why a chunk failed, or null when every chunk was written.
	 */
	private function writeChunks(ObjectSlugChangeSet $planned, array &$tally): ?Throwable {
		try {
			foreach (array_chunk($planned->changes, self::WRITE_CHUNK) as $chunk) {
				$this->writeChunk(chunk: $planned->withChanges(changes: $chunk), tally: $tally);
			}
		} catch (Throwable $e) {
			return $e;
		}

		return null;
	}//end writeChunks()

	/**
	 * Write one chunk of the plan in one transaction.
	 *
	 * @param ObjectSlugChangeSet                       $chunk The chunk's writes and their table.
	 * @param array{applied: list<array>, skipped: int} $tally Steps written, and steps skipped because
	 *                                                         the row changed, by reference.
	 *
	 * @return void
	 *
	 * @throws Throwable When a write fails (the chunk is rolled back first).
	 */
	private function writeChunk(ObjectSlugChangeSet $chunk, array &$tally): void {
		$holders = $this->chunkHolders(chunk: $chunk);

		$this->db->beginTransaction();
		try {
			$written = $this->writeSteps(chunk: $chunk, holders: $holders, tally: $tally);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		array_push($tally['applied'], ...$written);
	}//end writeChunk()

	/**
	 * Write a chunk's steps, counting and logging the ones that are skipped.
	 *
	 * @param ObjectSlugChangeSet                       $chunk   The chunk's writes and their table.
	 * @param array<string, list<string>>               $holders Slug => live holder uuids, read just now.
	 * @param array{applied: list<array>, skipped: int} $tally   Steps written, and steps skipped because
	 *                                                           the row changed, by reference.
	 *
	 * @return list<array> The steps written.
	 *
	 * @throws Throwable When a write fails.
	 */
	private function writeSteps(ObjectSlugChangeSet $chunk, array $holders, array &$tally): array {
		$written = [];
		foreach ($chunk->changes as $step) {
			$skipped = $this->stepOutcome(step: $step, chunk: $chunk, holders: $holders);
			if ($skipped === null) {
				$written[] = $step;
				continue;
			}

			$tally['skipped']++;
			$this->logger->warning($skipped, ['app' => 'openregister', 'path' => 'backfill', 'objectUuid' => $step['uuid']]);
		}

		return $written;
	}//end writeSteps()

	/**
	 * Write one step unless another object took its slug meanwhile.
	 *
	 * @param array                       $step    The step: uuid, old and new slug.
	 * @param ObjectSlugChangeSet         $chunk   The chunk's table.
	 * @param array<string, list<string>> $holders Slug => live holder uuids, read just now.
	 *
	 * @return string|null The skip warning, or null when the slug was written.
	 *
	 * @throws Throwable When the write fails.
	 */
	private function stepOutcome(array $step, ObjectSlugChangeSet $chunk, array $holders): ?string {
		// A slug another object took meanwhile is not written.
		$skipped = $this->takenWarning(step: $step, chunk: $chunk);
		if ($this->takenMeanwhile(step: $step, holders: $holders) === false) {
			$skipped = $this->writeStep(step: $step, chunk: $chunk);
		}

		return $skipped;
	}//end stepOutcome()

	/**
	 * Who holds each of a chunk's new slugs right now.
	 *
	 * The plan was made against the slugs held when the run started; a save
	 * during a long run may have taken one since. Re-check the chunk's slugs
	 * (one query) right before writing it, so the window is one chunk, not the run.
	 *
	 * @param ObjectSlugChangeSet $chunk The chunk's writes and their table.
	 *
	 * @return array<string, list<string>> Holder uuids per slug
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	private function chunkHolders(ObjectSlugChangeSet $chunk): array {
		return $this->magicMapper->findSlugState(
			table: new RegisterSchema(register: $chunk->register, schema: $chunk->schema),
			slugs: array_values(array_filter(array_column($chunk->changes, 'new'), static fn ($slug): bool => is_string($slug) && $slug !== '')),
			uuids: []
		)['holders'] ?? [];
	}//end chunkHolders()

	/**
	 * The skip warning for a step whose slug another object took meanwhile.
	 *
	 * @param array               $step  The step: uuid, old and new slug.
	 * @param ObjectSlugChangeSet $chunk The chunk's table.
	 *
	 * @return string The warning
	 */
	private function takenWarning(array $step, ObjectSlugChangeSet $chunk): string {
		return sprintf(
			'[ObjectSlug] Backfill skipped object %s in register %s / schema %s: slug "%s" was taken by another object while the backfill ran',
			$step['uuid'],
			(string)$chunk->register->getSlug(),
			(string)$chunk->schema->getSlug(),
			(string)$step['new']
		);
	}//end takenWarning()

	/**
	 * Write one step, or say why it was skipped.
	 *
	 * A row whose slug changed meanwhile is not overwritten (the update touches no row).
	 *
	 * @param array               $step  The step: uuid, old and new slug.
	 * @param ObjectSlugChangeSet $chunk The chunk's table.
	 *
	 * @return string|null The skip warning, or null when the slug was written
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	private function writeStep(array $step, ObjectSlugChangeSet $chunk): ?string {
		$updated = $this->magicMapper->updateSlugColumn(
			table: new RegisterSchema(register: $chunk->register, schema: $chunk->schema),
			uuid: $step['uuid'],
			slug: (string)$step['new']
		);
		if ($updated > 0) {
			return null;
		}

		return $this->changedWarning(step: $step, chunk: $chunk);
	}//end writeStep()

	/**
	 * The skip warning for a step whose row's slug changed meanwhile.
	 *
	 * @param array               $step  The step: uuid, old and new slug.
	 * @param ObjectSlugChangeSet $chunk The chunk's table.
	 *
	 * @return string The warning
	 */
	private function changedWarning(array $step, ObjectSlugChangeSet $chunk): string {
		return sprintf(
			'[ObjectSlug] Backfill skipped object %s in register %s / schema %s: its slug changed while the backfill ran',
			$step['uuid'],
			(string)$chunk->register->getSlug(),
			(string)$chunk->schema->getSlug()
		);
	}//end changedWarning()

	/**
	 * Whether another live object took the planned slug after the plan was made.
	 *
	 * @param array{uuid: string, old: ?string, new: ?string} $step    The planned write.
	 * @param array<string, list<string>>                     $holders Slug => live holder uuids, read just now.
	 *
	 * @return bool True when someone else holds it now.
	 */
	private function takenMeanwhile(array $step, array $holders): bool {
		foreach ($holders[(string)$step['new']] ?? [] as $holder) {
			if ($holder !== $step['uuid']) {
				return true;
			}
		}

		return false;
	}//end takenMeanwhile()
}//end class
