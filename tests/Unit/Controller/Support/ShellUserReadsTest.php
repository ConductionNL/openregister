<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\SetupStatusReader;
use OCA\OpenRegister\Controller\Support\ShellBootReads;
use OCA\OpenRegister\Controller\Support\ShellUserReads;
use OCA\OpenRegister\Kernel\Contracts\Core\DemoDataServiceInterface;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ShellUserReadsTest extends TestCase {
	private IConfig&MockObject $config;

	private IGroupManager&MockObject $groupManager;

	private IUser&MockObject $user;

	protected function setUp(): void {
		parent::setUp();
		$this->config       = $this->createMock(IConfig::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->user         = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('pieter');
	}

	private function reads(): ShellUserReads {
		return new ShellUserReads(
			$this->config,
			$this->groupManager,
			new SetupStatusReader($this->createMock(IAppConfig::class), $this->createMock(DemoDataServiceInterface::class))
		);
	}

	/**
	 * @param array<string, string> $stored Stored key => value.
	 *
	 * @return void
	 */
	private function stored(array $stored): void {
		$this->config->method('getUserKeys')->willReturn(array_keys($stored));
		$this->config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, $default = '') => ($stored[$key] ?? $default)
		);
	}

	public function testPreferencesCarryTheWalkthroughFirstThenTheStoredPreferences(): void {
		$this->stored(['pref_walkthroughseenversion' => '2.1.0', 'pref_notepad' => 'hi', 'other' => 'x']);

		$entries = $this->reads()->preferences($this->user);

		$this->assertSame(['walkthrough_preferences', 'user_preferences'], array_keys($entries));
		$this->assertSame('2.1.0', $entries['walkthrough_preferences']['seen']);
		$this->assertEquals((object) ['walkthroughseenversion' => '2.1.0', 'notepad' => 'hi'], $entries['user_preferences']['values']);
	}

	public function testPreferencesPastTheCapLeaveOnlyTheWalkthrough(): void {
		$this->stored(['pref_notepad' => str_repeat('a', ShellBootReads::PREFERENCES_MAX_BYTES + 1)]);

		$this->assertSame(['walkthrough_preferences'], array_keys($this->reads()->preferences($this->user)));
	}

	public function testANonAdminGetsNoAdminEntries(): void {
		$this->groupManager->method('isAdmin')->with('pieter')->willReturn(false);

		$this->assertSame([], $this->reads()->adminEntries($this->user));
	}

	public function testAnAdminGetsTheSetupStatus(): void {
		$this->groupManager->method('isAdmin')->with('pieter')->willReturn(true);

		$this->assertSame(['setup_status'], array_keys($this->reads()->adminEntries($this->user)));
	}
}
