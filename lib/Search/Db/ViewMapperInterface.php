<?php

/**
 * ViewMapperInterface: the public surface of ViewMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Db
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

namespace OCA\OpenRegister\Search\Db;

/**
 * Every public method of ViewMapper, as the union of its roles.
 *
 * Its find() is also Core's ViewFinderInterface (through ViewLookupInterface), so Core reads a
 * view without naming Search.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface ViewMapperInterface extends
	ViewLookupInterface, ViewAlertsInterface, ViewWritesInterface
{
}//end interface
