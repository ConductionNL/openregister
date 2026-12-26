<?php

/**
 * Tests for ExampleSetConfigTrigger: system config names the example sets to install.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigTrigger;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ExampleSetConfigTriggerTest extends TestCase {
	/** @var array<string, string> In-memory app config. */
	private array $appValues = [];

	/** @var mixed The system config value. */
	private mixed $system = [];

	/** @var array<int, array{set: string, adopt: array<int, string>, options: ?ExampleSetRunOptions}> */
	private array $started = [];

	/** @var string The outcome start() answers. */
	private string $startOutcome = 'queued';

	/** @var array<int, string> Outcomes start() answers first, one per call, before $startOutcome. */
	private array $startOutcomes = [];

	/** @var array<string, array<string, mixed>|null> The last run per set, as sets() reports it. */
	private array $runs = [];

	/** @var array<string, bool> Whether a set's run is still active. */
	private array $active = [];

	/** @var array<string, array<string, int>> The startedAt/queuedAt of an active run. */
	private array $activeSince = [];

	/** @var array<string, array<int, string>> The apps that ship a set, as sets() reports them. */
	private array $shipping = [];

	/** @var array<string, bool> Whether a set is installed, as sets() reports it (default true). */
	private array $loaded = [];

	private LoggerInterface&MockObject $logger;
	private ExampleSetConfigTrigger $trigger;

	protected function setUp(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(fn (string $key, mixed $default=''): mixed => ($key === ExampleSetConfigTrigger::SYSTEM_KEY ? $this->system : $default));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->appValues[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->appValues[$key] = $value;
			return true;
		});

		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->method('start')->willReturnCallback(function (string $action, string $set, array $adopt=[], ?ExampleSetRunOptions $options=null): array {
			$this->assertSame('install', $action);
			if ($set === 'boom') {
				throw new RuntimeException('broken');
			}

			$this->started[] = ['set' => $set, 'adopt' => $adopt, 'options' => $options];
			if ($set === 'nope') {
				return ['outcome' => 'unknown-set', 'message' => 'No enabled app ships an example set "nope".', 'run' => null];
			}

			return ['outcome' => (array_shift($this->startOutcomes) ?? $this->startOutcome), 'message' => '', 'run' => null];
		});
		$service->method('activeRun')->willReturnCallback(fn (string $set): ?array => (($this->active[$set] ?? false) === true ? (['state' => 'running'] + ($this->activeSince[$set] ?? [])) : null));
		$service->method('sets')->willReturnCallback(function (): array {
			$sets = [];
			foreach ($this->runs as $id => $run) {
				$sets[] = ['id' => $id, 'apps' => ($this->shipping[$id] ?? []), 'loaded' => ($this->loaded[$id] ?? true), 'run' => $run];
			}

			return $sets;
		});

		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->trigger = new ExampleSetConfigTrigger(config: $config, appConfig: $appConfig, service: $service, logger: $this->logger);
	}

	/** @return array<string, array<string, mixed>> */
	private function applied(): array {
		return json_decode($this->appValues[ExampleSetConfigTrigger::APPLIED_KEY] ?? '{}', true);
	}

	public function testAConfiguredSetIsQueuedWithItsPasswordDailyMarkAndAdoptedAccounts(): void {
		$this->system = ['zuiddrecht' => ['daily' => true, 'password' => 'Demo-2026!', 'adopt' => ['pieter', 7]]];

		$report = $this->trigger->tick();

		$this->assertSame(['zuiddrecht' => 'queued'], $report);
		$this->assertCount(1, $this->started);
		$this->assertSame(['pieter'], $this->started[0]['adopt']);
		$this->assertSame('Demo-2026!', $this->started[0]['options']->password);
		$this->assertTrue($this->started[0]['options']->daily);
		$this->assertSame('queued', $this->applied()['zuiddrecht']['state']);
		$this->assertStringNotContainsString('Demo-2026!', $this->appValues[ExampleSetConfigTrigger::APPLIED_KEY]);
	}

	public function testARunActiveTooLongIsMarkedFailedAndQueuedAgain(): void {
		$this->system = ['zuiddrecht' => ['daily' => true]];
		$this->trigger->tick();
		$this->active['zuiddrecht']      = true;
		$this->activeSince['zuiddrecht'] = ['startedAt' => (time() - ExampleSetConfigTrigger::ABANDONED_AFTER - 60)];
		$this->runs['zuiddrecht']        = ['state' => 'running'];

		$report = $this->trigger->tick();

		$this->assertSame('failed', json_decode($this->appValues['example_set_run_zuiddrecht'], true)['state']);
		$this->assertSame(['zuiddrecht' => 'queued'], $report);
		$this->assertCount(2, $this->started);
	}

	public function testARunDeadForFortyFiveMinutesIsRetriedNotLeftForTwoHours(): void {
		$this->system = ['zuiddrecht' => ['daily' => true]];
		$this->trigger->tick();
		$this->active['zuiddrecht']      = true;
		$this->activeSince['zuiddrecht'] = ['startedAt' => (time() - 2700)];
		$this->runs['zuiddrecht']        = ['state' => 'running'];

		$report = $this->trigger->tick();

		$run = json_decode($this->appValues['example_set_run_zuiddrecht'], true);
		$this->assertSame('failed', $run['state']);
		$this->assertStringContainsString('memory_limit', $run['error']);
		$this->assertSame(['zuiddrecht' => 'queued'], $report);
		$this->assertLessThanOrEqual(1800, ExampleSetConfigTrigger::ABANDONED_AFTER);
	}

	public function testARunStartedTwentyMinutesAgoIsStillWaitedFor(): void {
		$this->system = ['zuiddrecht' => ['daily' => true]];
		$this->trigger->tick();
		$this->active['zuiddrecht']      = true;
		$this->activeSince['zuiddrecht'] = ['startedAt' => (time() - 1200)];

		$this->trigger->tick();

		$this->assertArrayNotHasKey('example_set_run_zuiddrecht', $this->appValues);
		$this->assertCount(1, $this->started);
	}

	public function testARecentlyStartedRunIsLeftAlone(): void {
		$this->system = ['zuiddrecht' => ['daily' => true]];
		$this->trigger->tick();
		$this->active['zuiddrecht']      = true;
		$this->activeSince['zuiddrecht'] = ['startedAt' => (time() - 60)];

		$this->trigger->tick();

		$this->assertArrayNotHasKey('example_set_run_zuiddrecht', $this->appValues);
		$this->assertCount(1, $this->started);
	}

	public function testAnUnchangedLineQueuesNothing(): void {
		$this->system = ['zuiddrecht' => ['daily' => true]];
		$this->trigger->tick();
		$this->active['zuiddrecht'] = true;

		$this->trigger->tick();
		$this->assertCount(1, $this->started);
	}

	public function testKeyOrderDoesNotChangeTheFingerprint(): void {
		$this->assertSame(
			ExampleSetConfigTrigger::fingerprint(entry: ['daily' => true, 'password' => 'x']),
			ExampleSetConfigTrigger::fingerprint(entry: ['password' => 'x', 'daily' => true])
		);
		$this->assertNotSame(
			ExampleSetConfigTrigger::fingerprint(entry: ['password' => 'x']),
			ExampleSetConfigTrigger::fingerprint(entry: ['password' => 'y'])
		);
	}

	public function testAChangedLineQueuesTheSetAgain(): void {
		$this->system = ['zuiddrecht' => ['password' => 'A']];
		$this->trigger->tick();
		$this->runs['zuiddrecht'] = ['state' => 'done', 'ok' => true];
		$this->trigger->tick();

		$this->system = ['zuiddrecht' => ['password' => 'B']];
		$this->trigger->tick();

		$this->assertCount(2, $this->started);
		$this->assertSame('B', $this->started[1]['options']->password);
	}

	public function testAFinishedRunIsRecordedAsDone(): void {
		$this->system = ['zuiddrecht' => []];
		$this->trigger->tick();
		$this->runs['zuiddrecht'] = ['state' => 'done', 'ok' => true];

		$this->assertSame(['zuiddrecht' => 'done'], $this->trigger->tick());
		$this->assertSame('done', $this->applied()['zuiddrecht']['state']);
	}

	public function testARefusedSetWaitsForAChangedLine(): void {
		$this->system = ['zuiddrecht' => []];
		$this->trigger->tick();
		$this->runs['zuiddrecht'] = ['state' => 'done', 'ok' => false];

		$this->assertSame(['zuiddrecht' => 'refused'], $this->trigger->tick());
		$this->trigger->tick();
		$this->assertCount(1, $this->started);
	}

	public function testARefusedUninstalledSetIsQueuedAgainWhenTheAppsShippingItChange(): void {
		$this->system                 = ['zuiddrecht' => []];
		$this->shipping['zuiddrecht'] = ['openregister', 'dossiq'];
		$this->loaded['zuiddrecht']   = false;
		$this->trigger->tick();
		$this->runs['zuiddrecht'] = ['state' => 'done', 'ok' => false];
		$this->assertSame(['zuiddrecht' => 'refused'], $this->trigger->tick());
		$this->assertSame(['dossiq', 'openregister'], $this->applied()['zuiddrecht']['apps']);

		$this->trigger->tick();
		$this->assertCount(1, $this->started, 'the same apps: the refusal stands');

		$this->shipping['zuiddrecht'] = ['openregister', 'dossiq', 'opencatalogi'];
		$this->assertSame(['zuiddrecht' => 'queued'], $this->trigger->tick());
		$this->assertCount(2, $this->started);
		$this->assertSame('queued', $this->applied()['zuiddrecht']['state']);
	}

	public function testAnInstalledSetWithAPartialRunIsNotQueuedAgainWhenAppsChange(): void {
		$this->system                 = ['zuiddrecht' => []];
		$this->shipping['zuiddrecht'] = ['openregister'];
		$this->trigger->tick();
		$this->runs['zuiddrecht'] = ['state' => 'done', 'ok' => false];
		$this->trigger->tick();

		$this->shipping['zuiddrecht'] = ['openregister', 'opencatalogi'];
		$this->trigger->tick();
		$this->assertCount(1, $this->started, 'an installed set is refreshed daily, not reinstalled');
	}

	public function testAFailedRunIsTriedAgain(): void {
		$this->system = ['zuiddrecht' => []];
		$this->trigger->tick();
		$this->runs['zuiddrecht'] = ['state' => 'failed', 'ok' => false];

		$report = $this->trigger->tick();

		$this->assertSame('queued', $report['zuiddrecht']);
		$this->assertCount(2, $this->started);
	}

	public function testAnAbandonedRunUnderAClearedAppliedRecordIsMarkedFailedAndQueued(): void {
		// The prod state: the applied record no longer says queued (cleared by hand or an older release), the run says running for hours.
		$this->system                    = ['zuiddrecht' => ['daily' => true]];
		$this->active['zuiddrecht']      = true;
		$this->activeSince['zuiddrecht'] = ['startedAt' => (time() - 36000)];
		$this->startOutcomes             = ['busy'];

		$report = $this->trigger->tick();

		$this->assertSame('failed', json_decode($this->appValues['example_set_run_zuiddrecht'], true)['state']);
		$this->assertSame(['zuiddrecht' => 'queued'], $report);
		$this->assertCount(2, $this->started);
		$this->assertSame('queued', $this->applied()['zuiddrecht']['state']);
	}

	public function testABusyAnswerFromALiveRunIsLeftAlone(): void {
		$this->system                    = ['zuiddrecht' => []];
		$this->active['zuiddrecht']      = true;
		$this->activeSince['zuiddrecht'] = ['startedAt' => (time() - 600)];
		$this->startOutcome              = 'busy';

		$this->assertSame(['zuiddrecht' => 'busy'], $this->trigger->tick());
		$this->assertArrayNotHasKey('example_set_run_zuiddrecht', $this->appValues);
		$this->assertCount(1, $this->started);
	}

	public function testABusySetIsTriedOnTheNextTick(): void {
		$this->system       = ['zuiddrecht' => []];
		$this->startOutcome = 'busy';
		$this->assertSame(['zuiddrecht' => 'busy'], $this->trigger->tick());
		$this->assertArrayNotHasKey('zuiddrecht', $this->applied());

		$this->startOutcome = 'queued';
		$this->trigger->tick();
		$this->assertCount(2, $this->started);
	}

	public function testABadEntryDoesNotStallTheOthers(): void {
		$this->system = ['nope' => [], 'boom' => [], 'zuiddrecht' => 'not a map'];
		$this->logger->expects($this->once())->method('warning');
		$this->logger->expects($this->once())->method('error');

		$report = $this->trigger->tick();

		$this->assertSame(['nope' => 'skipped', 'boom' => 'skipped', 'zuiddrecht' => 'queued'], $report);
		$this->active['zuiddrecht'] = true;
		$this->trigger->tick();
		$this->assertCount(2, $this->started);
	}

	/**
	 * Mid-upgrade the app that ships the set is not enabled yet, so the tick
	 * skips it. Once an enabled app ships it, the next tick queues it, though
	 * the config line did not change.
	 */
	public function testASetSkippedWhileNoAppShippedItIsQueuedOnceAnAppShipsIt(): void {
		$this->system = ['nope' => []];
		$this->assertSame(['nope' => 'skipped'], $this->trigger->tick());
		$this->assertSame([], $this->trigger->tick(), 'still not shipped: nothing to retry');

		$this->runs['nope']     = null;
		$this->loaded['nope']   = false;
		$this->shipping['nope'] = ['dossiq'];
		$this->started          = [];
		$this->system           = ['nope' => []];
		// The upgraded app now ships it; the stub still answers unknown-set for
		// `nope`, so look at the attempt, not the outcome.
		$this->trigger->tick();
		$this->assertCount(1, $this->started);
	}

	/**
	 * A skip recorded by the release before skips carried their apps has no
	 * `apps`. It is retried once an enabled app ships the set, as a new skip is.
	 */
	public function testASkipRecordedWithoutAppsIsQueuedOnceAnAppShipsIt(): void {
		$this->system = ['nope' => []];
		$this->appValues[ExampleSetConfigTrigger::APPLIED_KEY] = json_encode(
			['nope' => ['fingerprint' => ExampleSetConfigTrigger::fingerprint(entry: []), 'state' => 'skipped', 'at' => 1]]
		);
		$this->runs['nope']     = null;
		$this->loaded['nope']   = false;
		$this->shipping['nope'] = ['dossiq'];

		$this->trigger->tick();
		$this->assertCount(1, $this->started);
	}

	public function testASkippedSetThatIsInstalledIsNotQueuedAgain(): void {
		$this->system = ['nope' => []];
		$this->trigger->tick();
		$this->runs['nope']   = null;
		$this->loaded['nope'] = true;
		$this->started        = [];

		$this->assertSame([], $this->trigger->tick());
		$this->assertSame([], $this->started);
	}

	/**
	 * A shipped set whose queueing throws is not queued again on every tick:
	 * the apps that ship it did not change.
	 */
	public function testASkipWhileTheSetShipsWaitsForAChangeInItsApps(): void {
		$this->runs['boom']     = null;
		$this->loaded['boom']   = false;
		$this->shipping['boom'] = ['dossiq'];
		$this->system           = ['boom' => []];
		$this->logger->expects($this->once())->method('error');

		$this->assertSame(['boom' => 'skipped'], $this->trigger->tick());
		$this->assertSame([], $this->trigger->tick());
	}

	public function testNoConfigQueuesNothing(): void {
		$this->system = 'garbage';

		$this->assertSame([], $this->trigger->tick());
		$this->assertSame([], $this->started);
		$this->assertArrayNotHasKey(ExampleSetConfigTrigger::APPLIED_KEY, $this->appValues);
	}
}
