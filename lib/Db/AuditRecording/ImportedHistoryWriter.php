<?php
/**
 * OpenRegister ImportedHistoryWriter
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\AuditRecording
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditRecording;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ImportedHistoryWriterInterface;

/**
 * Answers Core's ImportedHistoryWriterInterface over the audit trail mapper; the written row is dropped.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */
final class ImportedHistoryWriter implements ImportedHistoryWriterInterface {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $mapper The audit trail mapper.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Write one imported history entry of an object as an audit row of the current import job.
	 *
	 * @param ObjectEntity $object The imported object.
	 * @param array{action: string, user: string|null, userName: string|null, changed: array<mixed>, occurredAt: \DateTime} $entry The checked entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	#[\Override]
	public function recordImportedHistory(ObjectEntity $object, array $entry): void {
		$this->mapper->recordImportedHistory(object: $object, entry: $entry);
	}//end recordImportedHistory()

	/**
	 * Tombstone the imported history rows an import job wrote.
	 *
	 * @param string $importJobId The import job uuid.
	 *
	 * @return int The number of rows tombstoned.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	#[\Override]
	public function tombstoneImportedHistory(string $importJobId): int {
		return $this->mapper->tombstoneImportedHistory(importJobId: $importJobId);
	}//end tombstoneImportedHistory()
}//end class
