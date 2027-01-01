<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Edepot\MdtoBestandGenerator;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The bestand generator names every missing or malformed input of every file,
 * prefixed by the file's index, before it writes anything.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-mdto-generator-must-report-the-limits-of-its-own-validation
 */
#[CoversClass(MdtoBestandGenerator::class)]
#[UsesClass(MdtoDocumentWriter::class)]
final class MdtoBestandMissingInputsTest extends TestCase {

	/**
	 * @return array{name: string, size: int, format: string, checksum: string, checksumDate: string}
	 */
	private static function file(): array {
		return [
			'name' => 'besluit.pdf',
			'size' => 2048,
			'format' => 'application/pdf',
			'checksum' => str_repeat('ab', 32),
			'checksumDate' => '2026-12-05T10:00:00+01:00',
		];
	}//end file()

	/**
	 * @param array<int|string, mixed> $files
	 *
	 * @return list<string>
	 */
	private static function missing(array $files): array {
		return (new MdtoBestandGenerator(new MdtoDocumentWriter()))->missingInputs(files: $files);
	}//end missing()

	public function testCompleteFilesMissNothing(): void {
		$this->assertSame([], self::missing([]));
		$this->assertSame([], self::missing([self::file(), ['size' => '0', 'checksum' => strtoupper(str_repeat('ab', 32))] + self::file()]));
	}//end testCompleteFilesMissNothing()

	public function testAnEmptyFileMissesEverythingInOrder(): void {
		$this->assertSame(
			[
				'file[0].name',
				'file[0].format',
				'file[0].size (a non-negative integer)',
				'file[0].checksum (a SHA-256)',
				'file[0].checksumDate (an xsd:dateTime)',
			],
			self::missing([[]])
		);
	}//end testAnEmptyFileMissesEverythingInOrder()

	public function testEachFileIsNamedByItsOwnIndex(): void {
		$this->assertSame(
			['file[1].name', 'file[scan].format'],
			self::missing([self::file(), ['name' => ''] + self::file(), 'scan' => ['format' => ''] + self::file()])
		);
	}//end testEachFileIsNamedByItsOwnIndex()

	/**
	 * @return array<string, array{0: string, 1: mixed, 2: string}>
	 */
	public static function malformed(): array {
		return [
			'a negative size' => ['size', -1, 'size (a non-negative integer)'],
			'a fractional size' => ['size', '1.5', 'size (a non-negative integer)'],
			'a size with a unit' => ['size', '2 KB', 'size (a non-negative integer)'],
			'an empty size' => ['size', '', 'size (a non-negative integer)'],
			'a size with a trailing newline' => ['size', "12\n", 'size (a non-negative integer)'],
			'a short checksum' => ['checksum', str_repeat('a', 63), 'checksum (a SHA-256)'],
			'a long checksum' => ['checksum', str_repeat('a', 65), 'checksum (a SHA-256)'],
			'a non-hex checksum' => ['checksum', str_repeat('a', 63) . 'g', 'checksum (a SHA-256)'],
			'a checksum with a trailing newline' => ['checksum', str_repeat('a', 64) . "\n", 'checksum (a SHA-256)'],
			'a prefixed checksum' => ['checksum', 'sha256:' . str_repeat('a', 64), 'checksum (a SHA-256)'],
			'a date only' => ['checksumDate', '2026-12-05', 'checksumDate (an xsd:dateTime)'],
			'a space for the T' => ['checksumDate', '2026-12-05 10:00:00', 'checksumDate (an xsd:dateTime)'],
			'no seconds' => ['checksumDate', '2026-12-05T10:00', 'checksumDate (an xsd:dateTime)'],
			'an offset without colon' => ['checksumDate', '2026-12-05T10:00:00+0100', 'checksumDate (an xsd:dateTime)'],
			'a date-time with a trailing newline' => ['checksumDate', "2026-12-05T10:00:00Z\n", 'checksumDate (an xsd:dateTime)'],
			'a timestamp' => ['checksumDate', 1796515200, 'checksumDate (an xsd:dateTime)'],
		];
	}//end malformed()

	#[DataProvider('malformed')]
	public function testAMalformedInputIsNamed(string $key, mixed $value, string $input): void {
		$this->assertSame(['file[0].' . $input], self::missing([[$key => $value] + self::file()]));
	}//end testAMalformedInputIsNamed()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function dateTimes(): array {
		return [
			'UTC' => ['2026-12-05T09:00:00Z'],
			'no zone' => ['2026-12-05T09:00:00'],
			'fractional seconds' => ['2026-12-05T09:00:00.123456+01:00'],
			'a negative offset' => ['2026-12-05T04:00:00-05:00'],
			'a five-digit year' => ['12026-12-05T09:00:00Z'],
		];
	}//end dateTimes()

	#[DataProvider('dateTimes')]
	public function testAnXsdDateTimeIsAccepted(string $value): void {
		$this->assertSame([], self::missing([['checksumDate' => $value] + self::file()]));
	}//end testAnXsdDateTimeIsAccepted()
}//end class
