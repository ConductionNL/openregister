<?php

/**
 * MagicSearchTablesTest: the magic search's name lists are read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The lists MagicSearchHandler kept as constants, now beside MagicSearchTables.
 */
class MagicSearchTablesTest extends TestCase {

	/**
	 * Each list and the sha256 of the JSON of the constant it replaced.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function golden(): array {
		return [
			'sortableMetadataColumns' => ['sortableMetadataColumns', 'ac8ef3953d3daff82af4efd1b04d2040a4437c12978cf0570d4e9ae2c0dbedc9'],
			'rowMetadataKinds'        => ['rowMetadataKinds', 'f43c22968590dfd6b073f8a9037f80692638bf752ae7cf7a8feb1372cadf7fb1'],
			'metadataPathRoots'       => ['metadataPathRoots', '406a76dc1f51ea4089cc6c7e04731b0417a5478708a401ecf6e34e46b27448c2'],
			'metadataColumns'         => ['metadataColumns', 'ccb26cb71420f9a4cc8432a3ae448f45cb1643ad9b2d65e64f0d6f0baa63ab89'],
		];
	}//end golden()

	/**
	 * A list equals the constant it replaced, value for value and in order.
	 *
	 * @param string $name The list.
	 * @param string $hash The sha256 of the constant's JSON.
	 *
	 * @return void
	 */
	#[DataProvider('golden')]
	public function testAListEqualsTheConstantItReplaced(string $name, string $hash): void {
		$json = json_encode(value: MagicSearchTables::get(name: $name), flags: JSON_THROW_ON_ERROR);
		$this->assertSame(expected: $hash, actual: hash(algo: 'sha256', data: $json));
	}//end testAListEqualsTheConstantItReplaced()

	/**
	 * The reserved parameters are the 42 of the old constant without the two lens parameters.
	 *
	 * @return void
	 */
	public function testReservedParamsLeaveTheLensParametersToTheirClasses(): void {
		$reserved = MagicSearchTables::get(name: 'reservedParams');

		$this->assertCount(expectedCount: 42, haystack: $reserved);
		$this->assertNotContains(needle: '_drafts', haystack: $reserved);
		$this->assertNotContains(needle: '_preserved', haystack: $reserved);
		$this->assertSame(expected: ['_limit', '_offset', '_page'], actual: array_slice(array: $reserved, offset: 0, length: 3));
		$this->assertContains(needle: '_fuzzy', haystack: $reserved);
	}//end testReservedParamsLeaveTheLensParametersToTheirClasses()

	/**
	 * Every metadata column the search knows is a column the magic table defines.
	 *
	 * @return void
	 */
	public function testEveryKnownMetadataColumnIsDefined(): void {
		$defined = array_keys(MagicMetadataColumns::all());

		$this->assertSame(expected: [], actual: array_values(array_diff(MagicSearchTables::get(name: 'metadataColumns'), $defined)));
		$this->assertSame(expected: [], actual: array_values(array_diff(MagicSearchTables::get(name: 'sortableMetadataColumns'), $defined)));
	}//end testEveryKnownMetadataColumnIsDefined()

	/**
	 * Every row metadata kind is one the row reader knows how to store.
	 *
	 * @return void
	 */
	public function testEveryRowMetadataKindIsKnown(): void {
		$kinds = array_unique(array_values(MagicSearchTables::get(name: 'rowMetadataKinds')));

		$this->assertSame(expected: [], actual: array_values(array_diff($kinds, ['scalar', 'datetime', 'deleted', 'float', 'json', 'json-or-null'])));
		$this->assertSame(expected: 'datetime', actual: MagicSearchTables::get(name: 'rowMetadataKinds')['created']);
	}//end testEveryRowMetadataKindIsKnown()
}//end class
