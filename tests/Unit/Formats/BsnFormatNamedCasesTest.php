<?php

declare(strict_types=1);

/**
 * BsnFormat named-case Unit Tests.
 *
 * The seven named cases of the unit-test-coverage spec's format scenario, in one data provider:
 * only a nine-digit number that passes the eleven-proof is a BSN.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\BsnFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BsnFormat over the spec's named cases.
 */
class BsnFormatNamedCasesTest extends TestCase {

	/**
	 * The spec's named cases with whether each is a BSN.
	 *
	 * A short input is left-padded with zeros before the check (see BsnFormatTest), so
	 * `too_short` uses one whose padded form fails the eleven-proof, and `too_long` is a valid BSN
	 * with a zero appended, which only the length check refuses.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function namedCases(): array {
		return [
			'valid_bsn'        => ['111222333', true],
			'invalid_checksum' => ['123456789', false],
			'too_short'        => ['1', false],
			'too_long'         => ['1112223330', false],
			'non_numeric'      => ['abcdefghi', false],
			'empty_string'     => ['', false],
			'null_input'       => [null, false],
		];
	}//end namedCases()

	/**
	 * Each named case validates as the spec says.
	 *
	 * @param mixed $input    The value validated.
	 * @param bool  $expected Whether it is a BSN.
	 *
	 * @return void
	 */
	#[DataProvider('namedCases')]
	public function testEachNamedCaseValidatesAsTheSpecSays(mixed $input, bool $expected): void {
		$this->assertSame($expected, (new BsnFormat())->validate($input));
	}//end testEachNamedCaseValidatesAsTheSpecSays()
}//end class
