<?php

/**
 * WatcherMapperInterface: the public surface of WatcherMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Db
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

namespace OCA\OpenRegister\Notifications\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\FollowTableInterface;

/**
 * Every public method of WatcherMapper, as the union of its roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface WatcherMapperInterface extends WatcherLookupInterface, WatcherCountsInterface, WatcherWritesInterface {

	/**
	 * The follow table, named once for the query lenses that join on it.
	 *
	 * The object query's personal lens (Core) owns the name.
	 *
	 * @var string
	 */
	public const TABLE = FollowTableInterface::TABLE;
}//end interface
