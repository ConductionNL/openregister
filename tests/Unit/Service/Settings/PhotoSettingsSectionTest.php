<?php

/**
 * Unit tests for PhotoSettingsSection.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\PhotoSettingsSection;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The photos block reads the GPS switch and stores it only when a save carries it.
 */
#[CoversClass(PhotoSettingsSection::class)]
final class PhotoSettingsSectionTest extends TestCase {

	/**
	 * The block reads the switch under its key, off by default.
	 *
	 * @return void
	 */
	public function testReadsTheSwitch(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('getValueBool')
			->with('openregister', PhotoSettingsSection::STRIP_GPS_KEY, false)
			->willReturn(true);

		$this->assertSame(expected: ['stripGps' => true], actual: (new PhotoSettingsSection(appConfig: $appConfig))->read());
	}//end testReadsTheSwitch()

	/**
	 * A submitted stripGps is stored as a bool.
	 *
	 * @return void
	 */
	public function testStoresASubmittedSwitch(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('setValueBool')
			->with('openregister', PhotoSettingsSection::STRIP_GPS_KEY, true);

		(new PhotoSettingsSection(appConfig: $appConfig))->store(photos: ['stripGps' => 1]);
	}//end testStoresASubmittedSwitch()

	/**
	 * A save without a photos block, or with one that leaves out stripGps, stores nothing.
	 *
	 * @param mixed $photos The submitted photos section.
	 *
	 * @return void
	 */
	#[DataProvider('savesWithoutTheSwitch')]
	public function testStoresNothingWithoutTheSwitch(mixed $photos): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueBool');

		(new PhotoSettingsSection(appConfig: $appConfig))->store(photos: $photos);
	}//end testStoresNothingWithoutTheSwitch()

	/**
	 * Saves that carry no GPS switch.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function savesWithoutTheSwitch(): array {
		return [
			'no block'       => [null],
			'not an array'   => ['on'],
			'other key only' => [['somethingElse' => true]],
		];
	}//end savesWithoutTheSwitch()
}//end class
