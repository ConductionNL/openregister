<?php

/**
 * Purge one soft-deleted object whose recovery window has run out
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Throwable;

/**
 * The purge of one expired row: refuse a row whose register or schema no longer
 * resolves, or that the legal hold or the retention clocks hold, carry out the
 * declared scope, write the destruction record, write the
 * `system.purge` audit row, and only then delete the row. A crash after the
 * records leaves an over-recorded purge, never an unrecorded one.
 *
 * A refused row stays where it is and is reported; the purge never skips it
 * silently.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
class ExpiredDeletionPurge {
	/**
	 * The audit action a purged object's row carries.
	 */
	public const AUDIT_ACTION = 'system.purge';

	/**
	 * The rule a purge's destruction record names.
	 */
	public const DESTRUCTION_RULE = 'retention-purge';

	/**
	 * Rows read per page of the bin.
	 */
	public const PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param PurgeRecords $records The destruction refusals and record, and the audit trail.
	 * @param PurgeTargets $targets The object tables and the schemas.
	 */
	public function __construct(
		private readonly PurgeRecords $records,
		private readonly PurgeTargets $targets,
	) {
	}//end __construct()

	/**
	 * Whether a soft-deleted row's purge date has passed.
	 *
	 * @param ObjectEntity      $object The row.
	 * @param DateTimeImmutable $now    The moment of the sweep.
	 *
	 * @return bool False for a live row, a row without a purge date, or one whose date is unreadable or still ahead.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function isDue(ObjectEntity $object, DateTimeImmutable $now): bool {
		$purgeDate = ($object->getDeleted()['purgeDate'] ?? null);
		if (is_string($purgeDate) === false || $purgeDate === '') {
			return false;
		}

		try {
			return new DateTimeImmutable($purgeDate) <= $now;
		} catch (Exception) {
			return false;
		}
	}//end isDue()

	/**
	 * Purge one row when it is due and nothing refuses it.
	 *
	 * @param ObjectEntity      $object The soft-deleted row.
	 * @param DateTimeImmutable $now    The moment of the sweep.
	 *
	 * @return string `purged`, `not-due`, or `refused: <reason>`.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function purge(ObjectEntity $object, DateTimeImmutable $now): string {
		if ($this->isDue(object: $object, now: $now) === false) {
			return 'not-due';
		}

		try {
			$refused = $this->recordOrRefuse(object: $object);
			if ($refused !== null) {
				return 'refused: ' . $refused;
			}

			$this->auditAndDelete(object: $object);
		} catch (Throwable $e) {
			return 'refused: ' . $e->getMessage();
		}

		return 'purged';
	}//end purge()

	/**
	 * Walk the whole bin, across organisations and without read rules, and purge every due row.
	 *
	 * A purged row leaves the bin, so the walk only moves its offset past the rows it kept.
	 *
	 * @param DateTimeImmutable $now The moment of the sweep.
	 *
	 * @return array{purged: int, refused: array<string, string>} How many rows went, and why each kept row stayed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function sweep(DateTimeImmutable $now): array {
		$sweep  = new PurgeSweep(now: $now);
		$offset = 0;
		do {
			$page    = $this->targets->objects->findDeletedPageAcrossAllMagicTables(
				page: new ListQuery(limit: self::PAGE_SIZE, offset: $offset),
				access: ['rbac' => false, 'multitenancy' => false]
			)['objects'];
			$full    = (count($page) === self::PAGE_SIZE);
			$offset += $this->sweepPage(page: $page, sweep: $sweep);
		} while ($full === true);

		return $sweep->report();
	}//end sweep()

	/**
	 * Purge the due rows of one page and count each outcome.
	 *
	 * @param array<int, ObjectEntity> $page  The page of the bin.
	 * @param PurgeSweep               $sweep The tally.
	 *
	 * @return int How many rows of the page stayed in the bin.
	 */
	private function sweepPage(array $page, PurgeSweep $sweep): int {
		$kept = 0;
		foreach ($page as $object) {
			$outcome = $this->purge(object: $object, now: $sweep->now);
			if ($sweep->count(uuid: (string) $object->getUuid(), outcome: $outcome) === true) {
				$kept++;
			}
		}

		return $kept;
	}//end sweepPage()

	/**
	 * Refuse a row that cannot be deleted or that the legal hold or clocks hold, before any record is
	 * written; otherwise carry out the scope and write the destruction record.
	 *
	 * @param ObjectEntity $object The due row.
	 *
	 * @return string|null Why the row stays, or null when its destruction is recorded.
	 *
	 * @throws DestructionRefusedException When the scope cannot be honoured or the record not written.
	 */
	private function recordOrRefuse(ObjectEntity $object): ?string {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null || empty($object->getRegister()) === true) {
			return 'the row\'s register or schema no longer resolves, so it cannot be deleted';
		}

		// A cron run has no session, so no destroy right is asked: the legal hold and the retention clocks decide.
		$refusal = $this->records->destruction->systemDestructionRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal->getMessage();
		}

		$this->recordDestruction(object: $object, schema: $schema);

		return null;
	}//end recordOrRefuse()

	/**
	 * Write the system.purge row, then delete the row.
	 *
	 * @param ObjectEntity $object The recorded row.
	 *
	 * @return void
	 */
	private function auditAndDelete(ObjectEntity $object): void {
		$entry = new ObjectAuditEntry(object: $object, action: self::AUDIT_ACTION, context: self::contextOf(object: $object));
		$this->records->auditTrail->writeObjectEvent(entry: $entry);
		$this->targets->objects->delete($object);
	}//end auditAndDelete()

	/**
	 * Carry out the declared scope and write the destruction record.
	 *
	 * @param ObjectEntity $object The row.
	 * @param Schema|null  $schema Its schema, when it resolves.
	 *
	 * @return void
	 *
	 * @throws DestructionRefusedException When the scope cannot be honoured or the record not written.
	 */
	private function recordDestruction(ObjectEntity $object, ?Schema $schema): void {
		$scope = $this->records->destruction->destroyScope(object: $object, schema: $schema);
		$this->records->destruction->recordDestruction(
			command: new RecordDestructionCommand(
				object: $object,
				scope: $scope,
				rule: self::DESTRUCTION_RULE,
				context: self::contextOf(object: $object)
			)
		);
	}//end recordDestruction()

	/**
	 * The context both records carry: the purge date that made the row due.
	 *
	 * @param ObjectEntity $object The row.
	 *
	 * @return array{purgeDate: mixed}
	 */
	private static function contextOf(ObjectEntity $object): array {
		return ['purgeDate' => ($object->getDeleted()['purgeDate'] ?? null)];
	}//end contextOf()

	/**
	 * The row's schema, or null when it no longer resolves.
	 *
	 * @param ObjectEntity $object The row.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($this->targets->schemas === null || empty($schemaId) === true) {
			return null;
		}

		try {
			return $this->targets->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Exception) {
			return null;
		}
	}//end schemaOf()
}//end class
