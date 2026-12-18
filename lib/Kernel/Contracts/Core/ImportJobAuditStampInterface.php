<?php

/**
 * ImportJobAuditStampInterface: one role of AuditRecorderInterface.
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

/**
 * Stamp the audit rows an import causes with its job id, and count and list them afterwards.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface}, which extends it.
 */
interface ImportJobAuditStampInterface {

	/**
	 * Stamp every audit row written from now on with an import job, or stop stamping (null).
	 *
	 * @param string|null $importJobId The import job uuid, or null to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	public function setRequestImportJobId(?string $importJobId): void;

	/**
	 * The import job audit rows are stamped with now, or null when no import is in flight.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	public function getRequestImportJobId(): ?string;

	/**
	 * How many audit rows carry an import job, for one action or (null) every action.
	 *
	 * @param string      $importJobId The import job uuid.
	 * @param string|null $action      The action, or null for every action.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	public function countByImportJobId(string $importJobId, ?string $action='create'): int;

	/**
	 * The object uuid of every audit entry an import job tagged, for one action.
	 *
	 * @param string      $importJobId The import job uuid.
	 * @param string|null $action      The action ('create' by default), or null for every action.
	 *
	 * @return list<string|null> One object uuid per entry, in entry order (null where the entry has none).
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function objectUuidsOfImportJob(string $importJobId, ?string $action='create'): array;

	/**
	 * The distinct uuids of the objects an import job created, oldest first.
	 *
	 * @param string $importJobId The import job uuid.
	 *
	 * @return array<int, string> The object uuids.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function objectUuidsByImportJobId(string $importJobId): array;
}//end interface
