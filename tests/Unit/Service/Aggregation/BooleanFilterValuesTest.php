<?php

/**
 * Unit tests for BooleanFilterValues: a boolean property's query-string value read as a boolean.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace Unit\Service\Aggregation;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\BooleanFilterValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Only properties the schema types as boolean are read, only the four
 * spellings are turned into booleans, and the null checks stay as they are.
 *
 * @spec openspec/changes/aggregation-boolean-filters/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
 */
#[CoversClass(BooleanFilterValues::class)]
#[UsesClass(Schema::class)]
class BooleanFilterValuesTest extends TestCase {
	/**
	 * A schema with a boolean, a nullable boolean, a string and a number.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'isDraft'  => ['type' => 'boolean'],
				'archived' => ['type' => ['boolean', 'null']],
				'code'     => ['type' => 'string'],
				'amount'   => ['type' => 'integer'],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * Each filter in, the filter out.
	 *
	 * @return array<string, array{0: array, 1: array}>
	 */
	public static function filters(): array {
		return [
			'true and false'          => [['isDraft' => 'true'], ['isDraft' => true]],
			'false'                   => [['isDraft' => 'false'], ['isDraft' => false]],
			'1 and 0'                 => [['isDraft' => '1', 'archived' => '0'], ['isDraft' => true, 'archived' => false]],
			'int 1'                   => [['isDraft' => 1], ['isDraft' => true]],
			'any case and spaces'     => [['isDraft' => ' TRUE '], ['isDraft' => true]],
			'a real boolean stays'    => [['isDraft' => false], ['isDraft' => false]],
			'a list is read per item' => [['isDraft' => ['true', 'false']], ['isDraft' => [true, false]]],
			'operator map'            => [['isDraft' => ['ne' => 'false', 'in' => ['1']]], ['isDraft' => ['ne' => false, 'in' => [true]]]],
			'isnull stays'            => [['isDraft' => ['isnull' => 'true']], ['isDraft' => ['isnull' => 'true']]],
			'IS NULL stays'           => [['isDraft' => 'IS NULL'], ['isDraft' => 'IS NULL']],
			'other text stays'        => [['isDraft' => 'yes'], ['isDraft' => 'yes']],
			'a string property stays' => [['code' => 'true'], ['code' => 'true']],
			'a number stays'          => [['amount' => '1'], ['amount' => '1']],
			'an unknown key stays'    => [['nope' => 'false'], ['nope' => 'false']],
			'empty'                   => [[], []],
		];
	}//end filters()

	/**
	 * The filter comes back with the boolean spellings of boolean properties read.
	 *
	 * @param array $filter   The filter in.
	 * @param array $expected The filter out.
	 *
	 * @return void
	 */
	#[DataProvider('filters')]
	public function testReadsBooleanSpellings(array $filter, array $expected): void {
		$this->assertSame($expected, BooleanFilterValues::read(filter: $filter, schema: $this->schema()));
	}//end testReadsBooleanSpellings()

	/**
	 * A schema without properties leaves the filter alone.
	 *
	 * @return void
	 */
	public function testASchemaWithoutPropertiesChangesNothing(): void {
		$this->assertSame(['isDraft' => 'false'], BooleanFilterValues::read(filter: ['isDraft' => 'false'], schema: new Schema()));
	}//end testASchemaWithoutPropertiesChangesNothing()
}//end class
