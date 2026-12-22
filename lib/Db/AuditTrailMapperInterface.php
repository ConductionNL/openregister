<?php

/**
 * AuditTrailMapperInterface: the public surface of AuditTrailMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditTrailResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface;

/**
 * Every public method of AuditTrailMapper. Callers depend on this interface, not on the class,
 * or better on the thinnest role below that covers their use.
 *
 * It extends the Core ports through which Core records an action on one object and reads the
 * audit history, and the read and write roles in Kernel\Contracts\Core\Audit, so the mapper
 * bound to this interface answers all of them. Its constants live on those roles and resolve here too.
 */
interface AuditTrailMapperInterface extends
	ObjectAuditRecorderInterface, AuditHistoryInterface, ToolCallAuditInterface, AuditRowInsertInterface,
	RetainedAuditRowInterface, AuditTrailResaveInterface, AuditReaderInterface, AuditWriterInterface
{

	/**
	 * Write one imported history entry of an object as an audit row of the current import job.
	 *
	 * The row names the entry's own author and changes, `occurredAt` is the original moment,
	 * `cause` is `import` and `importJobId` the import in flight; `created` stays the write moment.
	 *
	 * @param ObjectEntity $object The imported object.
	 * @param array{action: string, user: string|null, userName: string|null, changed: array<mixed>, occurredAt: \DateTime} $entry The checked entry.
	 *
	 * @return AuditTrail The written row.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	public function recordImportedHistory(ObjectEntity $object, array $entry): AuditTrail;

	/**
	 * Tombstone the imported history rows an import job wrote, proven by the tombstone ledger.
	 *
	 * @param string $importJobId The import job uuid.
	 *
	 * @return int The number of rows tombstoned.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	public function tombstoneImportedHistory(string $importJobId): int;
}//end interface
