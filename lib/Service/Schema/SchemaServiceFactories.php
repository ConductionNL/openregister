<?php

/**
 * Builds the schema services that need a population-run bundle.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the schema diff, planner, versioning, revalidation and migration services with the container.
 *
 * The schema area owns its own wiring, so no other area's wiring table names these classes.
 */
final class SchemaServiceFactories {

	/**
	 * Register each schema service as a lazy factory.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(SchemaDiffService::class, static fn (): SchemaDiffService => new SchemaDiffService());
		$context->registerService(SchemaMigrationPlanner::class, static fn (): SchemaMigrationPlanner => new SchemaMigrationPlanner());
		$context->registerService(
			SchemaVersioningService::class,
			static fn (ContainerInterface $container): SchemaVersioningService => new SchemaVersioningService(
				changelog: $container->get(SchemaChangelogRecorderInterface::class),
				runs: self::runs(container: $container)
			)
		);
		$context->registerService(
			SchemaRevalidationService::class,
			static fn (ContainerInterface $container): SchemaRevalidationService => new SchemaRevalidationService(
				runs: self::runs(container: $container),
				validateObject: $container->get(ObjectValidatorInterface::class)
			)
		);
		$context->registerService(
			SchemaMigrationService::class,
			static fn (ContainerInterface $container): SchemaMigrationService => new SchemaMigrationService(
				planner: $container->get(SchemaMigrationPlanner::class),
				runs: self::runs(container: $container)
			)
		);
	}//end register()

	/**
	 * The population-run bundle every schema run service takes.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SchemaPopulationRuns The run mappers, the schema mapper and the object source.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private static function runs(ContainerInterface $container): SchemaPopulationRuns {
		return new SchemaPopulationRuns(
			runMapper: $container->get(SchemaRunMapperInterface::class),
			runEntryMapper: $container->get(SchemaRunEntryMapperInterface::class),
			schemaMapper: $container->get(SchemaMapperInterface::class),
			objectSource: $container
		);
	}//end runs()
}//end class
