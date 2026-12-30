<?php

/**
 * ExportRunMapperInterface: what the export and example-set services use of ExportRunMapper.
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

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;

/**
 * The methods of ExportRunMapper that its callers use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to ExportRunMapper. Guarded by F05DbMapperInterfaceBindingsTest.
 */
interface ExportRunMapperInterface {

	/**
	 * Find one run by its uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ExportRun The run.
	 *
	 * @throws DoesNotExistException When no such run exists.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function findByUuid(string $uuid): ExportRun;

	/**
	 * The runs one actor sees in the area, newest first, for one listing.
	 *
	 * @param string|null $actor The actor, or null for every actor (admin).
	 * @param ListQuery   $query The page and the filters.
	 *
	 * @return ExportRun[] The runs.
	 *
	 * @psalm-return list<ExportRun>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function listForActor(?string $actor, ListQuery $query): array;

	/**
	 * The runs whose files are due to be swept.
	 *
	 * @param DateTime $now   The moment to compare against.
	 * @param int      $limit How many to take in one sweep.
	 *
	 * @return ExportRun[] The runs whose files are due.
	 *
	 * @psalm-return list<ExportRun>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function findDueForSweep(DateTime $now, int $limit=100): array;

	/**
	 * The newest available run on one file.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return ExportRun|null The run, or null.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-produced-export-is-recorded-as-a-run
	 */
	public function findOpenForFile(int $fileId): ?ExportRun;

	/**
	 * Insert one row.
	 *
	 * @param Entity $entity The row to insert.
	 *
	 * @return ExportRun The inserted row, with its id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update one row.
	 *
	 * @param Entity $entity The row to update.
	 *
	 * @return ExportRun The updated row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete one row.
	 *
	 * @param Entity $entity The row to delete.
	 *
	 * @return ExportRun The deleted row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function delete(Entity $entity): Entity;
}//end interface
