<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\DbalIntrospectionJob;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Public methods called directly rather than through their usual entry point:
 * DbalIntrospectionJob::introspectSource (one source, outside run()) and the
 * NotifyPushBatch facade the importer drives.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
class IntrospectSourceAndPushBatchDirectTest extends TestCase {

	protected function setUp(): void {
		NotifyPushListener::resetStaticState();
	}//end setUp()

	protected function tearDown(): void {
		NotifyPushListener::resetStaticState();
	}//end tearDown()

	private function job(DatabaseIntrospectionService $introspection, LoggerInterface $logger): DbalIntrospectionJob {
		return new DbalIntrospectionJob(
			runtime: new \OCA\OpenRegister\BackgroundJob\JobRuntime(
				time: $this->createMock(ITimeFactory::class),
				logger: $logger
			),
			services: new \OCA\OpenRegister\BackgroundJob\Support\DbalIntrospectionServices(
				sources: $this->createMock(ConnectedSourcesInterface::class),
				introspectionService: $introspection
			)
		);
	}//end job()

	private function source(?string $uuid, int $id = 9): Source {
		$source = new Source();
		$source->setId($id);
		if ($uuid !== null) {
			$source->setUuid($uuid);
		}

		return $source;
	}//end source()

	public function testIntrospectSourceWithoutDriftLogsNothing(): void {
		$source = $this->source('s-1');
		$introspection = $this->createMock(DatabaseIntrospectionService::class);
		$introspection->expects($this->once())->method('introspect')->with($source)->willReturn(['drift' => []]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$logger->expects($this->never())->method('warning');

		$this->job($introspection, $logger)->introspectSource($source);
	}//end testIntrospectSourceWithoutDriftLogsNothing()

	public function testIntrospectSourceLogsHowManyTablesDrifted(): void {
		$introspection = $this->createMock(DatabaseIntrospectionService::class);
		$introspection->method('introspect')->willReturn(['drift' => [['table' => 'a'], ['table' => 'b']]]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('[DbalIntrospectionJob] source s-2 drift: 2 table(s) changed');

		$this->job($introspection, $logger)->introspectSource($this->source('s-2'));
	}//end testIntrospectSourceLogsHowManyTablesDrifted()

	public function testASourceWithoutUuidIsNamedByItsId(): void {
		$introspection = $this->createMock(DatabaseIntrospectionService::class);
		$introspection->method('introspect')->willReturn(['drift' => [['table' => 'a']]]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('[DbalIntrospectionJob] source 42 drift: 1 table(s) changed');

		$this->job($introspection, $logger)->introspectSource($this->source(null, 42));
	}//end testASourceWithoutUuidIsNamedByItsId()

	public function testAFailedIntrospectionIsAWarningNotAThrow(): void {
		$introspection = $this->createMock(DatabaseIntrospectionService::class);
		$introspection->method('introspect')->willThrowException(new RuntimeException('connection refused'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[DbalIntrospectionJob] source s-3 re-introspection failed: connection refused');

		$this->job($introspection, $logger)->introspectSource($this->source('s-3'));
	}//end testAFailedIntrospectionIsAWarningNotAThrow()

	public function testTheBatchFacadeCollectsAndForgetsCollections(): void {
		$batch = new NotifyPushBatch();
		$batch->setBatchMode(true);
		$this->assertFalse($batch->hasBatchedCollections());

		$batch->addBatchedCollection('', 'case');
		$batch->addBatchedCollection('zaken', '');
		$this->assertFalse($batch->hasBatchedCollections(), 'a collection without both slugs is not batched');

		$batch->addBatchedCollection('zaken', 'case');
		$this->assertTrue($batch->hasBatchedCollections());

		$batch->setBatchMode(false);
		$this->assertFalse($batch->hasBatchedCollections(), 'leaving batch mode drops what was batched');
	}//end testTheBatchFacadeCollectsAndForgetsCollections()

	public function testFlushingPushesEachCollectionOnceAndEmptiesTheBatch(): void {
		$queue = new class {
			/** @var array<int, array{0: string, 1: array}> */
			public array $pushed = [];

			public function push(string $type, array $payload): void {
				$this->pushed[] = [$type, $payload];
			}
		};
		$batch = new NotifyPushBatch();
		$batch->setBatchMode(true);
		$batch->addBatchedCollection('zaken', 'case');
		$batch->addBatchedCollection('zaken', 'case');
		$batch->addBatchedCollection('zaken', 'permit');

		$batch->flushBatch($queue);

		$this->assertCount(2, $queue->pushed);
		$this->assertSame('notify_custom', $queue->pushed[0][0]);
		$this->assertSame(['action' => 'batch', 'register' => 'zaken', 'schema' => 'case'], $queue->pushed[0][1]['body']);
		$this->assertSame('permit', $queue->pushed[1][1]['body']['schema']);
		$this->assertFalse($batch->hasBatchedCollections());
	}//end testFlushingPushesEachCollectionOnceAndEmptiesTheBatch()
}//end class
