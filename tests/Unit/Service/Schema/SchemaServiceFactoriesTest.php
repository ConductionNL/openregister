<?php

/**
 * Core registers the schema run services itself, and each factory builds its service from the expected entries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCA\OpenRegister\Service\Schema\SchemaServiceFactories;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(SchemaServiceFactories::class)]
final class SchemaServiceFactoriesTest extends TestCase {

	/**
	 * The container entries each factory reads, in order.
	 */
	private const EXPECTED = [
		SchemaDiffService::class         => [],
		SchemaMigrationPlanner::class    => [],
		SchemaVersioningService::class   => [
			'OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogRecorderInterface',
			'OCA\OpenRegister\Db\SchemaRunMapperInterface',
			'OCA\OpenRegister\Db\SchemaRunEntryMapperInterface',
			'OCA\OpenRegister\Db\SchemaMapperInterface',
		],
		SchemaRevalidationService::class => [
			'OCA\OpenRegister\Db\SchemaRunMapperInterface',
			'OCA\OpenRegister\Db\SchemaRunEntryMapperInterface',
			'OCA\OpenRegister\Db\SchemaMapperInterface',
			'OCA\OpenRegister\Service\Object\ValidateObject',
		],
		SchemaMigrationService::class    => [
			'OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner',
			'OCA\OpenRegister\Db\SchemaRunMapperInterface',
			'OCA\OpenRegister\Db\SchemaRunEntryMapperInterface',
			'OCA\OpenRegister\Db\SchemaMapperInterface',
		],
	];

	/**
	 * register() registers the five schema services, and each factory reads the expected entries and returns its own class.
	 *
	 * @return void
	 */
	public function testEveryFactoryBuildsItsServiceFromTheExpectedEntries(): void {
		$context = new RecordingRegistrationContext();
		SchemaServiceFactories::register(context: $context);

		$this->assertSame(expected: array_keys(self::EXPECTED), actual: $context->services);

		$actual = [];
		foreach ($context->factories as $name => $factory) {
			$reads     = [];
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturnCallback(
				function (string $id) use (&$reads): object {
					$reads[] = $id;
					return $this->createMock($id);
				}
			);
			$service = $factory($container);
			$this->assertInstanceOf($name, $service);
			$actual[$name] = $reads;
		}

		$this->assertSame(expected: self::EXPECTED, actual: $actual);
	}//end testEveryFactoryBuildsItsServiceFromTheExpectedEntries()

	/**
	 * The Integrations area no longer builds any schema service, so nothing registers one twice.
	 *
	 * @return void
	 */
	public function testTheIntegrationsTableNoLongerBuildsTheSchemaServices(): void {
		foreach (array_keys(SchemaServiceFactories::FACTORIES) as $class) {
			$this->assertArrayNotHasKey(key: $class, array: BuiltinIntegrationServices::FACTORIES);
		}
	}//end testTheIntegrationsTableNoLongerBuildsTheSchemaServices()
}//end class
