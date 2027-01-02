<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The photo GPS switch is read off by default and stored only when a save names it.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Photos\PhotoExifCache;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsSupport;
use OCA\OpenRegister\Service\Settings\SettingsDirectory;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PhotoGpsSweepJobHandle;
use OCP\App\IAppManager;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ConfigurationSettingsHandler's photos section.
 */
final class ConfigurationSettingsHandlerPhotosTest extends TestCase {

	/**
	 * Every boolean the handler stored, by key.
	 *
	 * @var array<string, bool>
	 */
	private array $stored = [];

	/**
	 * The switch is off unless stored on, under the key PhotoExifCache reads.
	 *
	 * @return void
	 */
	public function testTheGpsSwitchIsReadOffByDefault(): void {
		$this->assertFalse(condition: $this->handler(stored: [])->getSettings()['photos']['stripGps']);
		$this->assertTrue(condition: $this->handler(stored: [PhotoExifCache::STRIP_GPS_KEY => true])->getSettings()['photos']['stripGps']);
	}//end testTheGpsSwitchIsReadOffByDefault()

	/**
	 * A save that names the switch stores it; a save without it leaves it alone.
	 *
	 * @return void
	 */
	public function testASaveStoresTheSwitchOnlyWhenNamed(): void {
		$this->handler(stored: [])->updateSettings(['photos' => ['stripGps' => true]]);
		$this->assertSame(expected: true, actual: ($this->stored[PhotoExifCache::STRIP_GPS_KEY] ?? null));

		$this->stored = [];
		$this->handler(stored: [])->updateSettings(['photos' => []]);
		$this->assertArrayNotHasKey(key: PhotoExifCache::STRIP_GPS_KEY, array: $this->stored);
	}//end testASaveStoresTheSwitchOnlyWhenNamed()

	/**
	 * Turning the switch on queues the sweep once; saving it on again, or off, queues nothing.
	 *
	 * @return void
	 */
	public function testTurningTheSwitchOnQueuesTheGpsSweep(): void {
		$jobs = $this->createMock(type: IJobList::class);
		$jobs->expects($this->once())->method('add')->with(PhotoGpsSweepJobHandle::PHOTO_GPS_SWEEP);
		$this->handler(stored: [], jobs: $jobs)->updateSettings(['photos' => ['stripGps' => true]]);

		$again = $this->createMock(type: IJobList::class);
		$again->expects($this->never())->method('add');
		$this->handler(stored: [PhotoExifCache::STRIP_GPS_KEY => true], jobs: $again)->updateSettings(['photos' => ['stripGps' => true]]);
		$this->handler(stored: [PhotoExifCache::STRIP_GPS_KEY => true], jobs: $again)->updateSettings(['photos' => ['stripGps' => false]]);
		$this->assertFalse(condition: $this->stored[PhotoExifCache::STRIP_GPS_KEY]);
	}//end testTurningTheSwitchOnQueuesTheGpsSweep()

	/**
	 * An empty or unreadable value leaves the switch as it was and queues nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyValueLeavesTheSwitchAlone(): void {
		$jobs = $this->createMock(type: IJobList::class);
		$jobs->expects($this->never())->method('add');
		foreach (['', 'maybe', null] as $value) {
			$this->stored = [];
			$this->handler(stored: [PhotoExifCache::STRIP_GPS_KEY => true], jobs: $jobs)->updateSettings(['photos' => ['stripGps' => $value]]);
			$this->assertArrayNotHasKey(key: PhotoExifCache::STRIP_GPS_KEY, array: $this->stored);
		}
	}//end testAnEmptyValueLeavesTheSwitchAlone()

	/**
	 * A submitted text "false" switches stripping off; a value that is no boolean is not stored.
	 *
	 * @return void
	 */
	public function testTheSwitchIsReadAsABoolean(): void {
		$this->handler(stored: [])->updateSettings(['photos' => ['stripGps' => 'false']]);
		$this->assertSame(expected: false, actual: ($this->stored[PhotoExifCache::STRIP_GPS_KEY] ?? null));

		$this->stored = [];
		$this->handler(stored: [])->updateSettings(['photos' => ['stripGps' => '1']]);
		$this->assertSame(expected: true, actual: ($this->stored[PhotoExifCache::STRIP_GPS_KEY] ?? null));

		foreach (['maybe', ['on'], 2] as $notABoolean) {
			$this->stored = [];
			$this->handler(stored: [])->updateSettings(['photos' => ['stripGps' => $notABoolean]]);
			$this->assertArrayNotHasKey(key: PhotoExifCache::STRIP_GPS_KEY, array: $this->stored);
		}
	}//end testTheSwitchIsReadAsABoolean()

	/**
	 * The handler over an app config holding some booleans.
	 *
	 * @param array<string, bool> $stored The stored booleans.
	 * @param IJobList|null       $jobs   The job list the switch queues the sweep on.
	 *
	 * @return ConfigurationSettingsHandler
	 */
	private function handler(array $stored, ?IJobList $jobs = null): ConfigurationSettingsHandler {
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($default === '' ? '{}' : $default));
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default = 0): int => $default);
		$appConfig->method('getValueBool')->willReturnCallback(static fn (string $app, string $key, bool $default = false): bool => ($stored[$key] ?? $default));
		$appConfig->method('setValueBool')->willReturnCallback(
			function (string $app, string $key, bool $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$organisations = $this->createMock(type: TenancyInterface::class);
		$organisations->method('organisationNames')->willReturn([]);
		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('search')->willReturn([]);
		$users = $this->createMock(type: IUserManager::class);
		$users->method('search')->willReturn([]);

		return new ConfigurationSettingsHandler(
			appConfig: $appConfig,
			directory: new SettingsDirectory(groupManager: $groups, userManager: $users, tenancy: $organisations),
			support: new ConfigurationSettingsSupport(logger: $this->createMock(type: LoggerInterface::class), appManager: $this->createMock(type: IAppManager::class), jobList: $jobs)
		);
	}//end handler()
}//end class
