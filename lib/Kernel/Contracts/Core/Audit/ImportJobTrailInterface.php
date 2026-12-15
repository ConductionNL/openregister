<?php

/**
 * ImportJobTrailInterface: The audit rows stamped with one import job, and the request-scoped job id they carry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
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

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Db\AuditTrail;

/**
 * The audit rows stamped with one import job, and the request-scoped job id they carry.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface ImportJobTrailInterface
{

	/**
	 * Set the request-scoped import-job UUID stamped on all
	 * `createAuditTrail()` rows for the duration of an import. Pass
	 * `null` to clear (typically in the import's `finally` block).
	 *
	 * @param string|null $importJobId UUID v4 of the active import job, or null to clear.
	 *
	 * @return void
	 */
	public function setRequestImportJobId(?string $importJobId): void;

	/**
	 * Get the currently-active request-scoped import-job UUID. Returns
	 * null when no import is in flight.
	 *
	 * @return string|null
	 */
	public function getRequestImportJobId(): ?string;

	/**
	 * Find audit-trail entries tagged with the given import-job UUID.
	 *
	 * Used by `ImportService::softDeleteByImportJobId()` to identify
	 * the objects created during a specific import for rollback.
	 *
	 * @param string $importJobId UUID of the import job to look up.
	 * @param string|null $action Optional action filter (e.g. `'create'`); null returns all actions.
	 *
	 * @return AuditTrail[] Matching audit trail rows.
	 */
	public function findByImportJobId(string $importJobId, ?string $action = 'create'): array;

	/**
	 * Count the audit rows tagged with an import-job UUID.
	 *
	 * The cheap question behind "did this import create anything that can be
	 * removed by job": it reads the same rows softDeleteByImportJobId() reads,
	 * without loading their payloads.
	 *
	 * @param string      $importJobId UUID of the import job.
	 * @param string|null $action      Action filter (e.g. `'create'`); null counts every action.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	public function countByImportJobId(string $importJobId, ?string $action = 'create'): int;

	/**
	 * The UUIDs of the objects an import job created, oldest first.
	 *
	 * @param string $importJobId UUID of the import job.
	 *
	 * @return array<int, string> Distinct object UUIDs from the job's `create` rows.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-the-cli-purge-must-accept-an-import-job-instead-of-a-list-of-uuids
	 */
	public function objectUuidsByImportJobId(string $importJobId): array;

}//end interface
