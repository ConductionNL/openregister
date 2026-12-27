<?php

/**
 * FileSettingsHandler: which values count as a part size, and a threshold refusal passed on unwrapped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\UploadSettingsValues;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Settings\FileSettingsHandler
 * @uses   \OCA\OpenRegister\Service\Settings\AnonymisationSettingValues
 * @uses   \OCA\OpenRegister\Service\Settings\FileSettingsUpdateRefusal
 * @uses   \OCA\OpenRegister\Service\Settings\FileReviewDefault
 * @uses \OCA\OpenRegister\Kernel\Contracts\CapacityPolicy
 * @uses \OCA\OpenRegister\Service\Anonymisation\OfficialsSource
 * @uses \OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource
 * @uses \OCA\OpenRegister\Files\Service\FileSettingRules
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling
 * @uses \OCA\OpenRegister\Service\File\ArchiveBounds
 * @uses \OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser
 * @uses \OCA\OpenRegister\Service\Settings\EntityPatternSetSetting
 */
final class FileSettingsHandlerValueEdgesTest extends TestCase {

	/**
	 * Part sizes and what is kept of them.
	 *
	 * @return array<string, array{0: mixed, 1: int|null}>
	 */
	public static function partSizes(): array {
		return [
			'int in range'      => [2097152, 2097152],
			'digits in range'   => ['2097152', 2097152],
			'lower bound'       => [1048576, 1048576],
			'upper bound'       => [104857600, 104857600],
			'below'             => [1048575, null],
			'above'             => [104857601, null],
			'decimal string'    => ['2097152.0', null],
			'float'             => [2097152.0, null],
			'signed string'     => ['+2097152', null],
			'null'              => [null, null],
			'true'              => [true, null],
		];
	}//end partSizes()

	/**
	 * What is kept of a part size.
	 *
	 * @param mixed    $value    The value
	 * @param int|null $expected The part size kept
	 *
	 * @return void
	 */
	#[DataProvider('partSizes')]
	public function testPartSizeOrNull(mixed $value, ?int $expected): void {
		$this->assertSame($expected, (new UploadSettingsValues())->partSizeOrNull(value: $value));
	}//end testPartSizeOrNull()

	/**
	 * A threshold refusal leaves an update as itself, not wrapped in a storage failure.
	 *
	 * @return void
	 */
	public function testThresholdRefusalIsNotWrapped(): void {
		$handler = new FileSettingsHandler($this->createMock(IAppConfig::class), rules: new FileSettingRules());

		$this->expectException(ConfidenceThresholdOutOfRangeException::class);
		$handler->updateFileSettingsOnly(['anonymisation' => ['confidenceThreshold' => 7]]);
	}//end testThresholdRefusalIsNotWrapped()
}//end class
