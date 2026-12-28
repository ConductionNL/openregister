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
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;

/**
 * The purge of one expired row, in the order `deleted#destroy` uses: ask the
 * destruction refusals (destroy right, retention clocks, legal hold), carry
 * out the declared scope, write the destruction record, write the
 * `system.purge` audit row, and only then delete the row. A crash after the
 * records leaves an over-recorded purge, never an unrecorded one.
 *
 * A refused row stays where it is and is reported; the purge never skips it
 * silently.
 *
 * A row whose register or schema no longer resolves cannot be deleted (the
 * mapper needs both to find its table), so it is refused before any record
 * is written: otherwise every run would record it as purged again and fail
 * on the delete. A delete that still fails is reported for that row, and the
 * sweep moves on to the rows after it.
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
	 * @param ObjectDestructionInterface $destruction The refusals, the scope and the destruction record.
	 * @param ObjectAuditRecorderInterface $auditTrail Writes the system.purge row, hash-chained.
	 * @param MagicMapperInterface       $objects     Reads the deleted rows and deletes a purged one.
	 * @param SchemaMapperInterface|null $schemas     Resolves a row's schema for the refusals and the scope.
	 * @param RegisterMapperInterface|null $registers Checks that a row's register still resolves before it is purged.
	 */
	public function __construct(
		private readonly ObjectDestructionInterface $destruction,
		private readonly ObjectAuditRecorderInterface $auditTrail,
		private readonly MagicMapperInterface $objects,
		private readonly ?SchemaMapperInterface $schemas = null,
		private readonly ?RegisterMapperInterface $registers = null,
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
	 * @param Schema|null       $schema Its schema, when it resolves.
	 * @param DateTimeImmutable $now    The moment of the sweep.
	 *
	 * @return string `purged`, `not-due`, or `refused: <reason>`.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function purge(ObjectEntity $object, ?Schema $schema, DateTimeImmutable $now): string {
		if ($this->isDue(object: $object, now: $now) === false) {
			return 'not-due';
		}

		$orphaned = $this->unresolvedContext(object: $object, schema: $schema);
		if ($orphaned !== null) {
			return 'refused: ' . $orphaned;
		}

		$refusal = $this->destruction->destructionRefusal(object: $object, schema: $schema);
		if ($refusal !== null) {
			return 'refused: ' . $refusal->getMessage();
		}

		try {
			$scope = $this->destruction->destroyScope(object: $object, schema: $schema);
			$this->destruction->recordDestruction(
				command: new RecordDestructionCommand(
					object: $object,
					scope: $scope,
					rule: self::DESTRUCTION_RULE,
					context: ['purgeDate' => ($object->getDeleted()['purgeDate'] ?? null)]
				)
			);
		} catch (DestructionRefusedException $e) {
			return 'refused: ' . $e->getMessage();
		}

		$this->auditTrail->writeObjectEvent(
			entry: new ObjectAuditEntry(object: $object, action: self::AUDIT_ACTION, context: ['purgeDate' => ($object->getDeleted()['purgeDate'] ?? null)])
		);
		$this->objects->delete($object);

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
		$report = ['purged' => 0, 'refused' => []];
		$offset = 0;
		do {
			$page = $this->objects->findDeletedPageAcrossAllMagicTables(
				limit: self::PAGE_SIZE,
				offset: $offset,
				_rbac: false,
				_multitenancy: false
			)['objects'];
			$full = (count($page) === self::PAGE_SIZE);
			foreach ($page as $object) {
				$outcome = $this->purgeOrReport(object: $object, now: $now);
				if ($outcome === 'purged') {
					$report['purged']++;
					continue;
				}

				$offset++;
				if ($outcome !== 'not-due') {
					$report['refused'][(string) $object->getUuid()] = substr($outcome, strlen('refused: '));
				}
			}
		} while ($full === true);

		return $report;
	}//end sweep()

	/**
	 * Purge one row of the sweep, turning a failure of that row into its refusal.
	 *
	 * One row the mapper cannot delete must not end the sweep: the rows after
	 * it are still purged in the same run.
	 *
	 * @param ObjectEntity      $object The soft-deleted row.
	 * @param DateTimeImmutable $now    The moment of the sweep.
	 *
	 * @return string What `purge()` answers, or `refused: <reason>` when it threw.
	 */
	private function purgeOrReport(ObjectEntity $object, DateTimeImmutable $now): string {
		try {
			return $this->purge(object: $object, schema: $this->schemaOf(object: $object), now: $now);
		} catch (Exception $e) {
			return 'refused: the purge failed: ' . $e->getMessage();
		}
	}//end purgeOrReport()

	/**
	 * Why a row cannot be deleted for want of its register or schema, or null when both resolve.
	 *
	 * Checked only with the mappers bound: the schema through the schema the
	 * sweep resolved, the register through the register mapper.
	 *
	 * @param ObjectEntity $object The row.
	 * @param Schema|null  $schema Its schema, when it resolved.
	 *
	 * @return string|null The reason, or null.
	 */
	private function unresolvedContext(ObjectEntity $object, ?Schema $schema): ?string {
		if ($this->schemas !== null && $schema === null) {
			return 'its schema ' . (string) $object->getSchema() . ' no longer resolves, so the row cannot be deleted';
		}

		if ($this->registers === null) {
			return null;
		}

		$registerId = $object->getRegister();
		$reason     = 'its register ' . (string) $registerId . ' no longer resolves, so the row cannot be deleted';
		if ($registerId === null || $registerId === '') {
			return $reason;
		}

		try {
			$this->registers->find(id: (int) $registerId, _rbac: false, _multitenancy: false);
		} catch (Exception) {
			return $reason;
		}

		return null;
	}//end unresolvedContext()

	/**
	 * The row's schema, or null when it no longer resolves.
	 *
	 * @param ObjectEntity $object The row.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($this->schemas === null || $schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			return $this->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Exception) {
			return null;
		}
	}//end schemaOf()
}//end class
