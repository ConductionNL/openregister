<?php

/**
 * The container registrations of the schema run services: versioning, revalidation and migration.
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

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Core registers its own schema run services. They used to sit in the Integrations factory
 * table (BuiltinIntegrationServices), which made Integrations name five Core classes.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
final class SchemaServiceRegistrar {

	/**
	 * Register the schema diff, migration planner, versioning, revalidation and migration services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(SchemaDiffService::class, static fn (): SchemaDiffService => new SchemaDiffService());
		$context->registerService(SchemaMigrationPlanner::class, static fn (): SchemaMigrationPlanner => new SchemaMigrationPlanner());
		self::registerVersioning(context: $context);
		self::registerRevalidation(context: $context);
		self::registerMigration(context: $context);
	}//end register()

	/**
	 * Register the schema versioning service, with its changelog recorder and population runs.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
	 */
	private static function registerVersioning(IRegistrationContext $context): void {
		$context->registerService(
			SchemaVersioningService::class,
			static fn (ContainerInterface $c): SchemaVersioningService => new SchemaVersioningService(
				changelog: $c->get(SchemaChangelogRecorderInterface::class),
				runs: self::populationRuns(container: $c)
			)
		);
	}//end registerVersioning()

	/**
	 * Register the schema revalidation service, with its population runs and object validator.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
	 */
	private static function registerRevalidation(IRegistrationContext $context): void {
		$context->registerService(
			SchemaRevalidationService::class,
			static fn (ContainerInterface $c): SchemaRevalidationService => new SchemaRevalidationService(
				runs: self::populationRuns(container: $c),
				validateObject: $c->get(ValidateObject::class)
			)
		);
	}//end registerRevalidation()

	/**
	 * Register the schema migration service, with its planner and population runs.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
	 */
	private static function registerMigration(IRegistrationContext $context): void {
		$context->registerService(
			SchemaMigrationService::class,
			static fn (ContainerInterface $c): SchemaMigrationService => new SchemaMigrationService(
				planner: $c->get(SchemaMigrationPlanner::class),
				runs: self::populationRuns(container: $c)
			)
		);
	}//end registerMigration()

	/**
	 * The population-run bundle every schema run service takes; the object source resolves lazily from the container.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SchemaPopulationRuns
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
	 */
	private static function populationRuns(ContainerInterface $container): SchemaPopulationRuns {
		return (new SchemaPopulationRunsFactory())->build(container: $container);
	}//end populationRuns()
}//end class
