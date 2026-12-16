<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ExportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Characterises how the export writes UUID references as names, and which
 * property values it masks.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportServiceUuidNamesTest extends TestCase {
	private const NAMES = ['u1' => 'Alpha', 'u2' => 'Beta'];

	/**
	 * @return array<string, array{mixed, string|null}>
	 */
	public static function values(): array {
		return [
			'null stays null'                     => [null, null],
			'known uuid reads as its name'        => ['u1', 'Alpha'],
			'unknown uuid reads as itself'        => ['u9', 'u9'],
			'json list drops empty strings'       => ['["u1","","u2"]', '["Alpha","Beta"]'],
			'json scalar string is one reference' => ['"u1"', '"u1"'],
			'array mixes names and scalars'       => [['u1', 'u9', 3], '["Alpha","u9","3"]'],
			'integer is written as text'          => [5, '5'],
			'boolean is written as text'          => [true, 'true'],
		];
	}//end values()

	#[DataProvider('values')]
	public function testResolveUuidsToNames(mixed $value, ?string $expected): void {
		$service = (new ReflectionClass(ExportService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($service, 'resolveUuidsToNames');

		$this->assertSame($expected, $method->invoke($service, $value, self::NAMES));
	}//end testResolveUuidsToNames()

	/**
	 * @return array<string, array{string, mixed, bool}>
	 */
	public static function maskCases(): array {
		return [
			'explicit column with a value'  => ['bsn', '123456782', true],
			'explicit column, empty string' => ['bsn', '', false],
			'explicit column, null'         => ['bsn', null, false],
			'explicit column, zero'         => ['bsn', 0, true],
			'ordinary column'               => ['name', 'Alpha', false],
		];
	}//end maskCases()

	#[DataProvider('maskCases')]
	public function testIsMaskedValue(string $header, mixed $value, bool $expected): void {
		$service = (new ReflectionClass(ExportService::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty($service, 'maskedColumns'))->setValue($service, ['bsn' => true]);
		$method = new ReflectionMethod($service, 'isMaskedValue');

		$this->assertSame($expected, $method->invoke($service, $header, $value));
	}//end testIsMaskedValue()
}//end class
