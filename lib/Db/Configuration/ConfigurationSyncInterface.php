<?php

/**
 * ConfigurationSyncInterface: one role of ConfigurationMapperInterface.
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
use OCA\OpenRegister\Db\ConfigurationSyncResult;

/**
 * The configurations that sync from their source, and recording one sync's result.
 *
 * A role of {@see \OCA\OpenRegister\Db\ConfigurationMapperInterface}, which extends it.
 */
interface ConfigurationSyncInterface {

	/**
	 * Find configurations that have sync enabled.
	 *
	 * @param integer $limit  Maximum number of results.
	 * @param integer $offset Offset for pagination.
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 */
	public function findBySyncEnabled(int $limit = 50, int $offset = 0): array;

	/**
	 * Update synchronization status for a configuration.
	 *
	 * @param integer                 $id     Configuration ID.
	 * @param ConfigurationSyncResult $result The sync status, its timestamp and the (unstored) message.
	 *
	 * @return Configuration The updated configuration.
	 */
	public function updateSyncStatus(int $id, ConfigurationSyncResult $result): Configuration;
}//end interface
