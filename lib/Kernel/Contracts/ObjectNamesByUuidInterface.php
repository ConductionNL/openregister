<?php
/**
 * ObjectNamesByUuidInterface: the stored names of many objects, in one read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The stored names of objects by uuid, read in one pass across the object tables.
 *
 * Core keeps the objects; an area that names objects in bulk (the audit report)
 * asks here instead of one find per object. No RBAC or tenant filter: the caller
 * has already decided what it may show. Soft-deleted and missing objects are nameless.
 *
 * @spec openspec/changes/archive/2026-12-11-audit-report-names-in-one-read/tasks.md
 */
interface ObjectNamesByUuidInterface {

	/**
	 * The name of every given object.
	 *
	 * @param list<string> $uuids The object uuids.
	 *
	 * @return array<string, string> Name by uuid, every given uuid present; '' for a deleted, missing or unnamed object.
	 *
	 * @throws \Throwable When the read fails.
	 *
	 * @spec openspec/changes/archive/2026-12-11-audit-report-names-in-one-read/tasks.md
	 */
	public function namesByUuid(array $uuids): array;
}//end interface
