<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\BackgroundJob\ExampleSetRunJob;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminExtras;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminParts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminPorts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminRuntime;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunQueue;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminService;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDailyMarksInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetHardening;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRegistration;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedHooks;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetLock;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
class ExampleSetAdminServiceTest extends TestCase {
	/** @var array<string, string> In-memory app config. */
	private array $config = [];

	private ExampleSetCatalogueInterface&MockObject $catalogue;
	private ExampleSetRecordInterface&MockObject $record;
	private ExampleSetInstallerInterface&MockObject $installer;
	private ExampleSetRemoverInterface&MockObject $remover;
	private IJobList&MockObject $jobs;
	private ExampleSetLock&MockObject $lock;
	private LoggerInterface&MockObject $logger;
	private ExampleSetDailyMarksInterface&MockObject $daily;
	private ExampleSetHardening&MockObject $hardening;
	private ExampleSetRegistration&MockObject $signUp;
	private ExampleSetSeedHooks&MockObject $seeds;
	private ExampleSetAdminService $service;
	private ExampleSetAdminRuntime $runtime;

	protected function setUp(): void {
		$this->config    = [];
		$this->catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$this->catalogue->method('sets')->willReturn(['conduction' => ['openregister'], 'zuiddrecht' => ['decidiq', 'openregister']]);
		$this->catalogue->method('gather')->willReturnCallback(static fn (string $set): array => ['set' => $set, 'title' => $set]);
		$this->record    = $this->createMock(ExampleSetRecordInterface::class);
		$this->installer = $this->createMock(ExampleSetInstallerInterface::class);
		$this->remover   = $this->createMock(ExampleSetRemoverInterface::class);
		$this->jobs      = $this->createMock(IJobList::class);
		$this->lock      = $this->createMock(ExampleSetLock::class);
		$this->lock->method('busy')->willReturn('busy');
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->daily     = $this->createMock(ExampleSetDailyMarksInterface::class);
		$this->hardening = $this->createMock(ExampleSetHardening::class);
		$this->signUp    = $this->createMock(ExampleSetRegistration::class);
		$this->seeds     = $this->createMock(ExampleSetSeedHooks::class);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});

		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'sealed:'.base64_encode($plain));
		$crypto->method('decrypt')->willReturnCallback(static fn (string $sealed): string => (string) base64_decode(substr($sealed, 7)));

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);

		$this->runtime = new ExampleSetAdminRuntime(
			appConfig: $appConfig,
			queue: new ExampleSetRunQueue(jobs: $this->jobs, lock: $this->lock, time: $time),
			crypto: $crypto,
			logger: $this->logger
		);
		$this->service = new ExampleSetAdminService(
			parts: new ExampleSetAdminParts(
				ports: new ExampleSetAdminPorts(catalogue: $this->catalogue, record: $this->record, installer: $this->installer, remover: $this->remover),
				extras: new ExampleSetAdminExtras(daily: $this->daily, hardening: $this->hardening, signUp: $this->signUp, seeds: $this->seeds),
			),
			runtime: $this->runtime,
		);
	}

	public function testSetsListsEveryShippedSetWithItsLoadedState(): void {
		$this->record->method('read')->willReturnCallback(static fn (string $set): array => ($set === 'conduction' ? ['users' => ['a']] : []));
		$this->record->method('isEmpty')->willReturnCallback(static fn (array $record): bool => $record === []);

		$sets = $this->service->sets();

		$this->assertSame(['conduction', 'zuiddrecht'], array_column($sets, 'id'));
		$this->assertTrue($sets[0]['loaded']);
		$this->assertFalse($sets[1]['loaded']);
		$this->assertNull($sets[1]['run']);
		$this->assertSame(['decidiq', 'openregister'], $sets[1]['apps']);
	}

	public function testStartQueuesOneJobAndReleasesTheLock(): void {
		$this->lock->expects($this->once())->method('hold')->with('zuiddrecht')->willReturn(true);
		$this->lock->expects($this->once())->method('release')->with('zuiddrecht');
		$this->jobs->expects($this->once())->method('add')->with(ExampleSetRunJob::class, ['set' => 'zuiddrecht']);

		$outcome = $this->service->startRefreshingInstall(set: 'zuiddrecht', adopt: ['admin', '']);

		$this->assertSame('queued', $outcome['outcome']);
		$this->assertSame('queued', $outcome['run']['state']);
		$this->assertSame(['admin'], $outcome['run']['adopt']);
		$this->assertTrue($outcome['run']['refresh']);
	}

	public function testASecondStartWhileQueuedIsBusyAndQueuesNothing(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->jobs->expects($this->once())->method('add');

		$this->service->start(action: 'install', set: 'conduction', adopt: []);
		$second = $this->service->start(action: 'remove', set: 'conduction', adopt: []);

		$this->assertSame('busy', $second['outcome']);
		$this->assertSame('install', $second['run']['action']);
	}

	public function testStartIsBusyWhenAnotherProcessHoldsTheSet(): void {
		$this->lock->method('hold')->willReturn(false);
		$this->lock->expects($this->never())->method('release');
		$this->jobs->expects($this->never())->method('add');

		$this->assertSame('busy', $this->service->start(action: 'check', set: 'conduction', adopt: [])['outcome']);
	}

	public function testStartRefusesAnUnknownSetOrAction(): void {
		$this->jobs->expects($this->never())->method('add');

		$this->assertSame('unknown-set', $this->service->start(action: 'install', set: 'nope', adopt: [])['outcome']);
		$this->assertSame('unknown-action', $this->service->start(action: 'drop', set: 'conduction', adopt: [])['outcome']);
	}

	public function testStatusIsNullForASetThatNeverRan(): void {
		$this->assertNull($this->service->status(set: 'conduction'));
	}

	public function testRunQueuedInstallSealsPasswordsAndStatusHandsThemOutOnce(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->service->start(action: 'install', set: 'conduction', adopt: ['admin']);
		$this->installer->expects($this->once())->method('install')
			->with($this->callback(static fn (ExampleSetInstallInput $input): bool => $input->adopt === ['admin'] && $input->plan['refresh'] === false))
			->willReturn(['refusals' => [], 'ok' => true, 'passwords' => ['anna' => 'secret1', 'bob' => 'secret2']]);

		$this->service->runQueued(set: 'conduction');

		$this->assertStringNotContainsString('secret1', $this->config['example_set_run_conduction']);
		$first = $this->service->status(set: 'conduction');
		$this->assertSame('done', $first['state']);
		$this->assertTrue($first['ok']);
		$this->assertSame(['anna' => 'secret1', 'bob' => 'secret2'], $first['passwords']);
		$this->assertSame(['anna', 'bob'], $first['newAccounts']);
		$this->assertArrayNotHasKey('passwords', $first['result']);

		$second = $this->service->status(set: 'conduction');
		$this->assertArrayNotHasKey('passwords', $second);
		$this->assertFalse($second['passwordsWaiting']);
	}

	public function testRunQueuedCheckReportsRefusalsAsNotOk(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->service->start(action: 'check', set: 'conduction', adopt: []);
		$this->installer->expects($this->once())->method('check')->willReturn(['refusals' => ['bad value'], 'registers' => [], 'checked' => [], 'checkedChanges' => []]);
		$this->installer->expects($this->never())->method('install');

		$this->service->runQueued(set: 'conduction');

		$run = $this->service->status(set: 'conduction');
		$this->assertSame('done', $run['state']);
		$this->assertFalse($run['ok']);
		$this->assertSame(['bad value'], $run['result']['refusals']);
	}

	public function testRunQueuedRemove(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->service->start(action: 'remove', set: 'conduction', adopt: []);
		$this->remover->expects($this->once())->method('remove')->with('conduction')
			->willReturn(['installed' => true, 'removed' => ['objects' => 3], 'left' => [], 'failed' => []]);

		$this->service->runQueued(set: 'conduction');

		$this->assertTrue($this->service->status(set: 'conduction')['ok']);
	}

	public function testRunQueuedRecordsAFailure(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->service->start(action: 'remove', set: 'conduction', adopt: []);
		$this->remover->method('remove')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('error');

		$this->service->runQueued(set: 'conduction');

		$run = $this->service->status(set: 'conduction');
		$this->assertSame('failed', $run['state']);
		$this->assertSame('database gone', $run['message']);
		$this->assertSame(1000, $run['finishedAt']);
	}

	public function testRunQueuedRecordsThePeakMemoryAndTheLimit(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->service->start(action: 'remove', set: 'conduction', adopt: []);
		$this->remover->method('remove')
			->willReturn(['installed' => true, 'removed' => ['objects' => 3], 'left' => [], 'failed' => []]);

		$this->service->runQueued(set: 'conduction');

		$run = $this->service->status(set: 'conduction');
		$this->assertIsInt($run['peakMemory']);
		$this->assertGreaterThan(0, $run['peakMemory']);
		$this->assertSame((string) ini_get('memory_limit'), $run['memoryLimit']);
	}

	public function testRunQueuedIgnoresASetThatIsNotQueued(): void {
		$this->installer->expects($this->never())->method('install');
		$this->remover->expects($this->never())->method('remove');

		$this->service->runQueued(set: 'conduction');

		$this->assertNull($this->service->status(set: 'conduction'));
	}

	public function testAFinishedRunMayBeFollowedByANewOne(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->remover->method('remove')->willReturn(['installed' => false, 'removed' => [], 'left' => [], 'failed' => []]);
		$this->service->start(action: 'remove', set: 'conduction', adopt: []);
		$this->service->runQueued(set: 'conduction');

		$this->assertSame('queued', $this->service->start(action: 'install', set: 'conduction', adopt: [])['outcome']);
	}

	public function testActiveRunIsNullForASetThatNeverRan(): void {
		$this->assertNull($this->service->activeRun(set: 'conduction'));
	}

	public function testActiveRunShowsAQueuedRunAndIsNullOnceItFinished(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->remover->method('remove')->willReturn(['installed' => false, 'removed' => [], 'left' => [], 'failed' => []]);
		$this->service->start(action: 'remove', set: 'conduction', adopt: []);

		$active = $this->service->activeRun(set: 'conduction');
		$this->assertSame('remove', $active['action']);
		$this->assertSame('queued', $active['state']);
		$this->assertArrayNotHasKey('passwords', $active);

		$this->service->runQueued(set: 'conduction');
		$this->assertNull($this->service->activeRun(set: 'conduction'));
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
	 */
	public function testARunPasswordIsSealedWhileQueuedAndReachesTheInstallerOnly(): void {
		$this->lock->method('hold')->willReturn(true);
		$queued = $this->service->start(action: 'install', set: 'zuiddrecht', adopt: [], options: new ExampleSetRunOptions(password: 'Demo-2026!'));

		$this->assertArrayNotHasKey('password', $queued['run']);
		$this->assertStringNotContainsString('Demo-2026!', $this->config['example_set_run_zuiddrecht']);
		$this->assertArrayNotHasKey('password', $this->service->activeRun(set: 'zuiddrecht'));

		$this->installer->expects($this->once())->method('install')
			->with($this->callback(static fn (ExampleSetInstallInput $input): bool => $input->password === 'Demo-2026!'))
			->willReturn(['refusals' => [], 'ok' => true, 'passwords' => ['pieter' => 'Demo-2026!']]);
		$this->service->runQueued(set: 'zuiddrecht');

		$stored = json_decode($this->config['example_set_run_zuiddrecht'], true);
		$this->assertArrayNotHasKey('password', $stored);
		$this->assertArrayNotHasKey('passwords', $stored);
		$this->assertStringNotContainsString('Demo-2026!', $this->config['example_set_run_zuiddrecht']);
		$this->assertArrayNotHasKey('passwords', $this->service->status(set: 'zuiddrecht'));
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 */
	public function testADailyRunMarksTheSetAfterAnInstallThatWasNotRefused(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->installer->method('install')->willReturn(['refusals' => [], 'ok' => true]);
		$this->daily->expects($this->once())->method('mark')->with('zuiddrecht', true);

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: [], options: new ExampleSetRunOptions(daily: true));
		$this->service->runQueued(set: 'zuiddrecht');
	}

	/**
	 * Without the optional extras a daily install still runs to done: each absent collaborator is skipped.
	 */
	public function testWithoutExtrasADailyRunStillCompletes(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->installer->method('install')->willReturn(['refusals' => [], 'ok' => true]);
		$this->daily->expects($this->never())->method('mark');
		$service = new ExampleSetAdminService(
			parts: new ExampleSetAdminParts(
				ports: new ExampleSetAdminPorts(catalogue: $this->catalogue, record: $this->record, installer: $this->installer, remover: $this->remover),
				extras: new ExampleSetAdminExtras(),
			),
			runtime: $this->runtime,
		);

		$service->start(action: 'install', set: 'zuiddrecht', adopt: [], options: new ExampleSetRunOptions(daily: true));
		$service->runQueued(set: 'zuiddrecht');

		$this->assertSame('done', $service->status(set: 'zuiddrecht')['state']);
	}

	/**
	 * The extras default to absent, and the ports hand on exactly what they were given.
	 */
	public function testTheBundlesHoldWhatTheyAreGiven(): void {
		$extras = new ExampleSetAdminExtras();
		$this->assertNull($extras->daily);
		$this->assertNull($extras->hardening);
		$this->assertNull($extras->signUp);
		$this->assertNull($extras->seeds);

		$ports = new ExampleSetAdminPorts(catalogue: $this->catalogue, record: $this->record, installer: $this->installer, remover: $this->remover);
		$this->assertSame($this->catalogue, $ports->catalogue);
		$this->assertSame($this->record, $ports->record);
		$this->assertSame($this->installer, $ports->installer);
		$this->assertSame($this->remover, $ports->remover);
	}

	public function testARefusedDailyRunMarksNothing(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->installer->method('install')->willReturn(['refusals' => ['bad'], 'ok' => false]);
		$this->daily->expects($this->never())->method('mark');

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: [], options: new ExampleSetRunOptions(daily: true));
		$this->service->runQueued(set: 'zuiddrecht');
	}

	public function testRunOptionsAreReadFromAConfigEntry(): void {
		$options = ExampleSetRunOptions::fromConfigEntry(entry: ['daily' => true, 'password' => 'x']);
		$this->assertSame('x', $options->password);
		$this->assertTrue($options->daily);

		$loose = ExampleSetRunOptions::fromConfigEntry(entry: ['daily' => 'yes', 'password' => 5]);
		$this->assertSame('', $loose->password);
		$this->assertFalse($loose->daily);
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
	 */
	public function testAHardeningInstallRecordsTheAdminsFirstAndHardensAfter(): void {
		$this->lock->method('hold')->willReturn(true);
		$order = [];
		$this->hardening->expects($this->once())->method('recordPlatformAdmins')->willReturnCallback(static function () use (&$order): array {
			$order[] = 'record';
			return ['platform'];
		});
		$this->installer->method('install')->willReturnCallback(static function () use (&$order): array {
			$order[] = 'install';
			return ['refusals' => [], 'ok' => true];
		});
		$this->hardening->expects($this->once())->method('harden')->with('zuiddrecht')->willReturnCallback(static function () use (&$order): array {
			$order[] = 'harden';
			return [];
		});

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: [], options: new ExampleSetRunOptions(hardening: true));
		$this->service->runQueued(set: 'zuiddrecht');

		$this->assertSame(['record', 'install', 'harden'], $order);
	}

	public function testAnInstallWithoutHardeningOnlyRecordsAndARemoveRestores(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->installer->method('install')->willReturn(['refusals' => [], 'ok' => true]);
		$this->remover->method('remove')->willReturn(['installed' => true, 'removed' => [], 'left' => [], 'failed' => []]);
		$this->hardening->expects($this->once())->method('recordPlatformAdmins');
		$this->hardening->expects($this->never())->method('harden');
		$this->hardening->expects($this->once())->method('restore')->with('zuiddrecht');

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
		$this->service->start(action: 'remove', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
	 */
	public function testAnInstallAppliesTheRegistrationBlockAndARemoveRevertsIt(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->installer->method('install')->willReturn(['refusals' => [], 'ok' => true]);
		$this->remover->method('remove')->willReturn(['installed' => true, 'removed' => [], 'left' => [], 'failed' => []]);
		$this->signUp->method('declared')->willReturn(['group' => 'demo-bezoekers']);
		$this->signUp->expects($this->once())->method('apply')->with('zuiddrecht', ['group' => 'demo-bezoekers'])->willReturn('skipped');
		$this->signUp->expects($this->once())->method('revert')->with('zuiddrecht');

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
		$this->assertSame('skipped', $this->service->status(set: 'zuiddrecht')['result']['registration']);

		$this->service->start(action: 'remove', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function testSeedHooksRunWithTheRunPasswordBeforeHardeningAndARemoveRevertsThem(): void {
		$this->lock->method('hold')->willReturn(true);
		$order = [];
		$this->installer->method('install')->willReturn(['refusals' => [], 'ok' => true]);
		$this->remover->method('remove')->willReturn(['installed' => true, 'removed' => [], 'left' => [], 'failed' => []]);
		$this->seeds->expects($this->once())->method('apply')->with('zuiddrecht', $this->anything(), 'demo-pass')->willReturnCallback(static function () use (&$order): array {
			$order[] = 'seeds';
			return ['launchpad' => 'applied'];
		});
		$this->hardening->method('harden')->willReturnCallback(static function () use (&$order): array {
			$order[] = 'harden';
			return [];
		});
		$this->seeds->expects($this->once())->method('revert')->with('zuiddrecht');

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: [], options: new ExampleSetRunOptions(password: 'demo-pass', hardening: true));
		$this->service->runQueued(set: 'zuiddrecht');
		$this->assertSame(['seeds', 'harden'], $order);
		$this->assertSame(['launchpad' => 'applied'], $this->service->status(set: 'zuiddrecht')['result']['seeds']);

		$this->service->start(action: 'remove', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
	}

	/**
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function testAnUnusableSeedHookRefusesTheCheckAndTheInstallBeforeAnythingIsWritten(): void {
		$this->lock->method('hold')->willReturn(true);
		$this->seeds->method('refusals')->willReturn(['launchpad: seed hook X cannot be used']);
		$this->installer->method('check')->willReturn(['refusals' => []]);
		$this->installer->expects($this->never())->method('install');
		$this->hardening->expects($this->never())->method('recordPlatformAdmins');

		$this->service->start(action: 'check', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
		$this->assertSame(['launchpad: seed hook X cannot be used'], $this->service->status(set: 'zuiddrecht')['result']['refusals']);

		$this->service->start(action: 'install', set: 'zuiddrecht', adopt: []);
		$this->service->runQueued(set: 'zuiddrecht');
		$this->assertFalse($this->service->status(set: 'zuiddrecht')['ok']);
	}
}
