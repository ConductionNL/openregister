<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The run ledger's three mappers come from the container into one bundle, and
 * the object layer is only asked for when the bundle first needs it.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRunsFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(SchemaPopulationRunsFactory::class)]
#[UsesClass(SchemaPopulationRuns::class)]
final class SchemaPopulationRunsFactoryTest extends TestCase {

	/** @var array<int, string> The ids the container was asked for, in order. */
	private array $asked = [];

	/**
	 * A container that hands out one double per id and remembers what was asked.
	 *
	 * @param array<string, object> $services The services by id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($services): object {
				$this->asked[] = $id;
				return $services[$id];
			}
		);

		return $container;
	}

	public function testTheBundleHoldsTheThreeMappersFromTheContainer(): void {
		$runs    = $this->createMock(SchemaRunMapperInterface::class);
		$entries = $this->createMock(SchemaRunEntryMapperInterface::class);
		$schemas = $this->createMock(SchemaMapperInterface::class);

		$bundle = (new SchemaPopulationRunsFactory())->build(
			$this->container(
				[
					SchemaRunMapperInterface::class      => $runs,
					SchemaRunEntryMapperInterface::class => $entries,
					SchemaMapperInterface::class         => $schemas,
				]
			)
		);

		$this->assertSame($runs, $bundle->runMapper);
		$this->assertSame($entries, $bundle->runEntryMapper);
		$this->assertSame($schemas, $bundle->schemaMapper);
	}

	public function testTheObjectLayerIsOnlyAskedForOnFirstUseAndThenKept(): void {
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$services = [
			SchemaRunMapperInterface::class      => $this->createMock(SchemaRunMapperInterface::class),
			SchemaRunEntryMapperInterface::class => $this->createMock(SchemaRunEntryMapperInterface::class),
			SchemaMapperInterface::class         => $this->createMock(SchemaMapperInterface::class),
			ObjectOperationsInterface::class     => $objects,
		];

		$bundle = (new SchemaPopulationRunsFactory())->build($this->container($services));

		$this->assertNotContains(ObjectOperationsInterface::class, $this->asked);
		$this->assertSame($objects, $bundle->objects());
		$this->assertSame($objects, $bundle->objects());
		$this->assertCount(1, array_keys($this->asked, ObjectOperationsInterface::class, true));
	}
}
