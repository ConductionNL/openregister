<?php

/**
 * JobRunWriterInterface: Stores job runs and renames the job class they were recorded under.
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

use OCP\AppFramework\Db\Entity;

/**
 * Stores job runs and renames the job class they were recorded under.
 *
 * One role of JobRunMapperInterface: a caller that needs only this role types against it.
 */
interface JobRunWriterInterface {
	/**
	 * Inherited from QBMapper::insert().
	 *
	 * @param JobRun $entity The entity.
	 *
	 * @return JobRun
	 *
	 * @spec exclude Inherited persistence primitive; no behaviour of its own.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Inherited from QBMapper::update().
	 *
	 * @param JobRun $entity The entity.
	 *
	 * @return JobRun
	 *
	 * @spec exclude Inherited persistence primitive; no behaviour of its own.
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Point the run history of a moved job at its new class name.
	 *
	 * @param string $from The class name the runs were recorded under.
	 * @param string $to   The class name the job now has.
	 *
	 * @return int How many rows were updated.
	 *
	 * @spec exclude Upgrade plumbing for moved job classes; the run log itself is unchanged.
	 */
	public function renameJobClass(string $from, string $to): int;
}//end interface
