<?php

/**
 * OpenRegister ActionDateFollower
 *
 * Moves a record's archiefactiedatum to what its current source date gives,
 * and clears it, with an audit entry, when the source date is gone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Service\RetentionClock;
use Psr\Log\LoggerInterface;

/**
 * Keeps a nominated record's archiefactiedatum in step with its source date.
 */
class ActionDateFollower {

	/**
	 * The audit action recorded when a destruction date is removed.
	 *
	 * @var string
	 */
	public const AUDIT_DATE_REMOVED = 'archival.destruction_date_removed';

	/**
	 * Constructor.
	 *
	 * @param ArchiveActionDateCalculator $calculator  Calculates the archiefactiedatum
	 * @param ObjectAuditRecorderInterface $auditMapper Records a removed date
	 * @param LoggerInterface             $logger      Logger
	 */
	public function __construct(
		private readonly ArchiveActionDateCalculator $calculator,
		private readonly ObjectAuditRecorderInterface $auditMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Recalculate a nominated record's archiefactiedatum from its source date.
	 *
	 * A record already transferred or destroyed, or one without a retention
	 * period, is left alone.
	 *
	 * @param ObjectEntity $object The nominated record
	 * @param Schema       $schema Its schema
	 *
	 * @return bool True when the archiefactiedatum changed
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function follow(ObjectEntity $object, Schema $schema): bool {
		$retentionPeriod = self::followablePeriod(retention: ($object->getRetention() ?? []));
		if ($retentionPeriod === null) {
			return false;
		}

		$newDate = $this->calculator->calculate(
			clock: new RetentionClock(object: $object, schema: $schema, retentionPeriod: $retentionPeriod)
		);
		return $this->applyRecalculatedDate(object: $object, newDate: $newDate);
	}//end follow()

	/**
	 * The retention period to follow, or null for a record already transferred
	 * or destroyed, or one without a retention period.
	 *
	 * @param array<string, mixed> $retention The record's retention block
	 *
	 * @return string|null The period
	 */
	private static function followablePeriod(array $retention): ?string {
		if (in_array(($retention['archiefstatus'] ?? ''), RecordState::IMMUTABLE_ALIASES, true) === true) {
			return null;
		}

		$retentionPeriod = ($retention['bewaartermijn'] ?? null);
		if (is_string($retentionPeriod) === false || $retentionPeriod === '') {
			return null;
		}

		return $retentionPeriod;
	}//end followablePeriod()

	/**
	 * Bring the stored archiefactiedatum in line with the recalculated one.
	 *
	 * @param ObjectEntity $object  The record
	 * @param string|null  $newDate The recalculated date, null when it can no longer be calculated
	 *
	 * @return bool True when the archiefactiedatum changed
	 */
	private function applyRecalculatedDate(ObjectEntity $object, ?string $newDate): bool {
		$retention = ($object->getRetention() ?? []);
		if ($newDate === ($retention['archiefactiedatum'] ?? null)) {
			return false;
		}

		if ($newDate === null) {
			$this->clear(object: $object, retention: $retention);
			return true;
		}

		$this->storeRecalculatedDate(object: $object, newDate: $newDate);
		return true;
	}//end applyRecalculatedDate()

	/**
	 * Store a recalculated archiefactiedatum and log the change.
	 *
	 * @param ObjectEntity $object  The record
	 * @param string       $newDate The recalculated date
	 *
	 * @return void
	 */
	private function storeRecalculatedDate(ObjectEntity $object, string $newDate): void {
		$retention = ($object->getRetention() ?? []);
		$oldDate = ($retention['archiefactiedatum'] ?? null);
		$retention['archiefactiedatum'] = $newDate;
		$object->setRetention($retention);
		$this->logger->info(
			sprintf('[ActionDateFollower] Recalculated archiefactiedatum for object %s: %s -> %s', $object->getUuid(), $oldDate, $newDate)
		);
	}//end storeRecalculatedDate()

	/**
	 * Remove the archiefactiedatum and say so in the audit trail.
	 *
	 * @param ObjectEntity         $object    The record
	 * @param array<string, mixed> $retention Its retention block, still carrying the date being removed
	 *
	 * @return void
	 */
	private function clear(ObjectEntity $object, array $retention): void {
		$oldDate = (string)($retention['archiefactiedatum'] ?? null);
		unset($retention['archiefactiedatum']);
		$object->setRetention($retention);

		$this->auditRemoval(object: $object, oldDate: $oldDate);
		$this->logger->info(
			sprintf('[ActionDateFollower] Cleared archiefactiedatum for object %s (was %s)', $object->getUuid(), $oldDate)
		);
	}//end clear()

	/**
	 * Record in the audit trail that the destruction date was removed.
	 *
	 * @param ObjectEntity $object  The object whose date was cleared.
	 * @param string       $oldDate The date it held.
	 *
	 * @return void
	 */
	private function auditRemoval(ObjectEntity $object, string $oldDate): void {
		$this->auditMapper->writeObjectEvent(
			entry: new ObjectAuditEntry(
				object: $object,
				action: self::AUDIT_DATE_REMOVED,
				context: [
					'archiefactiedatum' => ['old' => $oldDate, 'new' => null],
					'reason' => 'The source date of the destruction date was cleared.',
				]
			)
		);
	}//end auditRemoval()
}//end class
