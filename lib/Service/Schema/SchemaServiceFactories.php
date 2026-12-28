<?php

/**
 * SchemaServiceFactories: Core builds its own schema run services.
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
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * The container factories of the schema diff, migration, versioning and revalidation services.
 *
 * These services are Core's. Their factories used to sit in the Integrations
 * area's builtin service table, which made Core's schema services exposed to
 * Integrations. Core's ServiceRegistrar registers them here instead.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
final class SchemaServiceFactories {

	/**
	 * A source that stands for the container itself.
	 */
	public const CONTAINER = '@container';

	/**
	 * The population-run bundle every schema run service takes.
	 *
	 * @var array{0: class-string, 1: array<string, string>}
	 */
	private const POPULATION_RUNS = [
		SchemaPopulationRuns::class,
		[
			'runMapper'      => SchemaRunMapperInterface::class,
			'runEntryMapper' => SchemaRunEntryMapperInterface::class,
			'schemaMapper'   => SchemaMapperInterface::class,
			'objectSource'   => self::CONTAINER,
		],
	];

	/**
	 * Named constructor arguments per service class, in registration order.
	 *
	 * @var array<class-string, array<string, string|array{0: class-string, 1: array<string, string>}>>
	 */
	public const FACTORIES = [
		SchemaDiffService::class         => [],
		SchemaMigrationPlanner::class    => [],
		SchemaVersioningService::class   => [
			'changelog' => SchemaChangelogRecorderInterface::class,
			'runs'      => self::POPULATION_RUNS,
		],
		SchemaRevalidationService::class => [
			'runs'           => self::POPULATION_RUNS,
			'validateObject' => ValidateObject::class,
		],
		SchemaMigrationService::class    => [
			'planner' => SchemaMigrationPlanner::class,
			'runs'    => self::POPULATION_RUNS,
		],
	];

	/**
	 * Register every schema service so it resolves lazily from the container.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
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
	 * @param class-string       $class     A key of FACTORIES.
	 *
	 * @return object
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function build(ContainerInterface $container, string $class): object {
		return new $class(...self::arguments(container: $container, sources: self::FACTORIES[$class]));
	}//end build()

	/**
	 * Resolve named constructor arguments from their sources.
	 *
	 * @param ContainerInterface                                         $container The app container.
	 * @param array<string, string|array{0: class-string, 1: array<string, string>}> $sources   The sources by argument name.
	 *
	 * @return array<string, mixed>
	 */
	private static function arguments(ContainerInterface $container, array $sources): array {
		$arguments = [];
		foreach ($sources as $name => $source) {
			$arguments[$name] = self::resolve(container: $container, source: $source);
		}

		return $arguments;
	}//end arguments()

	/**
	 * Resolve one source: a nested bundle, the container itself, or a container entry.
	 *
	 * @param ContainerInterface                                $container The app container.
	 * @param string|array{0: class-string, 1: array<string, string>} $source    The source.
	 *
	 * @return mixed
	 */
	private static function resolve(ContainerInterface $container, string|array $source): mixed {
		if (is_array($source) === true) {
			return new $source[0](...self::arguments(container: $container, sources: $source[1]));
		}

		if ($source === self::CONTAINER) {
			return $container;
		}

		return $container->get($source);
	}//end resolve()
}//end class
