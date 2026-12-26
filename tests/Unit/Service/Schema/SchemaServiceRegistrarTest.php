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
}//end class
