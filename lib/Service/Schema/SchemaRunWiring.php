<?php

/**
 * Constructor wiring of the schema diff, versioning, revalidation and migration services.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the schema run services of Core with their named constructor arguments.
 *
 * An argument is a container id, the CONTAINER marker, or a dependency bundle:
 * a list of the bundle class and its own named arguments. Arguments are
 * resolved in the listed order.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md
 */
final class SchemaRunWiring {

	/**
	 * Argument marker: pass the container itself.
	 */
	public const CONTAINER = '@container';

	/**
	 * The population-run bundle every schema run service takes.
	 *
	 * @var array{0: class-string, 1: array<string, string>}
	 */
	private const SCHEMA_POPULATION_RUNS = [
		SchemaPopulationRuns::class,
		[
			'runMapper'      => \OCA\OpenRegister\Db\SchemaRunMapperInterface::class,
			'runEntryMapper' => \OCA\OpenRegister\Db\SchemaRunEntryMapperInterface::class,
			'schemaMapper'   => \OCA\OpenRegister\Db\SchemaMapperInterface::class,
			'objectSource'   => self::CONTAINER,
		],
	];

	/**
	 * Named constructor arguments per service class.
	 *
	 * @var array<class-string, array<string, string|array{0: class-string, 1: array<string, string>}>>
	 */
	public const FACTORIES = [
		SchemaDiffService::class         => [],
		SchemaMigrationPlanner::class    => [],
		SchemaVersioningService::class   => [
			'changelog' => \OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface::class,
			'runs'      => self::SCHEMA_POPULATION_RUNS,
		],
		SchemaRevalidationService::class => [
			'runs'           => self::SCHEMA_POPULATION_RUNS,
			'validateObject' => \OCA\OpenRegister\Service\Object\ValidateObject::class,
		],
		SchemaMigrationService::class    => [
			'planner' => SchemaMigrationPlanner::class,
			'runs'    => self::SCHEMA_POPULATION_RUNS,
		],
	];

	/**
	 * Register every service of FACTORIES so it is built lazily from the container.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		foreach (array_keys(self::FACTORIES) as $class) {
			$context->registerService(
				$class,
				static function (ContainerInterface $container) use ($class) {
					return self::build(container: $container, class: $class);
				}
			);
		}
	}//end register()

	/**
	 * Build one service from its table entry.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param string             $class     A key of FACTORIES.
	 *
	 * @return object The constructed service.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md
	 */
	public static function build(ContainerInterface $container, string $class): object {
		return new $class(...self::arguments(container: $container, sources: self::FACTORIES[$class]));
	}//end build()

	/**
	 * Resolve a list of named constructor arguments, in the listed order.
	 *
	 * @param ContainerInterface                                                      $container The app container.
	 * @param array<string, string|array{0: class-string, 1: array<string, string>}> $sources   Argument name to source.
	 *
	 * @return array<string, mixed> Argument name to value.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md
	 */
	private static function arguments(ContainerInterface $container, array $sources): array {
		$arguments = [];
		foreach ($sources as $name => $source) {
			$arguments[$name] = $container;
			if (is_array($source) === true) {
				$arguments[$name] = new $source[0](...self::arguments(container: $container, sources: $source[1]));
			} else if ($source !== self::CONTAINER) {
				$arguments[$name] = $container->get($source);
			}
		}

		return $arguments;
	}//end arguments()
}//end class
