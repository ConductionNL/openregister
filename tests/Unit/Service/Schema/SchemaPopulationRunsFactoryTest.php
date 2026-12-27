<?php

/**
 * SchemaPopulationRunsFactory builds the run bundle from the container.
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

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRunsFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The bundle carries the mappers the container hands out.
 */
#[CoversClass(SchemaPopulationRunsFactory::class)]
#[UsesClass(SchemaPopulationRuns::class)]
final class SchemaPopulationRunsFactoryTest extends TestCase {

	/**
	 * Each mapper in the bundle is the one the container answers for its interface.
	 *
	 * @return void
	 */
	public function testTheBundleCarriesTheContainersMappers(): void {
		$runs = $this->createMock(SchemaRunMapperInterface::class);
		$entries = $this->createMock(SchemaRunEntryMapperInterface::class);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[SchemaRunMapperInterface::class, $runs],
				[SchemaRunEntryMapperInterface::class, $entries],
				[SchemaMapperInterface::class, $schemas],
			]
		);

		$bundle = (new SchemaPopulationRunsFactory())->build(container: $container);

		$this->assertSame($runs, $bundle->runMapper);
		$this->assertSame($entries, $bundle->runEntryMapper);
		$this->assertSame($schemas, $bundle->schemaMapper);
	}//end testTheBundleCarriesTheContainersMappers()
}//end class
