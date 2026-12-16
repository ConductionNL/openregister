<?php

/**
 * MagicQueryAccessInterface: Hands out a query builder and the database's packet size limit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Hands out a query builder and the database's packet size limit.
 *
 * One role of MagicTableMaintenanceInterface: a caller that needs only this role types against it.
 */
interface MagicQueryAccessInterface {
	/**
	 * Get query builder instance.
	 *
	 * @return IQueryBuilder Query builder instance
	 */
	public function getQueryBuilder(): IQueryBuilder;

	/**
	 * Get max allowed packet size.
	 *
	 * @return int Max packet size
	 */
	public function getMaxAllowedPacketSize(): int;
}//end interface
