<?php

/**
 * SourceSyncActions syncs through the source's flow or its type's fetcher and records the outcome.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SourceSyncActions;
use OCA\OpenRegister\Controller\Support\SourcesMappers;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;

/**
 * Tests for SourceSyncActions.
 */
class SourceSyncActionsTest extends SourceActionsTestCase {

	/**
	 * The actions over the given mapper and domain mocks.
	 *
	 * @param SourceMapperInterface $mapper The source mapper.
	 * @param array<string, object> $parts  Domain mocks by role.
	 *
	 * @return SourceSyncActions
	 */
	private function actions(SourceMapperInterface $mapper, array $parts): SourceSyncActions {
		return new SourceSyncActions(mappers: new SourcesMappers(sourceMapper: $mapper), domain: $this->domain($parts), platform: $this->platform());
	}//end actions()

	/**
	 * A source of the given type, optionally naming a flow.
	 *
	 * @param string|null $flowId The flow the source names.
	 *
	 * @return Source
	 */
	private function source(?string $flowId = null): Source {
		$source = new Source();
		$source->setType('api');
		$source->setFlowId($flowId);

		return $source;
	}//end source()

	/**
	 * A source naming a flow starts that flow and answers 202 with the run id.
	 *
	 * @return void
	 */
	public function testAFlowSourceStartsItsFlow(): void {
		$flows = $this->flows();
		$flows->expects($this->once())->method('startManual')->with('flow-1')->willReturn('run-9');
		$mapper = $this->createMock(SourceMapperInterface::class);
		$mapper->expects($this->never())->method('update');

		$actions  = $this->actions(mapper: $mapper, parts: ['flows' => $flows]);
		$response = $actions->sync(source: $this->source(flowId: ' flow-1 '));

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['runId' => 'run-9', 'flowId' => 'flow-1'], $response->getData());
	}//end testAFlowSourceStartsItsFlow()

	/**
	 * A flow that does not exist answers 404; one that fails to start answers 409 with its message.
	 *
	 * @return void
	 */
	public function testAFlowThatCannotStartIsRefused(): void {
		$flows = $this->flows();
		$flows->method('startManual')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('gone')),
			$this->throwException(new RuntimeException('busy'))
		);
		$actions = $this->actions(mapper: $this->createMock(SourceMapperInterface::class), parts: ['flows' => $flows]);

		$missing = $actions->sync(source: $this->source(flowId: 'flow-1'));
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Not Found'], $missing->getData());

		$failed = $actions->sync(source: $this->source(flowId: 'flow-1'));
		$this->assertSame(409, $failed->getStatus());
		$this->assertSame(['error' => 'Sync failed', 'message' => 'busy'], $failed->getData());
	}//end testAFlowThatCannotStartIsRefused()

	/**
	 * Without a flow and without a fetcher for the type the sync is refused with 422.
	 *
	 * @return void
	 */
	public function testATypeWithoutATransportIsRefused(): void {
		$fetchers = $this->createMock(SourceFetcherLookupInterface::class);
		$fetchers->expects($this->once())->method('get')->with('api')->willReturn(null);
		$actions = $this->actions(mapper: $this->createMock(SourceMapperInterface::class), parts: ['fetchers' => $fetchers]);

		$response = $actions->sync(source: $this->source());

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'No sync transport available for this source type'], $response->getData());
	}//end testATypeWithoutATransportIsRefused()

	/**
	 * A fetcher sync returns the pipeline summary and records its status and moment on the source.
	 *
	 * @return void
	 */
	public function testAFetcherSyncRecordsTheOutcome(): void {
		$source   = $this->source();
		$fetcher  = $this->createMock(SourceFetcherInterface::class);
		$fetchers = $this->createMock(SourceFetcherLookupInterface::class);
		$fetchers->method('get')->willReturn($fetcher);
		$pipeline = $this->createMock(HarvestPipelineServiceInterface::class);
		$pipeline->expects($this->once())->method('run')->with($this->callback(
			static fn (HarvestRun $run): bool => $run->source === $source && $run->fetcher === $fetcher && $run->executionId !== ''
		))->willReturn(['status' => 'partial', 'created' => 3]);
		$mapper = $this->createMock(SourceMapperInterface::class);
		$mapper->expects($this->once())->method('update')->with($this->identicalTo($source));

		$actions  = $this->actions(mapper: $mapper, parts: ['fetchers' => $fetchers, 'pipeline' => $pipeline]);
		$response = $actions->sync(source: $source);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['status' => 'partial', 'created' => 3], $response->getData());
		$this->assertSame('partial', $source->getLastSyncStatus());
		$this->assertNotNull($source->getLastSyncDate());
	}//end testAFetcherSyncRecordsTheOutcome()

	/**
	 * A failing pipeline answers 500 with its message and records the sync as failed.
	 *
	 * @return void
	 */
	public function testAFailingFetcherSyncIsRecordedAsFailed(): void {
		$source   = $this->source();
		$fetchers = $this->createMock(SourceFetcherLookupInterface::class);
		$fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$pipeline = $this->createMock(HarvestPipelineServiceInterface::class);
		$pipeline->method('run')->willThrowException(new RuntimeException('timeout'));
		$mapper = $this->createMock(SourceMapperInterface::class);
		$mapper->expects($this->once())->method('update');

		$actions  = $this->actions(mapper: $mapper, parts: ['fetchers' => $fetchers, 'pipeline' => $pipeline]);
		$response = $actions->sync(source: $source);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Sync failed', 'message' => 'timeout'], $response->getData());
		$this->assertSame('failed', $source->getLastSyncStatus());
	}//end testAFailingFetcherSyncIsRecordedAsFailed()
}//end class
