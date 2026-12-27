<?php

/**
 * FileSettingsUpdateRefusal: which failures of a file settings update refuse a value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Exception\UnknownMaskFormException;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException;
use OCA\OpenRegister\Service\Settings\FileSettingsUpdateRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * @covers \OCA\OpenRegister\Service\Settings\FileSettingsUpdateRefusal
 */
final class FileSettingsUpdateRefusalTest extends TestCase {

	/**
	 * Every refusal the update passes on unchanged.
	 *
	 * @return array<string, array{0: class-string<Throwable>}>
	 */
	public static function refusals(): array {
		return [
			'threshold'       => [ConfidenceThresholdOutOfRangeException::class],
			'pattern set'     => [UnknownPatternSetException::class],
			'mask form'       => [UnknownMaskFormException::class],
			'part size'       => [UploadPartSizeOutOfRangeException::class],
			'register purpose' => [PersonRegisterPurposeMissingException::class],
		];
	}//end refusals()

	/**
	 * A refused value is a refusal.
	 *
	 * @param class-string<Throwable> $class The exception class.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusedValueIsARefusal(string $class): void {
		$exception = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

		$this->assertTrue((new FileSettingsUpdateRefusal())->isRefusal(exception: $exception));
	}//end testARefusedValueIsARefusal()

	/**
	 * A failure to store, or any other error, is not a refusal.
	 *
	 * @return void
	 */
	public function testOtherFailuresAreNotRefusals(): void {
		$refusal = new FileSettingsUpdateRefusal();

		$this->assertFalse($refusal->isRefusal(exception: new RuntimeException('database gone')));
		$this->assertFalse($refusal->isRefusal(exception: new Exception('anything')));
		$this->assertFalse($refusal->isRefusal(exception: new InvalidArgumentException('review default')));
	}//end testOtherFailuresAreNotRefusals()
}//end class
