<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCA\OpenRegister\Service\Schema\SchemaServiceRegistrar;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Core registers the schema run services itself, and each factory builds its service.
 *
 * @covers \OCA\OpenRegister\Service\Schema\SchemaServiceRegistrar
 */
final class SchemaServiceRegistrarTest extends TestCase {

	public function testEverySchemaRunServiceIsRegisteredAndBuilds(): void {
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		SchemaServiceRegistrar::register(context: $context);

		$this->assertSame(
			[
				SchemaDiffService::class,
				SchemaMigrationPlanner::class,
				SchemaVersioningService::class,
				SchemaRevalidationService::class,
				SchemaMigrationService::class,
			],
			array_keys($factories)
		);

		$services  = [
			SchemaRunMapperInterface::class         => $this->createMock(SchemaRunMapperInterface::class),
			SchemaRunEntryMapperInterface::class    => $this->createMock(SchemaRunEntryMapperInterface::class),
			SchemaMapperInterface::class            => $this->createMock(SchemaMapperInterface::class),
			SchemaChangelogRecorderInterface::class => $this->createMock(SchemaChangelogRecorderInterface::class),
			ValidateObject::class                   => $this->createMock(ValidateObject::class),
			SchemaMigrationPlanner::class           => new SchemaMigrationPlanner(),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		foreach ($factories as $class => $factory) {
			$this->assertInstanceOf($class, $factory($container));
		}
	}//end testEverySchemaRunServiceIsRegisteredAndBuilds()

	/**
	 * Each factory reads the container entries its service needs, in constructor order, and nothing else.
	 *
	 * @return void
	 */
	public function testEveryFactoryReadsTheExpectedEntries(): void {
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);
		SchemaServiceRegistrar::register(context: $context);

		$actual = [];
		foreach ($factories as $class => $factory) {
			$reads     = [];
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturnCallback(
				function (string $id) use (&$reads): object {
					$reads[] = $id;
					if ($id === SchemaMigrationPlanner::class) {
						return new SchemaMigrationPlanner();
					}

					return $this->createMock($id);
				}
			);
			$factory($container);
			$actual[$class] = $reads;
		}

		$this->assertSame(
			[
				SchemaDiffService::class         => [],
				SchemaMigrationPlanner::class    => [],
				SchemaVersioningService::class   => [
					SchemaChangelogRecorderInterface::class,
					SchemaRunMapperInterface::class,
					SchemaRunEntryMapperInterface::class,
					SchemaMapperInterface::class,
				],
				SchemaRevalidationService::class => [
					SchemaRunMapperInterface::class,
					SchemaRunEntryMapperInterface::class,
					SchemaMapperInterface::class,
					ValidateObject::class,
				],
				SchemaMigrationService::class    => [
					SchemaMigrationPlanner::class,
					SchemaRunMapperInterface::class,
					SchemaRunEntryMapperInterface::class,
					SchemaMapperInterface::class,
				],
			],
			$actual
		);
	}//end testEveryFactoryReadsTheExpectedEntries()

	public function testConfigurationImportsReachTheVersioningServiceThroughItsContract(): void {
		$aliases = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		SchemaServiceRegistrar::register(context: $context);

		$this->assertSame(
			[\OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface::class => SchemaVersioningService::class],
			$aliases
		);
		$this->assertTrue(is_a(SchemaVersioningService::class, \OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface::class, true));
	}//end testConfigurationImportsReachTheVersioningServiceThroughItsContract()

}//end class
