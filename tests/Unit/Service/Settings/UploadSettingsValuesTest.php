<?php

/**
 * OpenRegister upload settings value rules: reading a stored block and checking a submitted one
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException;
use OCA\OpenRegister\Kernel\Contracts\UploadSettingsReaderInterface as UploadSettings;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\UploadSettingsValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
class UploadSettingsValuesTest extends TestCase {

	private UploadSettingsValues $values;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->values = new UploadSettingsValues();
	}//end setUp()

	/**
	 * The defaults every unreadable block falls back to.
	 *
	 * @return array{partSizeBytes: int, sessionTtl: string}
	 */
	private static function defaults(): array {
		return ['partSizeBytes' => UploadSettings::DEFAULT_PART_SIZE, 'sessionTtl' => UploadSettings::DEFAULT_SESSION_TTL];
	}//end defaults()

	public function testANonArrayStoredBlockReadsAsTheDefaults(): void {
		$this->assertSame(self::defaults(), $this->values->readableUpload(stored: null));
		$this->assertSame(self::defaults(), $this->values->readableUpload(stored: 'garbage'));
	}//end testANonArrayStoredBlockReadsAsTheDefaults()

	public function testValidStoredValuesAreKept(): void {
		$stored = ['partSizeBytes' => 2097152, 'sessionTtl' => 'PT2H'];

		$this->assertSame(['partSizeBytes' => 2097152, 'sessionTtl' => 'PT2H'], $this->values->readableUpload(stored: $stored));
	}//end testValidStoredValuesAreKept()

	public function testADigitStringPartSizeIsReadAsAnInteger(): void {
		$read = $this->values->readableUpload(stored: ['partSizeBytes' => '5242880']);

		$this->assertSame(5242880, $read['partSizeBytes']);
		$this->assertSame(UploadSettings::DEFAULT_SESSION_TTL, $read['sessionTtl']);
	}//end testADigitStringPartSizeIsReadAsAnInteger()

	public function testOutOfRangePartSizesFallBackToTheDefault(): void {
		foreach ([UploadSettings::MIN_PART_SIZE - 1, UploadSettings::MAX_PART_SIZE + 1, 0, -5, 'abc', 1.5e7] as $bad) {
			$read = $this->values->readableUpload(stored: ['partSizeBytes' => $bad]);
			$this->assertSame(UploadSettings::DEFAULT_PART_SIZE, $read['partSizeBytes']);
		}
	}//end testOutOfRangePartSizesFallBackToTheDefault()

	public function testThePartSizeBoundsAreInclusive(): void {
		$this->assertSame(UploadSettings::MIN_PART_SIZE, $this->values->readableUpload(stored: ['partSizeBytes' => UploadSettings::MIN_PART_SIZE])['partSizeBytes']);
		$this->assertSame(UploadSettings::MAX_PART_SIZE, $this->values->readableUpload(stored: ['partSizeBytes' => UploadSettings::MAX_PART_SIZE])['partSizeBytes']);
	}//end testThePartSizeBoundsAreInclusive()

	public function testAnInvalidSessionTtlFallsBackToTheDefault(): void {
		foreach (['', 'tomorrow', '24 hours', 12, null, ['PT1H']] as $bad) {
			$read = $this->values->readableUpload(stored: ['sessionTtl' => $bad]);
			$this->assertSame(UploadSettings::DEFAULT_SESSION_TTL, $read['sessionTtl']);
		}
	}//end testAnInvalidSessionTtlFallsBackToTheDefault()

	public function testASubmittedBlockWithAValidPartSizeIsStored(): void {
		$stored = $this->values->uploadToStore(
			fileData: [FileSettingsHandler::UPLOAD_KEY => ['partSizeBytes' => 3145728, 'sessionTtl' => 'P1D']],
			stored: []
		);

		$this->assertSame(['partSizeBytes' => 3145728, 'sessionTtl' => 'P1D'], $stored);
	}//end testASubmittedBlockWithAValidPartSizeIsStored()

	public function testASubmittedOutOfRangePartSizeIsRefused(): void {
		$this->expectException(UploadPartSizeOutOfRangeException::class);
		$this->expectExceptionMessage('upload.partSizeBytes must be a whole number of bytes between 1048576 and 104857600.');

		$this->values->uploadToStore(fileData: [FileSettingsHandler::UPLOAD_KEY => ['partSizeBytes' => 10]], stored: []);
	}//end testASubmittedOutOfRangePartSizeIsRefused()

	public function testASubmittedBlockWithoutAPartSizeKeyFallsBackToTheDefault(): void {
		$stored = $this->values->uploadToStore(fileData: [FileSettingsHandler::UPLOAD_KEY => ['sessionTtl' => 'PT3H']], stored: []);

		$this->assertSame(['partSizeBytes' => UploadSettings::DEFAULT_PART_SIZE, 'sessionTtl' => 'PT3H'], $stored);
	}//end testASubmittedBlockWithoutAPartSizeKeyFallsBackToTheDefault()

	public function testWithoutASubmittedBlockTheStoredOneIsKept(): void {
		$stored = $this->values->uploadToStore(
			fileData: ['other' => 1],
			stored: [FileSettingsHandler::UPLOAD_KEY => ['partSizeBytes' => 4194304, 'sessionTtl' => 'PT6H']]
		);

		$this->assertSame(['partSizeBytes' => 4194304, 'sessionTtl' => 'PT6H'], $stored);
	}//end testWithoutASubmittedBlockTheStoredOneIsKept()

	public function testWithNothingAnywhereTheDefaultsAreStored(): void {
		$this->assertSame(self::defaults(), $this->values->uploadToStore(fileData: [], stored: []));
	}//end testWithNothingAnywhereTheDefaultsAreStored()
}//end class
