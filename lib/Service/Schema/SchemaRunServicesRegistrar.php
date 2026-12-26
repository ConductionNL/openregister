<?php

/**
 * OpenRegister SchemaRunServicesRegistrar
 *
 * Registers Core's schema run services (diff, migration planning, versioning,
 * revalidation and migration) with the explicit arguments they need.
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
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * The schema run services are Core's own, so Core registers them; the
 * integrations' factory table used to, which gave Integrations module edges
 * into Core's schema run mappers and validator.
 */
final class SchemaRunServicesRegistrar {
	/**
	 * Register the five schema run services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(SchemaDiffService::class, static fn (): SchemaDiffService => new SchemaDiffService());
		$context->registerService(SchemaMigrationPlanner::class, static fn (): SchemaMigrationPlanner => new SchemaMigrationPlanner());
		$context->registerService(SchemaVersioningService::class, self::versioning(...));
		$context->registerService(SchemaRevalidationService::class, self::revalidation(...));
		$context->registerService(SchemaMigrationService::class, self::migration(...));
	}//end register()

	/**
	 * The population-run bundle every schema run service takes.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SchemaPopulationRuns
	 */
	private static function runs(ContainerInterface $container): SchemaPopulationRuns {
		return new SchemaPopulationRuns(
			runMapper: $container->get(SchemaRunMapperInterface::class),
			runEntryMapper: $container->get(SchemaRunEntryMapperInterface::class),
			schemaMapper: $container->get(SchemaMapperInterface::class),
			objectSource: $container,
		);
	}//end runs()

	/**
	 * Build the versioning service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SchemaVersioningService
	 */
	private static function versioning(ContainerInterface $container): SchemaVersioningService {
		return new SchemaVersioningService(
			changelog: $container->get(SchemaChangelogRecorderInterface::class),
			runs: self::runs(container: $container),
		);
	}//end versioning()

	/**
	 * Build the revalidation service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SchemaRevalidationService
	 */
	private static function revalidation(ContainerInterface $container): SchemaRevalidationService {
		return new SchemaRevalidationService(
			runs: self::runs(container: $container),
			validateObject: $container->get(ValidateObject::class),
		);
	}//end revalidation()

	/**
	 * Build the migration service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SchemaMigrationService
	 */
	private static function migration(ContainerInterface $container): SchemaMigrationService {
		return new SchemaMigrationService(
			planner: $container->get(SchemaMigrationPlanner::class),
			runs: self::runs(container: $container),
		);
	}//end migration()
}//end class
