<?php

/**
 * Core port: the register/schema tables objects are stored in.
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
 * What a caller outside Core needs of the object tables (core.md section 3.2), as the union of three roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use.
 *
 * Implemented by Db/MagicMapper through Db/MagicMapperInterface, which extends
 * this port and so carries TABLE_PREFIX from here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectTablesInterface extends
	ObjectTableLifecycleInterface, ObjectTableCatalogueInterface, ObjectTableColumnsInterface
{

	/**
	 * The prefix of every object table name, before the register and schema ids.
	 */
	public const TABLE_PREFIX = 'openregister_table_';
}//end interface
