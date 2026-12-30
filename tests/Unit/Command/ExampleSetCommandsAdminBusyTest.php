<?php

/**
 * The occ example-set commands refuse a set the admin path holds, and list shows its run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-the-occ-commands-share-the-admin-runs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\ExampleSetAdminBusy;
use OCA\OpenRegister\Command\ExampleSetInstallCommand;
use OCA\OpenRegister\Command\ExampleSetInstallExtras;
use OCA\OpenRegister\Command\ExampleSetInstallServices;
use OCA\OpenRegister\Command\ExampleSetListCommand;
use OCA\OpenRegister\Command\ExampleSetListSources;
use OCA\OpenRegister\Command\ExampleSetRemoveCommand;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(\OCA\OpenRegister\Command\ExampleSetAdminBusy::class)]
#[CoversClass(\OCA\OpenRegister\Command\ExampleSetInstallCommand::class)]
#[CoversClass(\OCA\OpenRegister\Command\ExampleSetRemoveCommand::class)]
#[CoversClass(\OCA\OpenRegister\Command\ExampleSetListCommand::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\ExampleSetInstallExtras::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\ExampleSetInstallServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\ExampleSetListSources::class)]
class ExampleSetCommandsAdminBusyTest extends TestCase {
	private ExampleSetCatalogueInterface&MockObject $catalogue;
	private ExampleSetInstallerInterface&MockObject $installer;
	private ExampleSetRemoverInterface&MockObject $remover;
	private ExampleSetAdminServiceInterface&MockObject $admin;

	protected function setUp(): void {
		parent::setUp();
		$this->catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$this->catalogue->method('gather')->willReturnCallback(static fn (string $set): array => ['set' => $set]);
		$this->catalogue->method('sets')->willReturn(['zuiddrecht' => ['openregister', 'decidiq'], 'kvk' => ['openregister']]);
		$this->installer = $this->createMock(ExampleSetInstallerInterface::class);
		$this->remover   = $this->createMock(ExampleSetRemoverInterface::class);
		$this->admin     = $this->createMock(ExampleSetAdminServiceInterface::class);
	}

	public function testMessageIsNullWithoutAnAdminServiceOrAnActiveRun(): void {
		$this->assertNull(ExampleSetAdminBusy::message(admin: null, set: 'zuiddrecht'));

		$this->admin->method('activeRun')->willReturn(null);
		$this->assertNull(ExampleSetAdminBusy::message(admin: $this->admin, set: 'zuiddrecht'));
	}

	public function testInstallRefusesASetQueuedFromTheWebAndWritesNothing(): void {
		$this->admin->method('activeRun')->with('zuiddrecht')->willReturn(['action' => 'install', 'state' => 'queued']);
		$this->installer->expects($this->never())->method('install');
		$this->installer->expects($this->never())->method('check');

		$tester = new CommandTester(new ExampleSetInstallCommand(services: new ExampleSetInstallServices(catalogue: $this->catalogue, installer: $this->installer), extras: new ExampleSetInstallExtras(admin: $this->admin)));
		$code   = $tester->execute(['set' => 'zuiddrecht']);

		$this->assertSame(1, $code);
		$this->assertStringContainsString('install of example set "zuiddrecht" is queued from the web', $tester->getDisplay());
	}

	public function testCheckIsRefusedTooBecauseCheckWithAdoptWrites(): void {
		$this->admin->method('activeRun')->willReturn(['action' => 'remove', 'state' => 'running']);
		$this->installer->expects($this->never())->method('check');

		$tester = new CommandTester(new ExampleSetInstallCommand(services: new ExampleSetInstallServices(catalogue: $this->catalogue, installer: $this->installer), extras: new ExampleSetInstallExtras(admin: $this->admin)));

		$this->assertSame(1, $tester->execute(['set' => 'zuiddrecht', '--check' => true]));
	}

	public function testRemoveRefusesASetRunningFromTheWeb(): void {
		$this->admin->method('activeRun')->with('kvk')->willReturn(['action' => 'install', 'state' => 'running']);
		$this->remover->expects($this->never())->method('remove');

		$tester = new CommandTester(new ExampleSetRemoveCommand(remover: $this->remover, admin: $this->admin));

		$this->assertSame(1, $tester->execute(['set' => 'kvk']));
		$this->assertStringContainsString('install of example set "kvk" is running from the web', $tester->getDisplay());
	}

	public function testRemoveRunsWhenNothingIsActive(): void {
		$this->admin->method('activeRun')->willReturn(null);
		$this->remover->expects($this->once())->method('remove')->with('kvk')
			->willReturn(['installed' => false, 'removed' => [], 'left' => [], 'failed' => []]);

		$tester = new CommandTester(new ExampleSetRemoveCommand(remover: $this->remover, admin: $this->admin));

		$this->assertSame(0, $tester->execute(['set' => 'kvk']));
	}

	public function testListShowsAWebRunNextToItsSet(): void {
		$record = $this->createMock(ExampleSetRecordInterface::class);
		$record->method('read')->willReturn([]);
		$record->method('isEmpty')->willReturn(true);
		$this->admin->method('activeRun')->willReturnCallback(
			static fn (string $set): ?array => $set === 'kvk' ? ['action' => 'remove', 'state' => 'running'] : null
		);

		$tester = new CommandTester(new ExampleSetListCommand(sources: new ExampleSetListSources(catalogue: $this->catalogue, record: $record), admin: $this->admin));
		$tester->execute([]);
		$display = $tester->getDisplay();

		$this->assertStringContainsString('kvk (not installed, remove running from the web): openregister', $display);
		$this->assertStringContainsString('zuiddrecht (not installed): openregister, decidiq', $display);
	}
}
