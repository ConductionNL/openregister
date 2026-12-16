<?php

/**
 * MagicSearchHandler::pageOffset(): the row offset of a search is never negative.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Doctrine refuses a negative OFFSET with an exception, which reached the caller as
 * an HTML 500 (`GET /api/objects/{register}/{schema}?_offset=-1`, and every app list
 * that passes `_offset` through). The offset starts at the first row instead.
 */
#[CoversClass(MagicSearchHandler::class)]
class MagicSearchHandlerPageOffsetTest extends TestCase {

	/**
	 * Query, limit and the offset the search uses.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: int|null, 2: int|null}>
	 */
	public static function cases(): array {
		return [
			'neither given'            => [[], 10, null],
			'offset as given'          => [['_offset' => 20], 10, 20],
			'offset as a string'       => [['_offset' => '20'], 10, 20],
			'offset zero'              => [['_offset' => 0], 10, 0],
			'negative offset'          => [['_offset' => -1], 10, 0],
			'negative offset string'   => [['_offset' => '-5'], null, 0],
			'offset wins over page'    => [['_offset' => 3, '_page' => 4], 10, 3],
			'page 1'                   => [['_page' => 1], 10, 0],
			'page 3'                   => [['_page' => '3'], 10, 20],
			'page 0'                   => [['_page' => 0], 10, 0],
			'negative page'            => [['_page' => -2], 10, 0],
			'page without a limit'     => [['_page' => 3], null, null],
		];
	}//end cases()

	/**
	 * The offset is the asked one, or the page's start, and never below 0.
	 *
	 * @param array<string, mixed> $query    The search query.
	 * @param int|null             $limit    The normalised limit.
	 * @param int|null             $expected The offset.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheOffsetIsNeverNegative(array $query, ?int $limit, ?int $expected): void {
		$handler = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$method  = new \ReflectionMethod(objectOrMethod: MagicSearchHandler::class, method: 'pageOffset');

		$this->assertSame(expected: $expected, actual: $method->invokeArgs(object: $handler, args: [$query, $limit]));
	}//end testTheOffsetIsNeverNegative()
}//end class
