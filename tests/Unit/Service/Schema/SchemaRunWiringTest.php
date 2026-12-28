<?php

/**
 * Unit tests for SchemaRunWiring.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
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

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCA\OpenRegister\Service\Schema\SchemaRunWiring;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

/**
 * The schema run services are wired by Core, not by the Integrations table.
 */
class SchemaRunWiringTest extends TestCase {

	/**
	 * The five schema run services, in table order.
	 */
	private const SERVICES = [
		SchemaDiffService::class,
		SchemaMigrationPlanner::class,
		SchemaVersioningService::class,
		SchemaRevalidationService::class,
		SchemaMigrationService::class,
	];

	public function testTheTableListsTheSchemaRunServices(): void {
		$this->assertSame(self::SERVICES, array_keys(SchemaRunWiring::FACTORIES));
	}

	public function testTheIntegrationsTableNoLongerWiresThem(): void {
		foreach (self::SERVICES as $class) {
			$this->assertArrayNotHasKey($class, BuiltinIntegrationServices::FACTORIES, $class);
		}
	}

	public function testRegisterRegistersEveryServiceWithAFactory(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$registered): void {
				$registered[$name] = $factory;
			}
		);

		SchemaRunWiring::register(context: $context);

		$this->assertSame(self::SERVICES, array_keys($registered));
		$this->assertInstanceOf(SchemaDiffService::class, $registered[SchemaDiffService::class]($this->container()));
	}

	public function testBuildResolvesTheArgumentsAndThePopulationRunBundle(): void {
		$container = $this->container();

		$versioning = SchemaRunWiring::build(container: $container, class: SchemaVersioningService::class);
		$migration  = SchemaRunWiring::build(container: $container, class: SchemaMigrationService::class);

		$this->assertInstanceOf(SchemaVersioningService::class, $versioning);
		$this->assertInstanceOf(SchemaMigrationService::class, $migration);

		$runs = $this->property(object: $versioning, name: 'runs');
		$this->assertInstanceOf(SchemaPopulationRuns::class, $runs);
		$this->assertSame($container->get(SchemaRunMapperInterface::class), $runs->runMapper);
		$this->assertSame($container->get(SchemaMapperInterface::class), $runs->schemaMapper);
		$this->assertSame($container, $this->property(object: $runs, name: 'objectSource'));
		$this->assertSame(
			$container->get(SchemaChangelogRecorderInterface::class),
			$this->property(object: $versioning, name: 'changelog')
		);
		$this->assertSame(
			$container->get(SchemaMigrationPlanner::class),
			$this->property(object: $migration, name: 'planner')
		);
	}

	public function testBuildConstructsTheRevalidationService(): void {
		$service = SchemaRunWiring::build(container: $this->container(), class: SchemaRevalidationService::class);

		$this->assertInstanceOf(SchemaRevalidationService::class, $service);
	}

	/**
	 * A container that answers a fixed object per id.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(): ContainerInterface {
		$services = [
			SchemaRunMapperInterface::class         => $this->createMock(SchemaRunMapperInterface::class),
			SchemaRunEntryMapperInterface::class    => $this->createMock(SchemaRunEntryMapperInterface::class),
			SchemaMapperInterface::class            => $this->createMock(SchemaMapperInterface::class),
			SchemaChangelogRecorderInterface::class => $this->createMock(SchemaChangelogRecorderInterface::class),
			ValidateObject::class                   => $this->createMock(ValidateObject::class),
			SchemaMigrationPlanner::class           => new SchemaMigrationPlanner(),
		];

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return $container;
	}

	/**
	 * Read a property of an object, whatever its visibility.
	 *
	 * @param object $object The object.
	 * @param string $name   The property.
	 *
	 * @return mixed The value.
	 */
	private function property(object $object, string $name): mixed {
		return (new ReflectionProperty($object, $name))->getValue($object);
	}
}//end class
