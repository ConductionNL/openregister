<?php

/**
 * The source harvester: refusals before a run, the per-source lock, and the ledger entry after it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\SourceHarvestRefused;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SourceHarvester;
use OCA\OpenRegister\Service\Sync\SourceSyncLedger;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class SourceHarvesterTest extends TestCase {

	private SourceMapperInterface $mapper;

	private SourceFetcherLookupInterface $fetchers;

	private HarvestPipelineServiceInterface $pipeline;

	private ILockingProvider $locks;

	private SourceHarvester $harvester;

	protected function setUp(): void {
		$this->mapper    = $this->createMock(SourceMapperInterface::class);
		$this->fetchers  = $this->createMock(SourceFetcherLookupInterface::class);
		$this->pipeline  = $this->createMock(HarvestPipelineServiceInterface::class);
		$this->locks     = $this->createMock(ILockingProvider::class);
		$this->harvester = new SourceHarvester(
			new SourceSyncLedger($this->mapper, $this->createMock(LoggerInterface::class)),
			$this->fetchers,
			$this->pipeline,
			$this->locks
		);
	}

	private function source(bool $enabled=true, ?int $mappingId=7): Source {
		$source = new Source();
		$source->setUuid('src-uuid');
		$source->setType('rest-api');
		$source->setSyncEnabled($enabled);
		$source->setMappingId($mappingId);
		$source->setLastSyncToken('token-1');

		return $source;
	}

	private function refusalReason(callable $call): SourceHarvestRefused {
		try {
			$call();
		} catch (SourceHarvestRefused $refused) {
			return $refused;
		}

		$this->fail('The harvest was not refused.');
	}

	public function testLockKeyIsPerSource(): void {
		$this->assertSame('openregister/harvest/abc', SourceHarvester::lockKey('abc'));
	}

	public function testUnknownSourceIsRefusedAsDisabledError(): void {
		$this->mapper->method('findForSystem')->willReturn(null);
		$this->locks->expects($this->never())->method('acquireLock');

		$refused = $this->refusalReason(fn () => $this->harvester->harvest('missing', 'run-1'));

		$this->assertSame(SourceHarvestRefused::DISABLED, $refused->getMessage());
		$this->assertTrue($refused->isError());
	}

	public function testSourceWithSyncOffIsRefusedAsDisabled(): void {
		$this->mapper->method('findForSystem')->willReturn($this->source(enabled: false));
		$this->locks->expects($this->never())->method('acquireLock');

		$refused = $this->refusalReason(fn () => $this->harvester->harvest('s', 'run-1'));

		$this->assertSame(SourceHarvestRefused::DISABLED, $refused->getMessage());
	}

	public function testSourceWithoutFetcherIsRefused(): void {
		$this->mapper->method('findForSystem')->willReturn($this->source());
		$this->fetchers->method('get')->with('rest-api')->willReturn(null);

		$refused = $this->refusalReason(fn () => $this->harvester->harvest('s', 'run-1'));

		$this->assertSame(SourceHarvestRefused::FETCHER_MISSING, $refused->getMessage());
		$this->assertTrue($refused->isError());
	}

	public function testSourceWithoutMappingIsRefused(): void {
		$this->mapper->method('findForSystem')->willReturn($this->source(mappingId: null));
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->locks->expects($this->never())->method('acquireLock');

		$refused = $this->refusalReason(fn () => $this->harvester->harvest('s', 'run-1'));

		$this->assertSame(SourceHarvestRefused::MAPPING_MISSING, $refused->getMessage());
	}

	public function testRunningHarvestIsRefusedWithoutErrorAndNeverReleasesTheOthersLock(): void {
		$this->mapper->method('findForSystem')->willReturn($this->source());
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->locks->method('acquireLock')->willThrowException(new LockedException('openregister/harvest/src-uuid'));
		$this->locks->expects($this->never())->method('releaseLock');
		$this->pipeline->expects($this->never())->method('run');

		$refused = $this->refusalReason(fn () => $this->harvester->harvest('s', 'run-1'));

		$this->assertSame(SourceHarvestRefused::ALREADY_RUNNING, $refused->getMessage());
		$this->assertFalse($refused->isError());
	}

	public function testSuccessfulRunPassesTheSyncTokenRecordsTheStatusAndReleasesTheLock(): void {
		$source = $this->source();
		$this->mapper->method('findForSystem')->willReturn($source);
		$fetcher = $this->createMock(SourceFetcherInterface::class);
		$this->fetchers->method('get')->willReturn($fetcher);
		$key = 'openregister/harvest/src-uuid';
		$this->locks->expects($this->once())->method('acquireLock')->with($key, ILockingProvider::LOCK_EXCLUSIVE);
		$this->locks->expects($this->once())->method('releaseLock')->with($key, ILockingProvider::LOCK_EXCLUSIVE);
		$this->pipeline->expects($this->once())->method('run')->with(
			$this->callback(
				static fn (HarvestRun $run): bool => $run->source === $source
					&& $run->fetcher === $fetcher
					&& $run->executionId === 'run-9'
					&& $run->since === 'token-1'
			)
		)->willReturn(['status' => 'partial', 'created' => 3]);
		$this->mapper->expects($this->once())->method('update')->with($source);

		$summary = $this->harvester->harvest('s', 'run-9');

		$this->assertSame(['status' => 'partial', 'created' => 3], $summary);
		$this->assertSame('partial', $source->getLastSyncStatus());
	}

	public function testSummaryWithoutStatusIsRecordedAsSuccess(): void {
		$source = $this->source();
		$this->mapper->method('findForSystem')->willReturn($source);
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->pipeline->method('run')->willReturn([]);

		$this->harvester->harvest('s', 'run-1');

		$this->assertSame('success', $source->getLastSyncStatus());
	}

	public function testFailedRunIsRecordedRethrownAndStillReleasesTheLock(): void {
		$source = $this->source();
		$this->mapper->method('findForSystem')->willReturn($source);
		$this->fetchers->method('get')->willReturn($this->createMock(SourceFetcherInterface::class));
		$this->pipeline->method('run')->willThrowException(new RuntimeException('upstream down'));
		$this->locks->expects($this->once())->method('releaseLock');

		try {
			$this->harvester->harvest('s', 'run-1');
			$this->fail('The pipeline failure was swallowed.');
		} catch (RuntimeException $e) {
			$this->assertSame('upstream down', $e->getMessage());
		}

		$this->assertSame('failed', $source->getLastSyncStatus());
	}
}
