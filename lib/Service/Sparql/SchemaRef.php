<?php

/**
 * OpenRegister SchemaRef
 *
 * A schema in a register, by slug or uuid.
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
 * A schema in a register, named by slug or uuid: the table a row lives in.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */
final class SchemaRef {

	/**
	 * Name a schema in a register.
	 *
	 * @param string $register The register slug or uuid.
	 * @param string $schema   The schema slug or uuid.
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
	) {
	}//end __construct()
}//end class
