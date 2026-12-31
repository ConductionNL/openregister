<?php

/**
 * MagicIndexDescriber: an existing magic-table index is named back to its property, column, kind and flag.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use OCA\OpenRegister\Db\MagicMapper\MagicIndexDescriber;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/magic-table-columns/spec.md
 */
#[UsesTrait(\OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicIndexDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicIndexDescriber::class)]
class MagicIndexDescriberTest extends TestCase {

	/**
	 * Describe the existing indexes of a table for a schema with these properties.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param list<string>         $existing   The index names the table holds.
	 *
	 * @return list<array<string, mixed>> The described indexes.
	 */
	private function describe(array $properties, array $existing): array {
		$schema = new Schema();
		$schema->setProperties($properties);

		return (new MagicIndexDescriber())->describe(
			run: new MagicTableIndexRun(tableName: 'or_t', fullTableName: 'oc_or_t'),
			schema: $schema,
			existing: $existing
		);
	}

	public function testEachKnownSuffixIsDescribedWithItsKindAndFlag(): void {
		$described = $this->describe(
			['title' => ['type' => 'string']],
			[
				'or_t_title_rel_idx',
				'or_t_title_arr_gin_idx',
				'or_t_title_facet_idx',
				'or_t_title_sort_idx',
				'or_t_title_trgm_idx',
				'or_t_title_foldgin_idx',
				'or_t_title_eq_idx',
			]
		);

		$byName = array_column($described, null, 'name');
		$this->assertSame(['kind' => 'gin', 'flag' => 'relation'], array_intersect_key($byName['or_t_title_arr_gin_idx'], ['kind' => 1, 'flag' => 1]));
		$this->assertSame('btree', $byName['or_t_title_rel_idx']['kind']);
		$this->assertSame('relation', $byName['or_t_title_rel_idx']['flag']);
		$this->assertSame('facetable', $byName['or_t_title_facet_idx']['flag']);
		$this->assertSame('btree', $byName['or_t_title_sort_idx']['kind']);
		$this->assertSame('indexed', $byName['or_t_title_sort_idx']['flag']);
		$this->assertSame('trigram', $byName['or_t_title_trgm_idx']['kind']);
		$this->assertSame('searchable', $byName['or_t_title_trgm_idx']['flag']);
		$this->assertSame('trigram', $byName['or_t_title_foldgin_idx']['kind']);
		$this->assertSame('equality', $byName['or_t_title_eq_idx']['kind']);
		$this->assertSame('required', $byName['or_t_title_eq_idx']['flag']);

		foreach ($described as $index) {
			$this->assertSame('title', $index['property']);
			$this->assertSame('title', $index['column']);
		}
	}

	public function testTheLowerIndexTakesItsFlagFromTheProperty(): void {
		$described = $this->describe(
			[
				'plain' => ['type' => 'string'],
				'both' => ['type' => 'string', 'indexed' => true, 'searchable' => true],
				'facet' => ['type' => 'string', 'facetable' => true, 'indexed' => true],
				'found' => ['type' => 'string', 'searchable' => true],
			],
			['or_t_plain_lower_idx', 'or_t_both_lower_idx', 'or_t_facet_lower_idx', 'or_t_found_lower_idx']
		);

		$flags = array_column($described, 'flag', 'name');
		$this->assertNull($flags['or_t_plain_lower_idx']);
		$this->assertSame('indexed', $flags['or_t_both_lower_idx']);
		$this->assertSame('facetable', $flags['or_t_facet_lower_idx']);
		$this->assertSame('searchable', $flags['or_t_found_lower_idx']);
		$this->assertSame('btree', $described[0]['kind']);
	}

	public function testACamelCasePropertyIsMatchedThroughItsSnakeCaseColumn(): void {
		$described = $this->describe(['startDate' => ['type' => 'string']], ['or_t_start_date_sort_idx']);

		$this->assertSame(
			[['name' => 'or_t_start_date_sort_idx', 'property' => 'startDate', 'column' => 'start_date', 'kind' => 'btree', 'flag' => 'indexed']],
			$described
		);
	}

	public function testAnUnknownIndexIsReportedAsOtherWithoutAnOwner(): void {
		$described = $this->describe(['title' => ['type' => 'string']], ['or_t_pkey', 'or_t_title_mystery_idx']);

		$this->assertSame(
			[
				['name' => 'or_t_pkey', 'property' => null, 'column' => null, 'kind' => 'other', 'flag' => null],
				['name' => 'or_t_title_mystery_idx', 'property' => null, 'column' => null, 'kind' => 'other', 'flag' => null],
			],
			$described
		);
	}

	public function testAPropertyWithoutAnArrayConfigurationOwnsNoIndex(): void {
		$described = $this->describe(['loose' => 'string'], ['or_t_loose_sort_idx']);

		$this->assertSame('other', $described[0]['kind']);
		$this->assertNull($described[0]['property']);
	}

	public function testDuplicatesAreDroppedAndTheListIsSortedByName(): void {
		$described = $this->describe(
			['title' => ['type' => 'string']],
			['or_t_title_trgm_idx', 'or_t_a_idx', 'or_t_title_trgm_idx', 'or_t_title_eq_idx']
		);

		$this->assertSame(['or_t_a_idx', 'or_t_title_eq_idx', 'or_t_title_trgm_idx'], array_column($described, 'name'));
	}

	public function testNoExistingIndexesDescribeNothing(): void {
		$this->assertSame([], $this->describe(['title' => ['type' => 'string']], []));
	}
}
