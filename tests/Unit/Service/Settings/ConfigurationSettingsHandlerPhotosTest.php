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
use OCP\App\IAppManager;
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
	 *
	 * @return ConfigurationSettingsHandler
	 */
	private function handler(array $stored): ConfigurationSettingsHandler {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($default === '' ? '{}' : $default));
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default = 0): int => $default);
		$appConfig->method('getValueBool')->willReturnCallback(static fn (string $app, string $key, bool $default = false): bool => ($stored[$key] ?? $default));
		$appConfig->method('setValueBool')->willReturnCallback(
			function (string $app, string $key, bool $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$organisations = $this->createMock(originalClassName: TenancyInterface::class);
		$organisations->method('organisationNames')->willReturn([]);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('search')->willReturn([]);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('search')->willReturn([]);

		return new ConfigurationSettingsHandler(
			appConfig: $appConfig,
			directory: new SettingsDirectory(groupManager: $groups, userManager: $users, tenancy: $organisations),
			support: new ConfigurationSettingsSupport(logger: $this->createMock(originalClassName: LoggerInterface::class), appManager: $this->createMock(originalClassName: IAppManager::class))
		);
	}//end handler()
}//end class
