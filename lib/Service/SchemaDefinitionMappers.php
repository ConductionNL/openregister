<?php

/**
 * The register and schema mappers a schema-wide delete goes through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The register and schema mappers a schema-wide delete goes through.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final readonly class SchemaDefinitionMappers {
	/**
	 * Bundle the collaborators.
	 *
	 * @param RegisterMapperInterface $registerMapper Register mapper.
	 * @param SchemaMapperInterface   $schemaMapper   Schema mapper.
	 */
	public function __construct(
		public RegisterMapperInterface $registerMapper,
		public SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()
}//end class
