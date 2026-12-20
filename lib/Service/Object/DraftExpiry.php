<?php

/**
 * Removes drafts that outlived their schema's draft lifetime (decisions 216 and 228).
 *
 * A draft that nobody changed for its schema's lifetime is removed. The
 * lifetime is 30 days unless the schema's configuration says otherwise:
 * `draftLifetimeDays` holds another whole number of days, or `false` to keep
 * the schema's drafts. One sweep serves every schema of every app, so no app
 * carries a cleanup of its own.
 *
 * Removal goes through ObjectService::deleteObject(), the delete every other
 * caller uses, so its guards and its file cleanup apply. That path removes a
 * draft for good, with its files, lets a draft through on a schema with an
 * archival block, and leaves one audit-trail entry that names this job
 * (decision 226). A delete the path still refuses (an append-only schema, a
 * referenced object) keeps the draft and is counted as refused.
 *
 * The work of one run is bounded: at most MAX_REMOVALS drafts are removed,
 * and at most MAX_PAGES x PAGE_SIZE expired drafts are read per register and
 * schema pair. The list asks the store for the expired drafts alone, so the
 * rows read are expired rows, and what is left after the cap (removals and
 * reads alike) is counted as deferred and waits for the next run.
 *
 * Nothing here names an app or a procedure (decision 182).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * One sweep over every schema that sets a draft lifetime.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The sweep names the register, the schema, the lifetime
 *   policy and the delete path's value types; the listing half lives in ExpiredDraftLister.
 */
class DraftExpiry implements DraftExpiryInterface {

	/**
	 * How many drafts one read fetches.
	 *
	 * @var integer
	 */
	public const PAGE_SIZE = 100;

	/**
	 * How many reads one register and schema pair gets per sweep; the rest waits for the next sweep.
	 *
	 * @var integer
	 */
	public const MAX_PAGES = 50;

