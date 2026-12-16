<?php

/**
 * SchemaTeardownInterface: what the schema delete endpoint, the prune command and the object service ask of SchemaDeletionService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Tearing down a schema, emptying its tables, and counting what a teardown would remove or refuse.
 *
 * Only the methods SchemasController, the prune-retired command and ObjectService's
 * whole-table deletes call. Compliance answers, through SchemaDeletionService.
 *
 * The port is the union of two roles, the schema cascade and the table deletes, and keeps the
 * two constants. Callers depend on this port or on the thinnest role that covers their use.
 */
interface SchemaTeardownInterface extends
	SchemaCascadeInterface, SchemaTableDeletionInterface
{

	/**
	 * Trigger context for objects removed by a bulk delete of one schema's objects.
	 *
	 * @var string
	 */
	public const TRIGGER_BULK_DELETE = 'bulk_schema_delete';

	/**
	 * Audit action recorded once for a teardown an operator forced.
	 *
	 * @var string
	 */
	public const ACTION_FORCED_TEARDOWN = 'schema.teardown_forced';
}//end interface
