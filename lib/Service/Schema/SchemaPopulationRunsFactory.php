<?php

/**
 * SchemaPopulationRunsFactory: builds the population-run bundle the schema run services share.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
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

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use Psr\Container\ContainerInterface;

/**
 * Builds a SchemaPopulationRuns from the container: the run mappers, the schema mapper and the object source.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaPopulationRunsFactory {

	/**
	 * The population-run bundle every schema run service takes.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SchemaPopulationRuns The run mappers, the schema mapper and the object source.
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
