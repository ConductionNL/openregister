<?php

/**
 * Untyped Property Filter Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\ComparableFilterValue;
use OCA\OpenRegister\Db\MagicMapper\UntypedProperty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Search and facets read an untyped property's column as the JSON it holds.
 */
#[CoversClass(UntypedProperty::class)]
#[CoversClass(ComparableFilterValue::class)]
class UntypedPropertyFilterTest extends TestCase {
	public static function filterValues(): array {
		return [
			'boolean word true'    => ['true', 'true'],
			'boolean word false'   => ['false', 'false'],
			'php true'             => [true, 'true'],
			'php false'            => [false, 'false'],
			'integer'              => [12, '12'],
			'numeric string'       => ['-3.5', '-3.5'],
			'date string'          => ['2024-11-01', '"2024-11-01"'],
			'plain string'         => ['open', '"open"'],
			'string with a quote'  => ['a"b', '"a\"b"'],
			'unicode string'       => ['é', '"é"'],
		];
	}//end filterValues()

	#[DataProvider('filterValues')]
	public function testAFilterValueIsComparedAsTheJsonTextItMatches(mixed $value, string $expected): void {
		$this->assertSame($expected, UntypedProperty::filterText($value));
		$this->assertSame($expected, (new ComparableFilterValue())->of($value, 'untyped'));
	}//end testAFilterValueIsComparedAsTheJsonTextItMatches()

	public function testAListOfFilterValuesIsComparedValueByValue(): void {
		$this->assertSame(
			['true', '"2024-11-01"'],
			(new ComparableFilterValue())->of(['true', '2024-11-01'], 'untyped')
		);
	}//end testAListOfFilterValuesIsComparedValueByValue()

	public function testANonScalarFilterValueIsLeftAlone(): void {
		$this->assertNull(UntypedProperty::filterText(null));
	}//end testANonScalarFilterValueIsLeftAlone()

	public static function storedTexts(): array {
		return [
			'true'        => ['true', 'true'],
			'false'       => ['false', 'false'],
			'date string' => ['"2024-11-01"', '2024-11-01'],
			'number'      => ['12', '12'],
			'json null'   => ['null', null],
			'not json'    => ['{oops', null],
		];
	}//end storedTexts()

	#[DataProvider('storedTexts')]
	public function testAFacetBucketKeyIsTheValueTheJsonTextHolds(string $text, ?string $expected): void {
		$this->assertSame($expected, UntypedProperty::facetKey($text));
	}//end testAFacetBucketKeyIsTheValueTheJsonTextHolds()

	public function testAStoredValueAndItsFilterTextAgree(): void {
		foreach ([true, false, '2024-11-01', 7] as $value) {
			$stored = UntypedProperty::stored($value);
			$this->assertSame($stored, UntypedProperty::filterText($value));
		}
	}//end testAStoredValueAndItsFilterTextAgree()

	public function testAnUntypedColumnIsCompareAsTextOnEveryPlatform(): void {
		$this->assertSame('t.lts::text', UntypedProperty::textCast('t.lts', true));
		$this->assertSame('CAST(t.lts AS CHAR)', UntypedProperty::textCast('t.lts', false));
	}//end testAnUntypedColumnIsCompareAsTextOnEveryPlatform()

	public function testAPropertyIsReadAsUntypedOnlyWhenItDeclaresNoType(): void {
		$this->assertSame('untyped', UntypedProperty::readType(['title' => 'LTS']));
		$this->assertSame('integer', UntypedProperty::readType(['type' => 'integer']));
		$this->assertSame('string', UntypedProperty::readType(['format' => 'date']));
		$this->assertSame('string', UntypedProperty::readType('x'));
	}//end testAPropertyIsReadAsUntypedOnlyWhenItDeclaresNoType()
}//end class
