<?php

/**
 * The column table BagExtractReader reads from bag-extract-columns.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Bag
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Bag;

use OCA\OpenRegister\Service\Bag\BagExtractReader;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the table moved out of BagExtractReader unchanged, no capability of its own
 */
class BagExtractColumnTableTest extends TestCase {

	/**
	 * Read the column table through the reader's own reader.
	 *
	 * @return array<string, string> The table.
	 */
	private static function columns(): array {
		$reader = new ReflectionMethod(BagExtractReader::class, 'columnTable');

		return $reader->invoke(null, 'columns');
	}

	public function testEveryAcceptedColumnIsLowercaseAndFillsOneOfTheTenProperties(): void {
		$properties = [
			'adresseerbaarObject',
			'huisletter',
			'huisnummer',
			'huisnummertoevoeging',
			'identificatie',
			'openbareRuimteNaam',
			'postcode',
			'status',
			'typeAdresseerbaarObject',
			'woonplaatsNaam',
		];

		$this->assertCount(22, self::columns());
		foreach (self::columns() as $column => $property) {
			$this->assertSame(strtolower($column), $column);
			$this->assertContains($property, $properties, $column);
		}
		$this->assertSame($properties, array_values(array_unique(array_merge($properties, self::columns()))));
	}

	public function testEveryPropertyIsAlsoAcceptedUnderItsOwnName(): void {
		foreach (array_unique(self::columns()) as $property) {
			$this->assertSame($property, self::columns()[strtolower($property)] ?? null, $property);
		}
	}

	public function testAnAliasedColumnFillsItsProperty(): void {
		$data = BagExtractReader::mapRecord(['Nummeraanduiding_Identificatie' => ' 0363200000123456 ', 'HUISNUMMER' => '12']);

		$this->assertSame('0363200000123456', $data['identificatie']);
		$this->assertSame('12', $data['huisnummer']);
	}
}
