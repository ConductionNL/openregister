<?php

/**
 * ImportedHistoryWriterInterface: the audit rows a historic import brings in, and their rollback.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Write the past changes a historic import carries into the audit trail, and take them out again on rollback.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */
interface ImportedHistoryWriterInterface {

	/**
	 * Write one imported history entry of an object as an audit row of the current import job.
	 *
	 * The row names the entry's own author and changes, `occurredAt` is the original moment,
	 * `cause` is `import` and `importJobId` the import in flight; `created` stays the write moment.
	 *
	 * @param ObjectEntity $object The imported object.
	 * @param array{action: string, user: string|null, userName: string|null, changed: array<mixed>, occurredAt: \DateTime} $entry The checked entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	public function recordImportedHistory(ObjectEntity $object, array $entry): void;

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
