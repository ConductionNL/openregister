<?php

/**
 * Builds the schema population runs bundle from the container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use Psr\Container\ContainerInterface;

/**
 * Wires the run ledger's three mappers and the container into a SchemaPopulationRuns.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaPopulationRunsFactory {

	/**
	 * Bundle the run ledger and the population source from the container.
	 *
	 * @param ContainerInterface $container The container that holds the ledger and resolves the object service on first use.
	 *
	 * @return SchemaPopulationRuns The bundle.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function build(ContainerInterface $container): SchemaPopulationRuns {
		return new SchemaPopulationRuns(
			runMapper: $container->get(SchemaRunMapperInterface::class),
			runEntryMapper: $container->get(SchemaRunEntryMapperInterface::class),
			schemaMapper: $container->get(SchemaMapperInterface::class),
			objectSource: $container
		);
	}//end build()
}//end class
