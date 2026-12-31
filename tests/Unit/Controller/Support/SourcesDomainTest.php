<?php

/**
 * Unit tests for SourcesDomain and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SourceService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourcesDatabase::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourcesDatabaseReading::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourcesDomain::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourcesFetching::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourcesHarvesting::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourcesWriting::class)]
class SourcesDomainTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$fetcherRegistry = $this->double(SourceFetcherLookupInterface::class);
		$pipeline = $this->double(HarvestPipelineServiceInterface::class);
		$sourceService = $this->double(SourceService::class);
		$flows = $this->double(StoredFlowWriterInterface::class);
		$connectionFactory = $this->double(DbalConnectionsInterface::class);
		$introspectionService = $this->double(DatabaseIntrospectionInterface::class);
		$queryPreview = $this->double(QueryPreviewInterface::class);

		$services = new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(
					fetcherRegistry: $fetcherRegistry,
					pipeline: $pipeline
				),
				writing: new SourcesWriting(
					sourceService: $sourceService,
					flows: $flows
				)
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(
					connectionFactory: $connectionFactory,
					introspectionService: $introspectionService
				),
				queryPreview: $queryPreview
			)
		);

		$this->assertSame($fetcherRegistry, $services->fetcherRegistry);
		$this->assertSame($pipeline, $services->pipeline);
		$this->assertSame($sourceService, $services->sourceService);
		$this->assertSame($flows, $services->flows);
		$this->assertSame($connectionFactory, $services->connectionFactory);
		$this->assertSame($introspectionService, $services->introspectionService);
		$this->assertSame($queryPreview, $services->queryPreview);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$fetcherRegistry = $this->double(SourceFetcherLookupInterface::class);
		$pipeline = $this->double(HarvestPipelineServiceInterface::class);
		$connectionFactory = $this->double(DbalConnectionsInterface::class);
		$introspectionService = $this->double(DatabaseIntrospectionInterface::class);
		$queryPreview = $this->double(QueryPreviewInterface::class);

		$services = new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(
					fetcherRegistry: $fetcherRegistry,
					pipeline: $pipeline
				),
				writing: new SourcesWriting()
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(
					connectionFactory: $connectionFactory,
					introspectionService: $introspectionService
				),
				queryPreview: $queryPreview
			)
		);

		$this->assertNull($services->sourceService);
		$this->assertNull($services->flows);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
