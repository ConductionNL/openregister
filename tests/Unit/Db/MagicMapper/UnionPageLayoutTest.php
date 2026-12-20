<?php

/**
 * UnionPageLayoutTest: which rows of a union page are read again in full, and how the page is rebuilt.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\UnionPageLayout;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UnionPageLayout.
 */
class UnionPageLayoutTest extends TestCase {

	/**
	 * A double with a getId().
	 *
	 * @param int $id The id.
	 *
	 * @return object The double.
	 */
	private function withId(int $id): object {
		return new class($id) {
			/**
			 * Constructor.
			 *
			 * @param int $id The id.
			 */
			public function __construct(private int $id) {
			}

			/**
			 * The id.
			 *
			 * @return int The id.
			 */
			public function getId(): int {
				return $this->id;
			}
		};
	}//end withId()

	/**
	 * Batch 0 (1:10) is wide with column `title`; batch 1 (1:20) is metadata-only; a pair without a schema is left out.
	 *
	 * @return UnionPageLayout The layout.
	 */
	private function layout(): UnionPageLayout {
		$layout = new UnionPageLayout();
		$layout->columns[0] = ['title' => []];
		$layout->addPairs(index: 0, batch: [['register' => $this->withId(1), 'schema' => $this->withId(10)], ['register' => $this->withId(1), 'schema' => null]]);
		$layout->columns[1] = null;
		$layout->addPairs(index: 1, batch: [['register' => $this->withId(1), 'schema' => $this->withId(20)]]);

		return $layout;
	}//end layout()

	public function testAPairWithoutASchemaIsLeftOut(): void {
		$this->assertSame(['1:10', '1:20'], array_keys($this->layout()->pairs));
		$this->assertSame('7:', (new UnionPageLayout())->key(registerId: 7, schemaId: null));
	}//end testAPairWithoutASchemaIsLeftOut()

	public function testOnlyRowsOfAWideBatchAreReadAgain(): void {
		$rows = [
			['_id' => 5, '_union_register_id' => 1, '_union_schema_id' => 10],
			['_id' => 6, '_union_register_id' => 1, '_union_schema_id' => 20],
			['_id' => 7, '_union_register_id' => 9, '_union_schema_id' => 99],
			['_id' => 8, '_union_register_id' => 1, '_union_schema_id' => 10],
		];

		$this->assertSame([0 => ['1:10' => [5, 8]]], $this->layout()->wantedIds(rows: $rows));
	}//end testOnlyRowsOfAWideBatchAreReadAgain()

	public function testThePageKeepsItsOrderDropsAGoneRowAndRebuildsTheWideOnes(): void {
		$rows = [
			['_id' => 6, '_union_register_id' => 1, '_union_schema_id' => 20, 'kept' => true],
			['_id' => 5, '_union_register_id' => 1, '_union_schema_id' => 10, '_search_score' => 0.5],
			['_id' => 8, '_union_register_id' => 1, '_union_schema_id' => 10],
		];
		$full = ['1:10' => ['5' => ['_id' => 5, 'title' => 'Five', 'extra' => 'x']]];

		$page = $this->layout()->pageInFull(rows: $rows, full: $full);

		$this->assertCount(2, $page);
		$this->assertSame($rows[0], $page[0]);
		$this->assertSame(5, $page[1]['_id']);
		$this->assertSame('Five', $page[1]['title']);
		$this->assertArrayNotHasKey('extra', $page[1]);
		$this->assertSame(1, $page[1]['_union_register_id']);
		$this->assertSame(10, $page[1]['_union_schema_id']);
		$this->assertSame(0.5, $page[1]['_search_score']);
	}//end testThePageKeepsItsOrderDropsAGoneRowAndRebuildsTheWideOnes()
}//end class
