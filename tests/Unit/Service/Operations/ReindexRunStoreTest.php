<?php

/**
 * ReindexRunStore: a run's selection is stored under its key, queued, read back and forgotten.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Service\Operations\ReindexRunStore;
use OCA\OpenRegister\Service\Operations\ReindexScope;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexRunStore::class)]
#[UsesClass(ReindexSelection::class)]
#[UsesClass(ReindexScope::class)]
final class ReindexRunStoreTest extends TestCase {

	public function testQueueStoresTheSelectionUnderTheRunKeyAndQueuesTheRunWithIt(): void {
		$config = $this->createMock(IAppConfig::class);
		$jobs = $this->createMock(IJobList::class);
		$stored = [];
		$config->expects($this->once())->method('setValueArray')
			->willReturnCallback(function (string $app, string $key, array $value, bool $lazy) use (&$stored): bool {
				$stored = ['app' => $app, 'key' => $key, 'value' => $value, 'lazy' => $lazy];
				return true;
			});
		$queued = [];
		$jobs->expects($this->once())->method('add')
			->willReturnCallback(function ($job, $argument) use (&$queued): void {
				$queued = ['job' => $job, 'argument' => $argument];
			});

		$selection = ReindexSelection::fromRequest(params: ['ids' => ['a', 'b']]);
		$runKey = (new ReindexRunStore($config, $jobs))->queue(selection: $selection, actor: 'admin');

		$this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $runKey);
		$this->assertSame('openregister', $stored['app']);
		$this->assertSame(ReindexRunStore::STORE_PREFIX.$runKey, $stored['key']);
		$this->assertSame($selection->toArray(), $stored['value']);
		$this->assertTrue($stored['lazy']);
		$this->assertSame(JobHandles::REINDEX_SELECTION, $queued['job']);
		$this->assertSame(['run' => $runKey, 'actor' => 'admin'], $queued['argument']);
	}

	public function testTwoRunsGetDifferentKeys(): void {
		$store = new ReindexRunStore($this->createMock(IAppConfig::class), $this->createMock(IJobList::class));
		$selection = ReindexSelection::fromRequest(params: ['ids' => ['a']]);

		$this->assertNotSame($store->queue(selection: $selection, actor: 'admin'), $store->queue(selection: $selection, actor: 'admin'));
	}

	public function testStoredReadsTheRunKeyLazilyWithAnEmptyDefault(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueArray')
			->with('openregister', ReindexRunStore::STORE_PREFIX.'run1', [], true)
			->willReturn(['kind' => 'ids', 'ids' => ['a']]);

		$this->assertSame(
			['kind' => 'ids', 'ids' => ['a']],
			(new ReindexRunStore($config, $this->createMock(IJobList::class)))->stored(runKey: 'run1')
		);
	}

	public function testForgetDeletesTheRunKey(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('deleteKey')->with('openregister', ReindexRunStore::STORE_PREFIX.'run1');

		(new ReindexRunStore($config, $this->createMock(IJobList::class)))->forget(runKey: 'run1');
	}
}
