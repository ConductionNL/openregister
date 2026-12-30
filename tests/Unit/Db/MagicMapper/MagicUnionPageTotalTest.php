<?php

/**
 * The total a cross-schema UNION page tells on its own.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/a-search-without-hits-counts-nothing/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicUnionPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins totalOfShortFirstPage() of MagicUnionPage.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
class MagicUnionPageTotalTest extends TestCase {

	/**
	 * Queries, the rows their page came back with, and the total the page tells (largest page 100).
	 *
	 * @return array<string, array{0: array, 1: int, 2: int|null}>
	 */
	public static function pages(): array {
		return [
			'an empty first page: nothing matched'          => [['_search' => 'x', '_limit' => 20], 0, 0],
			'an empty first page without a limit'           => [['_search' => 'x'], 0, 0],
			'a short first page holds every match'          => [['_limit' => 20, '_offset' => 0], 7, 7],
			'a full first page does not tell'               => [['_limit' => 20], 20, null],
			'a page past the bound, full at the bound'      => [['_limit' => 5000], 100, null],
			'an empty later page does not tell'             => [['_limit' => 20, '_offset' => 40], 0, null],
			'a short later page does not tell'              => [['_limit' => 20, '_offset' => 40], 3, null],
			'a negative offset is the first page'           => [['_limit' => 5, '_offset' => -3], 0, 0],
			'an unlimited first page holds every match'     => [['_limit' => false], 12, 12],
		];
	}//end pages()

	/**
	 * Only a first page shorter than its size tells the total.
	 *
	 * @param array    $query    The query.
	 * @param int      $rowCount The rows on the page.
	 * @param int|null $expected The total, or null.
	 *
	 * @return void
	 */
	#[DataProvider('pages')]
	public function testOnlyAShortFirstPageTellsTheTotal(array $query, int $rowCount, ?int $expected): void {
		$this->assertSame($expected, (new MagicUnionPage(query: $query, maxSize: 100))->totalOfShortFirstPage(rowCount: $rowCount));
	}//end testOnlyAShortFirstPageTellsTheTotal()
}//end class
