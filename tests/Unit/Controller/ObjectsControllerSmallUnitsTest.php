<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Characterises the short-page total, the cross-table targets and the
 * vectorization view list of the objects controller.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class ObjectsControllerSmallUnitsTest extends TestCase {
	private function call(string $method, mixed ...$args): mixed {
		$controller = (new ReflectionClass(ObjectsController::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod($controller, $method))->invoke($controller, ...$args);
	}//end call()

	/**
	 * @return array<string, array{array<string, mixed>, int, int, int|null}>
	 */
	public static function shortPages(): array {
		return [
			'no page size'                    => [[], 0, 3, null],
			'full page'                       => [[], 10, 10, null],
			'short first page'                => [[], 10, 4, 4],
			'short page by offset'            => [['_offset' => 20], 10, 4, 24],
			'short page by page number'       => [['_page' => 3], 10, 4, 24],
			'offset wins over page'           => [['_page' => 3, '_offset' => 5], 10, 4, 9],
			'page below one is the first'     => [['_page' => 0], 10, 4, 4],
			'empty page beyond the end'       => [['_offset' => 30], 10, 0, null],
			'empty first page counts nothing' => [[], 10, 0, 0],
		];
	}//end shortPages()

	#[DataProvider('shortPages')]
	public function testTotalFromShortPage(array $query, int $limit, int $rows, ?int $expected): void {
		$this->assertSame($expected, $this->call('totalFromShortPage', $query + ['_limit' => $limit], $rows));
	}//end testTotalFromShortPage()

	public function testTotalFromShortPageReadsAPageSizeOfTwentyWhenTheQueryNamesNone(): void {
		$this->assertSame(15, $this->call('totalFromShortPage', [], 15));
		$this->assertNull($this->call('totalFromShortPage', [], 20));
	}//end testTotalFromShortPageReadsAPageSizeOfTwentyWhenTheQueryNamesNone()

	/**
	 * @return array<string, array{array<string, mixed>, array|null}>
	 */
	public static function targets(): array {
		$path = ['register' => 'r1', 'schema' => 's1'];

		return [
			'nothing listed'           => [[], $path, null],
			'one schema listed'        => [['schemas' => 's2'], $path, null],
			'two schemas listed'       => [['schemas' => ['s2', 's3']], $path, ['registers' => ['r1'], 'schemas' => ['s2', 's3']]],
			'two registers listed'     => [['registers' => 'r2,r3'], $path, ['registers' => ['r2', 'r3'], 'schemas' => ['s1']]],
			'both sides listed'        => [
				['registers' => ['r2', 'r3'], 'schemas' => ['s2', 's3']],
				$path,
				['registers' => ['r2', 'r3'], 'schemas' => ['s2', 's3']],
			],
		];
	}//end targets()

	#[DataProvider('targets')]
	public function testCrossTableTargets(array $params, array $path, ?array $expected): void {
		$this->assertSame($expected, $this->call('crossTableTargets', $params, $path));
	}//end testCrossTableTargets()

	/**
	 * @return array<string, array{mixed, array|null}>
	 */
	public static function views(): array {
		return [
			'null'                 => [null, null],
			'integer'              => [5, null],
			'empty string'         => ['', null],
			'json list'            => ['["v1","","v2"]', ['v1', 'v2']],
			'comma list'           => ['v1, v2,,', ['v1', 'v2']],
			'array with gaps'      => [['v1', null, '', 'v2'], ['v1', 'v2']],
			'empty array'          => [[], null],
			'json scalar is comma' => ['"v1"', ['"v1"']],
		];
	}//end views()

	#[DataProvider('views')]
	public function testVectorizationViews(mixed $views, ?array $expected): void {
		$this->assertSame($expected, $this->call('vectorizationViews', $views));
	}//end testVectorizationViews()
}//end class
