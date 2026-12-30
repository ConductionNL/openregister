<?php

/**
 * Unit test for SearchResultRows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchResultRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchResultRows::class)]
class SearchResultRowsTest extends TestCase {

	/**
	 * The reader under test.
	 *
	 * @var SearchResultRows
	 */
	private SearchResultRows $rows;

	protected function setUp(): void {
		$this->rows = new SearchResultRows();
	}

	public function testUuidOfReadsAnEntityRow(): void {
		$entity = new class {
			public function getUuid(): string {
				return 'abc-1';
			}
		};

		self::assertSame(expected: 'abc-1', actual: $this->rows->uuidOf(row: $entity));
	}

	public function testUuidOfPrefersSelfIdOverIdInAnArrayRow(): void {
		self::assertSame(expected: 'self-id', actual: $this->rows->uuidOf(row: ['@self' => ['id' => 'self-id'], 'id' => 'plain-id']));
		self::assertSame(expected: 'plain-id', actual: $this->rows->uuidOf(row: ['id' => 'plain-id']));
	}

	public function testUuidOfRefusesEmptyAndNonStringIds(): void {
		self::assertNull(actual: $this->rows->uuidOf(row: ['id' => '']));
		self::assertNull(actual: $this->rows->uuidOf(row: ['id' => 7]));
		self::assertNull(actual: $this->rows->uuidOf(row: 'a string'));
		self::assertNull(actual: $this->rows->uuidOf(row: new \stdClass()));
	}

	public function testFirstUuidSkipsRowsWithoutOne(): void {
		$result = ['results' => ['nope', ['id' => ''], ['id' => 'second'], ['id' => 'third']]];

		self::assertSame(expected: 'second', actual: $this->rows->firstUuid(result: $result));
	}

	public function testFirstUuidIsNullWithoutResults(): void {
		self::assertNull(actual: $this->rows->firstUuid(result: []));
		self::assertNull(actual: $this->rows->firstUuid(result: ['results' => [[]]]));
	}

	public function testPayloadsReadEntitiesAndArraysAndDropTheRest(): void {
		$entity = new class {
			public function getObject(): array {
				return ['name' => 'from entity'];
			}
		};

		$payloads = $this->rows->payloads(result: ['results' => [$entity, ['name' => 'array'], 'junk', 5]]);

		self::assertSame(expected: [['name' => 'from entity'], ['name' => 'array']], actual: $payloads);
		self::assertSame(expected: [], actual: $this->rows->payloads(result: []));
	}
}
