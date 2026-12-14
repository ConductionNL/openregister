<?php

/**
 * The schema and register mappers a schema change notice reads through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Bundles the mappers that load the changed schema and the registers that hold it.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaNoticeLookup {

	/**
	 * Bundle the mappers.
	 *
	 * @param SchemaMapperInterface   $schemas   Loads the schema a changelog entry names.
	 * @param RegisterMapperInterface $registers The registers that hold a schema.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemas,
		public readonly RegisterMapperInterface $registers,
	) {
	}//end __construct()
}//end class
