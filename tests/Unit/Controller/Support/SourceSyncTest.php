<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SourceSync;
use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The "sync now" action: a flow when the source names one, else the inline harvest.
 */
class SourceSyncTest extends TestCase {

	/** @var SourceFetcherLookupInterface&MockObject */
	private SourceFetcherLookupInterface $fetchers;

	/** @var HarvestPipelineServiceInterface&MockObject */
	private HarvestPipelineServiceInterface $pipeline;

	/** @var SourceMapperInterface&MockObject */
	private SourceMapperInterface $mapper;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fetchers = $this->createMock(SourceFetcherLookupInterface::class);
		$this->pipeline = $this->createMock(HarvestPipelineServiceInterface::class);
		$this->mapper   = $this->createMock(SourceMapperInterface::class);
	}//end setUp()

	/**
	 * A source that names a flow starts it and answers 202 with the run id.
	 *
	 * @return void
	 */
	public function testASourceWithAFlowStartsTheFlow(): void {
		$flows = $this->createMock(StoredFlowWriterInterface::class);
		$flows->expects($this->once())->method('startManual')->with('flow-1')->willReturn('run-9');
		$this->pipeline->expects($this->never())->method('run');

		$response = $this->sync(flows: $flows)->sync(source: $this->source(flowId: ' flow-1 '));

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['runId' => 'run-9', 'flowId' => 'flow-1'], $response->getData());
	}//end testASourceWithAFlowStartsTheFlow()

	/**
	 * A flow that does not exist answers 404; any other failure answers 409 with its message.
	 *
	 * @return void
	 */
	public function testAFlowThatCannotStartIsRefused(): void {
		$flows = $this->createMock(StoredFlowWriterInterface::class);
		$flows->method('startManual')->willThrowException(new DoesNotExistException('gone'));
		$response = $this->sync(flows: $flows)->sync(source: $this->source(flowId: 'flow-1'));
		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Not Found'], $response->getData());

		$flows = $this->createMock(StoredFlowWriterInterface::class);
		$flows->method('startManual')->willThrowException(new RuntimeException('busy'));
		$response = $this->sync(flows: $flows)->sync(source: $this->source(flowId: 'flow-1'));
		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'Sync failed', 'message' => 'busy'], $response->getData());
	}//end testAFlowThatCannotStartIsRefused()

	/**
	 * Without a flow writer the flow id is ignored and the type's fetcher runs.
	 *
	 * @return void
	 */
	public function testWithoutAFlowWriterTheFetcherRuns(): void {
		$this->fetchers->method('get')->with('oai')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->pipeline->expects($this->once())->method('run')->willReturn(['status' => 'success', 'created' => 2]);

		$response = $this->sync(flows: null)->sync(source: $this->source(flowId: 'flow-1'));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['status' => 'success', 'created' => 2], $response->getData());
	}//end testWithoutAFlowWriterTheFetcherRuns()

	/**
	 * A type without a fetcher answers 422 and runs nothing.
	 *
	 * @return void
	 */
	public function testATypeWithoutAFetcherIsRefused(): void {
		$this->fetchers->method('get')->willReturn(null);
		$this->pipeline->expects($this->never())->method('run');
		$this->mapper->expects($this->never())->method('update');

		$response = $this->sync(flows: null)->sync(source: $this->source(flowId: null));

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'No sync transport available for this source type'], $response->getData());
	}//end testATypeWithoutAFetcherIsRefused()

	/**
	 * An inline run records its status and moment on the source and hands the run a fresh id.
	 *
	 * @return void
	 */
	public function testAnInlineRunRecordsItsOutcome(): void {
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->pipeline->expects($this->once())->method('run')
			->with($this->callback(static fn (HarvestRun $run): bool => $run->executionId !== ''))
			->willReturn(['status' => 'partial']);
		$source = $this->source(flowId: null);
		$this->mapper->expects($this->once())->method('update')->with($source);

		$this->sync(flows: null)->sync(source: $source);

		$this->assertSame('partial', $source->getLastSyncStatus());
		$this->assertNotNull($source->getLastSyncDate());
	}//end testAnInlineRunRecordsItsOutcome()

	/**
	 * A failing run is recorded as failed and answers 500 with the error message.
	 *
	 * @return void
	 */
	public function testAFailingRunIsRecordedAsFailed(): void {
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->pipeline->method('run')->willThrowException(new RuntimeException('timeout'));
		$source = $this->source(flowId: null);
		$this->mapper->expects($this->once())->method('update')->with($source);

		$response = $this->sync(flows: null)->sync(source: $source);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Sync failed', 'message' => 'timeout'], $response->getData());
		$this->assertSame('failed', $source->getLastSyncStatus());
	}//end testAFailingRunIsRecordedAsFailed()

	/**
	 * The sync under test, with or without a flow writer.
	 *
	 * @param StoredFlowWriterInterface|null $flows The flow writer.
	 *
	 * @return SourceSync
	 */
	private function sync(?StoredFlowWriterInterface $flows): SourceSync {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$domain = new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(fetcherRegistry: $this->fetchers, pipeline: $this->pipeline),
				writing: new SourcesWriting(flows: $flows)
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(connectionFactory: $this->createMock(DbalConnectionsInterface::class), introspectionService: $this->createMock(DatabaseIntrospectionInterface::class)),
				queryPreview: $this->createMock(QueryPreviewInterface::class)
			)
		);
		return new SourceSync(domain: $domain, sourceMapper: $this->mapper, l10n: $l10n);
	}//end sync()

	/**
	 * An OAI source, naming a flow or not.
	 *
	 * @param string|null $flowId The flow it names.
	 *
	 * @return Source
	 */
	private function source(?string $flowId): Source {
		$source = new Source();
		$source->setType('oai');
		$source->setFlowId($flowId);
		return $source;
	}//end source()
}//end class
