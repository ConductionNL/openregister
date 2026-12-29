<?php

/**
 * SchemaPopulationRunsFactory tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRunsFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The factory that wires the population-run bundle from the container.
 */
final class SchemaPopulationRunsFactoryTest extends TestCase {

	/**
	 * The bundle gets the three mappers from the container and asks for nothing else yet.
	 *
	 * @return void
	 */
	public function testTheBundleGetsTheThreeMappersAndNothingElse(): void {
		$runs    = $this->createStub(SchemaRunMapperInterface::class);
		$entries = $this->createStub(SchemaRunEntryMapperInterface::class);
		$schemas = $this->createStub(SchemaMapperInterface::class);
		$byId    = [
			SchemaRunMapperInterface::class      => $runs,
			SchemaRunEntryMapperInterface::class => $entries,
			SchemaMapperInterface::class         => $schemas,
		];

		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->exactly(3))->method('get')
			->willReturnCallback(function (string $id) use ($byId, &$asked): object {
				$asked[] = $id;
				return $byId[$id];
			});

		$bundle = (new SchemaPopulationRunsFactory())->build($container);

		$this->assertSame($runs, $bundle->runMapper);
		$this->assertSame($entries, $bundle->runEntryMapper);
		$this->assertSame($schemas, $bundle->schemaMapper);
		$this->assertSame(array_keys($byId), $asked);
	}//end testTheBundleGetsTheThreeMappersAndNothingElse()
}//end class
