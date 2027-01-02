<?php

/**
 * SourceSyncRunner: "sync now" through a flow or a fetcher, and the outcome it records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\SourceSyncRunner;
use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactoryInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SourceSyncRunner::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDatabase::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesDatabaseReading::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesFetching::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesHarvesting::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SourcesWriting::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source\SourceJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestRun::class)]
class SourceSyncRunnerTest extends TestCase {

	/** @var SourceFetcherLookupInterface&MockObject */
	private SourceFetcherLookupInterface $fetchers;

	/** @var HarvestPipelineServiceInterface&MockObject */
	private HarvestPipelineServiceInterface $pipeline;

	/** @var SourceMapperInterface&MockObject */
	private SourceMapperInterface $mapper;

	/** @var StoredFlowWriterInterface&MockObject */
	private StoredFlowWriterInterface $flows;

	/** @var SourceSyncRunner The class under test. */
	private SourceSyncRunner $runner;

	protected function setUp(): void {
		$this->fetchers = $this->createMock(SourceFetcherLookupInterface::class);
		$this->pipeline = $this->createMock(HarvestPipelineServiceInterface::class);
		$this->mapper   = $this->createMock(SourceMapperInterface::class);
		$this->flows    = $this->createMock(StoredFlowWriterInterface::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$domain = new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(fetcherRegistry: $this->fetchers, pipeline: $this->pipeline),
				writing: new SourcesWriting(sourceService: null, flows: $this->flows)
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(
					connectionFactory: $this->createMock(DbalConnectionFactoryInterface::class),
					introspectionService: $this->createMock(DatabaseIntrospectionServiceInterface::class)
				),
				queryPreview: $this->createMock(QueryPreviewInterface::class)
			)
		);

		$this->runner = new SourceSyncRunner(domain: $domain, sourceMapper: $this->mapper, l10n: $l10n);
	}

	private function source(string $flowId = '', string $type = 'api'): Source {
		$source = new Source();
		$source->setFlowId($flowId);
		$source->setType($type);
		return $source;
	}

	public function testASourceWithAFlowStartsTheFlowAndAnswers202(): void {
		$this->flows->expects($this->once())->method('startManual')->with('flow-1')->willReturn('run-9');
		$this->pipeline->expects($this->never())->method('run');

		$response = $this->runner->sync($this->source(flowId: ' flow-1 '));

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['runId' => 'run-9', 'flowId' => 'flow-1'], $response->getData());
	}

	public function testAMissingFlowAnswers404AndAFailingFlowAnswers409(): void {
		$this->flows->method('startManual')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('gone')),
			$this->throwException(new RuntimeException('busy'))
		);

		$this->assertSame(404, $this->runner->sync($this->source(flowId: 'f'))->getStatus());

		$conflict = $this->runner->sync($this->source(flowId: 'f'));
		$this->assertSame(409, $conflict->getStatus());
		$this->assertSame(['error' => 'Sync failed', 'message' => 'busy'], $conflict->getData());
	}

	public function testATypeWithoutATransportAnswers422(): void {
		$this->fetchers->method('get')->with('api')->willReturn(null);

		$response = $this->runner->sync($this->source());

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'No sync transport available for this source type'], $response->getData());
	}

	public function testASuccessfulRunRecordsItsStatusOnTheSource(): void {
		$fetcher = $this->createMock(SourceFetcherInterface::class);
		$this->fetchers->method('get')->willReturn($fetcher);
		$this->pipeline->expects($this->once())->method('run')
			->with($this->isInstanceOf(HarvestRun::class))
			->willReturn(['status' => 'partial', 'objects' => 3]);
		$this->mapper->expects($this->once())->method('update')
			->with($this->callback(static fn (Source $s): bool => $s->getLastSyncStatus() === 'partial' && $s->getLastSyncDate() !== null));

		$response = $this->runner->sync($this->source());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['status' => 'partial', 'objects' => 3], $response->getData());
	}

	public function testAFailedRunRecordsFailedAndAnswers500(): void {
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->pipeline->method('run')->willThrowException(new RuntimeException('fetch broke'));
		$this->mapper->expects($this->once())->method('update')
			->with($this->callback(static fn (Source $s): bool => $s->getLastSyncStatus() === 'failed'));

		$response = $this->runner->sync($this->source());

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Sync failed', 'message' => 'fetch broke'], $response->getData());
	}
}
