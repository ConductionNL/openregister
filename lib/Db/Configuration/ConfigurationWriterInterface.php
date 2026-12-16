<?php

/**
 * ConfigurationWriterInterface: one role of ConfigurationMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Db\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCP\AppFramework\Db\Entity;

/**
 * Insert, update and delete configuration rows, as entities or from arrays.
 *
 * A role of {@see \OCA\OpenRegister\Db\ConfigurationMapperInterface}, which extends it.
 */
interface ConfigurationWriterInterface {

	/**
	 * Insert a new configuration.
	 *
	 * @param Entity $entity Configuration entity to insert.
	 *
	 * @return Configuration The inserted configuration.
	 */
	public function insert(Entity $entity): Configuration;

	/**
	 * Update a configuration.
	 *
	 * @param Entity $entity Configuration entity to update.
	 *
	 * @return Configuration The updated configuration.
	 */
	public function update(Entity $entity): Configuration;

	/**
	 * Delete a configuration.
	 *
	 * @param Entity $entity Configuration entity to delete.
	 *
	 * @return Configuration The deleted configuration.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Create a configuration from an array.
	 *
	 * @param array $data The configuration data.
	 *
	 * @return Configuration The created configuration.
	 */
	public function createFromArray(array $data): Configuration;

	/**
	 * Update a configuration from an array.
	 *
	 * @param integer $id   The configuration ID.
	 * @param array   $data The configuration data.
	 *
	 * @return Configuration The updated configuration.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the configuration is not found.
	 */
	public function updateFromArray(int $id, array $data): Configuration;
}//end interface
