<?php

/**
 * TaskSourceReaderInterface: the Nextcloud tasks linked to register objects, as report rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Reads the tasks (CalDAV VTODO items) linked to objects of one register and schema, from the
 * calendars the current user can read. The report engine counts these rows without knowing the
 * CalDAV backend.
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */
interface TaskSourceReaderInterface {

	/**
	 * Whether this Nextcloud has a task store to read.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
	 */
	public function isAvailable(): bool;

	/**
	 * The caller's readable tasks linked to objects of the register and schema.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param int    $limit    The most rows to return.
	 *
	 * @return list<array{object: string, status: string, summary: string, due: string, completed: string, created: string}>
	 *
	 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
	 */
	public function rows(string $register, string $schema, int $limit): array;
}//end interface
