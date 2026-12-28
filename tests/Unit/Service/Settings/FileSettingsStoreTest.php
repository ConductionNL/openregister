<?php

/**
 * FileSettingsStore: the file settings JSON and the OpenAnonymiser password in app config.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\FileSettingsStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileSettingsStore::class)]
final class FileSettingsStoreTest extends TestCase {

	/**
	 * The stored app config, by key.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	/**
	 * Keys written with the sensitive flag.
	 *
	 * @var array<int, string>
	 */
	private array $sensitive = [];

	/**
	 * A store over an in-memory app config.
	 *
	 * @return FileSettingsStore
	 */
	private function store(): FileSettingsStore {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->values[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->assertSame('openregister', $app);
				$this->values[$key] = $value;
				if ($sensitive === true) {
					$this->sensitive[] = $key;
				}

				return true;
			}
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->values[$key]);
			}
		);

		return new FileSettingsStore(appConfig: $appConfig);
	}//end store()

	/**
	 * Nothing stored reads as an empty string and an empty array.
	 *
	 * @return void
	 */
	public function testNothingStoredReadsEmpty(): void {
		$this->assertSame('', $this->store()->raw());
		$this->assertSame([], $this->store()->stored());
	}//end testNothingStoredReadsEmpty()

	/**
	 * Stored JSON that is not an object reads as no settings.
	 *
	 * @return void
	 */
	public function testJsonThatIsNoObjectReadsAsNoSettings(): void {
		$this->values['fileManagement'] = '"text"';
		$this->assertSame([], $this->store()->stored());

		$this->values['fileManagement'] = '{broken';
		$this->assertSame([], $this->store()->stored());
	}//end testJsonThatIsNoObjectReadsAsNoSettings()

	/**
	 * Saved settings read back under the fileManagement key, not as a sensitive value.
	 *
	 * @return void
	 */
	public function testSavedSettingsReadBack(): void {
		$this->store()->save(settings: ['batchSize' => 25, 'upload' => ['partSize' => 5]]);

		$this->assertSame('{"batchSize":25,"upload":{"partSize":5}}', $this->values['fileManagement']);
		$this->assertSame(['batchSize' => 25, 'upload' => ['partSize' => 5]], $this->store()->stored());
		$this->assertSame([], $this->sensitive);
	}//end testSavedSettingsReadBack()

	/**
	 * A submitted password is stored sensitive, under its own key, and read back.
	 *
	 * @return void
	 */
	public function testASubmittedPasswordIsStoredSensitive(): void {
		$this->assertFalse($this->store()->hasPassword());

		$this->store()->storePassword(fileData: ['openAnonymiserPassword' => 's3cret']);

		$this->assertSame('s3cret', $this->store()->password());
		$this->assertTrue($this->store()->hasPassword());
		$this->assertSame(['openAnonymiserPassword'], $this->sensitive);
		$this->assertArrayNotHasKey('fileManagement', $this->values);
	}//end testASubmittedPasswordIsStoredSensitive()

	/**
	 * A write without the password, or with one that is no string, keeps the stored one.
	 *
	 * @return void
	 */
	public function testAWriteWithoutAStringPasswordKeepsTheStoredOne(): void {
		$this->values['openAnonymiserPassword'] = 'kept';

		$this->store()->storePassword(fileData: ['batchSize' => 10]);
		$this->store()->storePassword(fileData: ['openAnonymiserPassword' => null]);
		$this->store()->storePassword(fileData: ['openAnonymiserPassword' => 1234]);

		$this->assertSame('kept', $this->store()->password());
		$this->assertSame([], $this->sensitive);
	}//end testAWriteWithoutAStringPasswordKeepsTheStoredOne()

	/**
	 * An empty password clears the stored one.
	 *
	 * @return void
	 */
	public function testAnEmptyPasswordClearsTheStoredOne(): void {
		$this->values['openAnonymiserPassword'] = 'old';

		$this->store()->storePassword(fileData: ['openAnonymiserPassword' => '']);

		$this->assertArrayNotHasKey('openAnonymiserPassword', $this->values);
		$this->assertFalse($this->store()->hasPassword());
	}//end testAnEmptyPasswordClearsTheStoredOne()
}//end class