	/**
	 * Finds the expired drafts of one register and schema.
	 *
	 * @var ExpiredDraftLister
	 */
	private readonly ExpiredDraftLister $lister;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objects   Lists and deletes objects.
	 * @param RegisterMapperInterface  $registers Lists the registers.
	 * @param SchemaMapperInterface    $schemas   Loads each register's schemas.
	 * @param LoggerInterface $logger    Records what a sweep could not do.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
		$this->lister = new ExpiredDraftLister(objects: $objects, logger: $logger);
	}//end __construct()

	/**
	 * Remove every draft whose last change is older than its schema's lifetime, up to the run's limit.
	 *
	 * @param DateTimeImmutable $now The moment the lifetimes are measured from.
	 *
	 * @return array{
	 *     schemas: int, expired: int, removed: int, refused: int, deferred: int,
	 *     perSchema: array<int, array{
	 *         register: string, schema: string, lifetimeDays: int, expired: int, removed: int, refused: int, deferred: int
	 *     }>
	 * }
	 *         Register and schema pairs with a lifetime, drafts past it, removed, not removed, left for the
	 *         next run, and the same per pair that holds an expired draft.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	#[\Override]
	public function sweep(DateTimeImmutable $now): array {
		return $this->walk(now: $now, budget: self::MAX_REMOVALS);
	}//end sweep()

	/**
	 * Count what a sweep at this moment would remove, per schema, and remove nothing.
	 *
	 * For an administrator who wants to look before the job runs, the first
	 * run after an upgrade above all: the default lifetime of 30 days applies
	 * to drafts that were kept until now.
	 *
	 * @param DateTimeImmutable $now The moment the lifetimes are measured from.
	 *
	 * @return array{
	 *     schemas: int, expired: int, removed: int, refused: int, deferred: int,
	 *     perSchema: array<int, array{
	 *         register: string, schema: string, lifetimeDays: int, expired: int, removed: int, refused: int, deferred: int
	 *     }>
	 * }
	 *         The same shape as sweep(), with nothing removed: every expired draft is counted as deferred.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
	 */
	#[\Override]
	public function preview(DateTimeImmutable $now): array {
		return $this->walk(now: $now, budget: 0);
	}//end preview()

	/**
	 * Walk every register and schema pair whose drafts expire.
	 *
	 * @param DateTimeImmutable $now    The moment the lifetimes are measured from.
	 * @param int               $budget How many drafts may be removed; zero removes nothing.
	 *
	 * @return array{
	 *     schemas: int, expired: int, removed: int, refused: int, deferred: int,
	 *     perSchema: array<int, array{
	 *         register: string, schema: string, lifetimeDays: int, expired: int, removed: int, refused: int, deferred: int
	 *     }>
	 * }
	 *         The counts.
	 */
	private function walk(DateTimeImmutable $now, int $budget): array {
		$counts = ['schemas' => 0, 'expired' => 0, 'removed' => 0, 'refused' => 0, 'deferred' => 0, 'perSchema' => []];
		foreach ($this->sweepTargets(now: $now) as $target) {
			$counts['schemas']++;
			$row = $this->schemaRow(pair: $target['pair'], budget: ($budget - $counts['removed'] - $counts['refused']));
			if ($row === null) {
				continue;
			}

			$row['lifetimeDays'] = $target['days'];
			$counts = $this->withRow(counts: $counts, row: $row);
		}

		return $counts;
	}//end walk()

	/**
	 * Every register and schema whose drafts have a lifetime, with the cutoff, read lazily.
	 *
	 * Lazily, so each schema is loaded just before its drafts are swept, as the
	 * sweep did when it walked the registers itself.
	 *
	 * @param DateTimeImmutable $now The moment the sweep runs at.
	 *
	 * @return \Generator<int, array{pair: DraftExpiryPair, days: int}> The targets
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	private function sweepTargets(DateTimeImmutable $now): \Generator {
		foreach ($this->registers->findAll(_multitenancy: false) as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			$policy = new DraftStatusPolicy();
			foreach ($register->getSchemas() as $schemaId) {
				$schema = $this->schemaOf(schemaId: $schemaId);
				$days = $this->lifetimeOf(schema: $schema, policy: $policy);
				if ($days !== null) {
					yield ['pair' => new DraftExpiryPair(register: $register, schema: $schema, cutoff: $now->modify('-' . $days . ' days')), 'days' => $days];
				}
			}
		}
	}//end sweepTargets()

	/**
	 * The run's counts with one schema's row added.
	 *
	 * @param array<string, mixed> $counts The run's counts.
	 * @param array<string, mixed> $row    The schema's row, lifetime filled in.
	 *
	 * @return array<string, mixed> The counts
	 */
	private function withRow(array $counts, array $row): array {
		$counts['perSchema'][] = $row;
		foreach (['expired', 'removed', 'refused', 'deferred'] as $key) {
			$counts[$key] += $row[$key];
		}

		return $counts;
	}//end withRow()

	/**
	 * The row of one schema: its expired drafts removed within the budget, or null when none expired.
	 *
	 * @param DraftExpiryPair $pair   The register, the schema and the cutoff.
	 * @param int             $budget The removals left in this run.
	 *
	 * @return array<string, mixed>|null The row
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	private function schemaRow(DraftExpiryPair $pair, int $budget): ?array {
		[$expired, $unread] = $this->lister->expiredIn(pair: $pair);
		if ($expired === [] && $unread === 0) {
			return null;
		}

		return $this->removeWithin(pair: $pair, batch: new DraftExpiryBatch(expired: $expired, unread: $unread, budget: $budget));
	}//end schemaRow()

	/**
	 * How many days the drafts of a schema may go unchanged, or null when the sweep leaves the schema alone.
	 *
	 * @param Schema|null       $schema The schema, null when it could not be loaded.
	 * @param DraftStatusPolicy $policy The lifetime rules.
	 *
	 * @return int|null The days.
	 */
	private function lifetimeOf(?Schema $schema, DraftStatusPolicy $policy): ?int {
		if ($schema === null || $this->holdsDrafts(schema: $schema) === false) {
			return null;
		}

		return $policy->draftLifetimeDays(schema: $schema);
	}//end lifetimeOf()

	/**
	 * Whether a schema stores objects of its own, so it can hold a draft.
	 *
	 * A schema served from an object source (a view, an external table) has
	 * no stored status and nothing here may ask that source for drafts.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when its objects live in OpenRegister.
	 */
	private function holdsDrafts(Schema $schema): bool {
		return $schema->getObjectSource() === null;
	}//end holdsDrafts()

	/**
	 * Remove the expired drafts of one pair while the run's budget lasts.
	 *
	 * @param DraftExpiryPair  $pair  The register and schema, and the cutoff the list was made with, asked again just before each delete.
	 * @param DraftExpiryBatch $batch Its expired drafts, how many lie beyond what one run reads (they wait for the next run),
	 *                                and how many delete attempts are left in this run.
	 *
	 * @return array{register: string, schema: string, lifetimeDays: int, expired: int, removed: int, refused: int, deferred: int}
	 *         The counts of this pair; the caller fills in the lifetime.
	 */
	private function removeWithin(DraftExpiryPair $pair, DraftExpiryBatch $batch): array {
		$row = self::reportRow(pair: $pair, batch: $batch);

		foreach ($batch->expired as $uuid) {
			if (($row['removed'] + $row['refused']) >= $batch->budget) {
				$row['deferred'] = ((int) $row['deferred'] + 1);
				continue;
			}

			$outcome       = $this->removalOutcome(pair: $pair, uuid: $uuid);
			$row[$outcome] = ((int) $row[$outcome] + 1);
		}

		return $row;
	}//end removeWithin()

	/**
	 * A register and schema's report row before any draft is removed.
	 *
	 * @param DraftExpiryPair  $pair  The register and schema.
	 * @param DraftExpiryBatch $batch The expired uuids, the unread count and the budget.
	 *
	 * @return array{register: string, schema: string, lifetimeDays: int, expired: int, removed: int, refused: int, deferred: int}
	 */
	private static function reportRow(DraftExpiryPair $pair, DraftExpiryBatch $batch): array {
		$register = $pair->register;
		$schema = $pair->schema;

		return [
			'register' => (string)($register->getSlug() ?? $register->getId()),
			'schema' => (string)($schema->getSlug() ?? $schema->getId()),
			'lifetimeDays' => 0,
			'expired' => (count($batch->expired) + $batch->unread),
			'removed' => 0,
			'refused' => 0,
			'deferred' => $batch->unread,
		];
	}//end reportRow()

	/**
	 * Remove one expired draft and say how it went.
	 *
	 * @param DraftExpiryPair $pair The register and schema.
	 * @param string          $uuid The draft.
	 *
	 * @return string `removed`, or `refused` when the delete was refused.
	 */
	private function removalOutcome(DraftExpiryPair $pair, string $uuid): string {
		if ($this->remove(pair: $pair, uuid: $uuid) === true) {
			return 'removed';
		}

		return 'refused';
	}//end removalOutcome()

	/**
	 * A register's schema, or null when it cannot be loaded.
	 *
	 * @param mixed $schemaId The id the register lists.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaOf(mixed $schemaId): ?Schema {
		if (is_int($schemaId) === false && is_string($schemaId) === false) {
			return null;
		}

		try {
			return $this->schemas->find($schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: '[DraftExpiry] A schema could not be loaded, its drafts are left alone',
				context: ['schema' => (string)$schemaId, 'exception' => $exception->getMessage()]
			);

			return null;
		}
	}//end schemaOf()

	/**
	 * Delete one expired draft through the ordinary delete path.
	 *
	 * The list was read before the first delete, and a sweep can take a
	 * while: the owner may have sent the draft since. The object is read
	 * again here and deleted only while it is still a draft last changed
	 * before the cutoff, so a submission that just got its receipt is never
	 * removed. An object that cannot be read again is left alone.
	 *
	 * @param DraftExpiryPair $pair The register, the schema and the cutoff: drafts last changed before it are expired.
	 * @param string          $uuid The draft.
	 *
	 * @return bool True when it was removed.
	 */
	private function remove(DraftExpiryPair $pair, string $uuid): bool {
		try {
			if ($this->stillExpired(pair: $pair, uuid: $uuid) === false) {
				return false;
			}

			return $this->deleteDraft(pair: $pair, uuid: $uuid);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: '[DraftExpiry] An expired draft was not removed',
				context: self::logContext(pair: $pair, uuid: $uuid) + ['exception' => $exception->getMessage()]
			);

			return false;
		}
	}//end remove()

	/**
	 * Whether a draft is, read again now, still a draft last changed before the cutoff.
	 *
	 * @param DraftExpiryPair $pair The register, the schema and the cutoff.
	 * @param string          $uuid The draft.
	 *
	 * @return bool True when it may still be removed.
	 *
	 * @throws Throwable When the object cannot be read again.
	 */
	private function stillExpired(DraftExpiryPair $pair, string $uuid): bool {
		if ($this->lister->isExpired(candidate: $this->reread(pair: $pair, uuid: $uuid), cutoff: $pair->cutoff) === true) {
			return true;
		}

		$this->logger->info(
			message: '[DraftExpiry] A draft was not removed: it is no longer an expired draft',
			context: self::logContext(pair: $pair, uuid: $uuid)
		);

		return false;
	}//end stillExpired()

	/**
	 * The draft as it is now, read without access checks or an audit entry.
	 *
	 * @param DraftExpiryPair $pair The register and schema.
	 * @param string          $uuid The draft.
	 *
	 * @return mixed The object as the object service finds it.
	 *
	 * @throws Throwable When the object cannot be read.
	 */
	private function reread(DraftExpiryPair $pair, string $uuid): mixed {
		return $this->objects->find(
			id: $uuid,
			options: new ObjectFindOptions(register: $pair->register, schema: $pair->schema, render: false, audit: false),
			_rbac: false,
			_multitenancy: false
		);
	}//end reread()

	/**
	 * The log context naming a draft.
	 *
	 * @param DraftExpiryPair $pair The register and schema.
	 * @param string          $uuid The draft.
	 *
	 * @return array{register: string|null, schema: string|null, uuid: string} The context.
	 */
	private static function logContext(DraftExpiryPair $pair, string $uuid): array {
		return ['register' => $pair->register->getSlug(), 'schema' => $pair->schema->getSlug(), 'uuid' => $uuid];
	}//end logContext()

	/**
	 * Delete a draft through the ordinary delete path.
	 *
	 * RBAC off: a background job has no session, and the lifetime the
	 * schema declares is the authorisation. Everything else the delete
	 * path guards (append-only, referential integrity, files) stays
	 * on; the path itself makes a draft's delete permanent and writes
	 * its audit-trail entry. DraftExpiryJob runs the sweep under its
	 * own name, so that entry says which job removed the draft.
	 *
	 * @param DraftExpiryPair $pair The register and schema.
	 * @param string          $uuid The draft.
	 *
	 * @return bool True when it was removed.
	 */
	private function deleteDraft(DraftExpiryPair $pair, string $uuid): bool {
		return $this->objects->deleteObject(
			deletion: new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $pair->register, schema: $pair->schema)),
			_rbac: false,
			_multitenancy: false
		);
	}//end deleteDraft()
}//end class
