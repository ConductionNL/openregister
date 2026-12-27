<?php

/**
 * The schema area registers its own services, and each factory builds the service it names.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCA\OpenRegister\Service\Schema\SchemaServiceFactories;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Schema\SchemaServiceFactories
 */
final class SchemaServiceFactoriesTest extends TestCase {

	/**
	 * The five schema services are registered, and nothing else.
	 *
	 * @return void
	 */
	public function testItRegistersTheFiveSchemaServices(): void {
		$context = new RecordingRegistrationContext();
		(new SchemaServiceFactories())->register(context: $context);

		$ids = $context->services;
		sort($ids);
		$expected = [
			SchemaDiffService::class,
			SchemaMigrationPlanner::class,
			SchemaMigrationService::class,
			SchemaRevalidationService::class,
			SchemaVersioningService::class,
		];
		sort($expected);
		$this->assertSame($expected, $ids);
	}//end testItRegistersTheFiveSchemaServices()

	/**
	 * Each factory builds an instance of the class it is registered under.
	 *
	 * @return void
	 */
	public function testEachFactoryBuildsItsService(): void {
		$context = new RecordingRegistrationContext();
		(new SchemaServiceFactories())->register(context: $context);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($context, &$container) {
				if (isset($context->factories[$id]) === true) {
					return ($context->factories[$id])($container);
				}

				return $this->createMock($id);
			}
		);

		foreach ($context->services as $id) {
			$service = ($context->factories[$id])($container);
			$this->assertInstanceOf($id, $service);
		}
	}//end testEachFactoryBuildsItsService()
}//end class
