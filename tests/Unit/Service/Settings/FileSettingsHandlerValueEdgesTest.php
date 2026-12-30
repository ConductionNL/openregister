<?php

/**
 * FileSettingsHandler: which values count as a threshold or a part size, and which optional anonymisation keys a read adds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\UploadSettingsValues;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[CoversClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileSettingRules::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\EntityPatternSetSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
final class FileSettingsHandlerValueEdgesTest extends TestCase {

	/**
	 * Invoke a private method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$form = new AnonymisationSettingsForm(rules: new FileSettingRules(), stored: []);

		return (new ReflectionMethod(AnonymisationSettingsForm::class, $method))->invokeArgs($form, $args);
	}//end call()

	/**
	 * Values and whether they are a threshold.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function thresholds(): array {
		return [
			'zero'            => [0, true],
			'one'             => [1, true],
			'half'            => [0.5, true],
			'numeric string'  => ['0.25', true],
			'exponent string' => ['1e-1', true],
			'above one'       => [1.5, false],
			'string above'    => ['2', false],
			'negative'        => [-0.1, false],
			'true'            => [true, false],
			'null'            => [null, false],
			'empty string'    => ['', false],
			'word'            => ['high', false],
			'array'           => [[0.5], false],
		];
	}//end thresholds()

	/**
	 * Whether a value is a threshold.
	 *
	 * @param mixed $value    The value
	 * @param bool  $expected Whether it is a threshold
	 *
	 * @return void
	 */
	#[DataProvider('thresholds')]
	public function testIsThreshold(mixed $value, bool $expected): void {
		$this->assertSame($expected, $this->call('isThreshold', [$value]));
	}//end testIsThreshold()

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
	 * A read adds the optional keys only when stored, and reads a stored threshold or falls back to the default.
	 *
	 * @return void
	 */
	public function testReadableAnonymisationKeepsOptionalKeysAbsent(): void {
		$read = $this->call('readableAnonymisation', [['confidenceThreshold' => '0.3']]);

		$this->assertSame(0.3, $read['confidenceThreshold']);
		$this->assertArrayNotHasKey(FileSettingsHandler::REQUIRE_REVIEW_KEY, $read);
		$this->assertArrayNotHasKey('fourEyes', $read);
		$this->assertArrayNotHasKey('originalRetention', $read);
		$this->assertArrayNotHasKey(BackendStatement::SETTINGS_KEY, $read);

		$fallback = $this->call('readableAnonymisation', ['not an array']);
		$this->assertSame($this->call('readableAnonymisation', [[]])['confidenceThreshold'], $fallback['confidenceThreshold']);
		$this->assertNotSame(5.0, $this->call('readableAnonymisation', [['confidenceThreshold' => 5]])['confidenceThreshold']);
	}//end testReadableAnonymisationKeepsOptionalKeysAbsent()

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
