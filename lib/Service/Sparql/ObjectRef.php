<?php

/**
 * OpenRegister ObjectRef
 *
 * One object: its schema in a register and its uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql;

/**
 * One object, named by its schema in a register and its uuid.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */
final class ObjectRef {

	/**
	 * Name an object.
	 *
	 * @param SchemaRef $table The register and schema of the object.
	 * @param string    $uuid  The object uuid.
	 */
	public function __construct(
		public readonly SchemaRef $table,
		public readonly string $uuid,
	) {
	}//end __construct()
}//end class
