<?php

/**
 * SchemaPopulationRunsTest: the object service is resolved on first use.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mocks and assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Building the bundle (and the versioning service every schema endpoint
 * builds through it) does not build the object service; the first objects()
 * call does, once.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
class SchemaPopulationRunsTest extends TestCase {
	/**
	 * A bundle over a container that must not be asked for anything yet.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SchemaPopulationRuns
	 */
	private function runsOver(ContainerInterface $container): SchemaPopulationRuns {
		return new SchemaPopulationRuns(
			$this->createMock(SchemaRunMapperInterface::class),
			$this->createMock(SchemaRunEntryMapperInterface::class),
			$this->createMock(SchemaMapperInterface::class),
			$container
		);
	}//end runsOver()

	/**
	 * Constructing the bundle and the versioning service resolves nothing.
	 *
	 * @return void
	 */
	public function testBuildingTheVersioningServiceDoesNotResolveTheObjectService(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$service = new SchemaVersioningService(
			changelog: new \OCA\OpenRegister\Service\Schema\SchemaChangelogRecorder($this->createMock(\OCA\OpenRegister\Db\SchemaChangelogMapperInterface::class), $this->createMock(IUserSession::class), $this->createMock(LoggerInterface::class)),
			runs: $this->runsOver($container),
		);

		$this->assertInstanceOf(SchemaVersioningService::class, $service);
	}//end testBuildingTheVersioningServiceDoesNotResolveTheObjectService()

	/**
	 * The first objects() call resolves the object service once; later calls reuse it.
	 *
	 * @return void
	 */
	public function testObjectsResolvesOnceFromTheContainer(): void {
		$objects   = $this->createMock(ObjectOperationsInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(ObjectOperationsInterface::class)
			->willReturn($objects);

		$runs = $this->runsOver($container);

		$this->assertSame($objects, $runs->objects());
		$this->assertSame($objects, $runs->objects());
	}//end testObjectsResolvesOnceFromTheContainer()

	/**
	 * A bundle given the object service directly hands that one out.
	 *
	 * @return void
	 */
	public function testObjectsAnswersAGivenObjectService(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$runs    = new SchemaPopulationRuns(
			$this->createMock(SchemaRunMapperInterface::class),
			$this->createMock(SchemaRunEntryMapperInterface::class),
			$this->createMock(SchemaMapperInterface::class),
			$objects
		);

		$this->assertSame($objects, $runs->objects());
	}//end testObjectsAnswersAGivenObjectService()
	/**
	 * The revalidation service counts its population through the bundle's
	 * lazily resolved object service, not a copy taken at construction.
	 *
	 * @return void
	 */
	public function testRevalidationCountsThroughTheLazyObjectService(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('count')->willReturn(7);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(ObjectOperationsInterface::class)
			->willReturn($objects);

		$service = new SchemaRevalidationService(
			runs: $this->runsOver($container),
			validateObject: $this->createMock(ObjectValidatorInterface::class),
		);

		$count = (new \ReflectionMethod($service, 'countPopulation'))->invoke($service, 3, 5);

		$this->assertSame(7, $count);
	}//end testRevalidationCountsThroughTheLazyObjectService()
}//end class
