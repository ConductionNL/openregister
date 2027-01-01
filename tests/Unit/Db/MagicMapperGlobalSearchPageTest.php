<?php

/**
 * MagicMapper's global search page: its total and the scope it reports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Runs the private globalSearchPage() on a mapper whose two table queries are stubbed.
 */
#[CoversNothing]
final class MagicMapperGlobalSearchPageTest extends TestCase {

	/**
	 * The resolved tables every test searches.
	 *
	 * @var array<string, array>
	 */
	private const TABLES = [
		'pairs' => [['register' => 1, 'schema' => 2]],
		'registers' => [1 => 'r'],
		'schemas' => [2 => 's'],
	];

	/**
	 * A mapper without its constructor, with the two table queries stubbed.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(): MagicMapper {
		return $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['searchAcrossMultipleTables', 'countAcrossMultipleTables'])
			->getMock();
	}//end mapper()

	/**
	 * Call the private page method.
	 *
	 * @param MagicMapper $mapper The mapper.
	 *
	 * @return array The page.
	 */
	private function page(MagicMapper $mapper): array {
		$request = ['search' => ['_search' => 'x'], 'count' => ['_search' => 'x'], 'rbac' => true, 'multitenancy' => false];

		return (new ReflectionClass(MagicMapper::class))->getMethod('globalSearchPage')->invoke($mapper, $request, self::TABLES);
	}//end page()

	/**
	 * Without a property filter or a union total, the total is the cross-table count.
	 *
	 * @return void
	 */
	public function testTheTotalFallsBackToTheCrossTableCount(): void {
		$mapper = $this->mapper();
		$mapper->expects($this->once())->method('searchAcrossMultipleTables')
			->with(['_search' => 'x', '_rbac' => true, '_multitenancy' => false], self::TABLES['pairs'])
			->willReturn([['id' => 'a']]);
		$mapper->expects($this->once())->method('countAcrossMultipleTables')
			->with(['_search' => 'x', '_rbac' => true, '_multitenancy' => false], self::TABLES['pairs'])
			->willReturn(12);

		$page = $this->page($mapper);

		$this->assertSame([['id' => 'a']], $page['results']);
		$this->assertSame(12, $page['total']);
	}//end testTheTotalFallsBackToTheCrossTableCount()

	/**
	 * A total the union search recorded is used, and nothing is counted again.
	 *
	 * @return void
	 */
	public function testTheUnionTotalIsUsedWithoutASecondCount(): void {
		$mapper = $this->mapper();
		$mapper->method('searchAcrossMultipleTables')->willReturnCallback(
			static function () use ($mapper): array {
				$memo = (new ReflectionClass(MagicMapper::class))->getMethod('requestMemo')->invoke($mapper);
				$memo->unionRowTotal = 7;
				return [];
			}
		);
		$mapper->expects($this->never())->method('countAcrossMultipleTables');

		$this->assertSame(7, $this->page($mapper)['total']);
	}//end testTheUnionTotalIsUsedWithoutASecondCount()

	/**
	 * The page names the registers and schemas it searched, in the order the callers read.
	 *
	 * @return void
	 */
	public function testThePageReportsItsScopeAfterTheResults(): void {
		$mapper = $this->mapper();
		$mapper->method('searchAcrossMultipleTables')->willReturn([]);
		$mapper->method('countAcrossMultipleTables')->willReturn(0);

		$page = $this->page($mapper);

		$this->assertSame(['results', 'total', 'registers', 'schemas', 'ignoredFilters', '@self'], array_keys($page));
		$this->assertSame([1 => 'r'], $page['registers']);
		$this->assertSame([2 => 's'], $page['schemas']);
		$this->assertSame([], $page['ignoredFilters']);
		$this->assertSame(['source' => 'magic_mapper'], $page['@self']);
	}//end testThePageReportsItsScopeAfterTheResults()
}//end class
