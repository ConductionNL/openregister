<?php

/**
 * ExportServiceCollectUuidsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ExportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Which items of a cell the export collects as UUIDs to resolve to names.
 */
final class ExportServiceCollectUuidsTest extends TestCase {

	/**
	 * Every shape a cell can take, and what is collected from it.
	 *
	 * @return array<string, array{mixed, list<string>}>
	 */
	public static function cells(): array {
		return [
			'single uuid string'          => ['a-1', ['a-1']],
			'empty string'                => ['', []],
			'string zero'                 => ['0', []],
			'json array of uuids'         => ['["a-1","","b-2",3,null]', ['a-1', 'b-2']],
			'json empty array'            => ['[]', []],
			'json object'                 => ['{"x":"a-1","y":""}', ['a-1']],
			'json scalar stays one item'  => ['123', ['123']],
			'php array of uuids'          => [['a-1', '', 'b-2', 4, ['c']], ['a-1', 'b-2']],
			'integer'                     => [42, []],
			'null'                        => [null, []],
			'boolean'                     => [true, []],
		];
	}//end cells()

	/**
	 * @param mixed        $cell     The cell value.
	 * @param list<string> $expected The UUIDs collected from it.
	 *
	 * @return void
	 */
	#[DataProvider('cells')]
	public function testCollectsTheStringItemsOfEveryCellShape(mixed $cell, array $expected): void {
		$service  = (new ReflectionClass(ExportService::class))->newInstanceWithoutConstructor();
		$method   = new ReflectionMethod(ExportService::class, 'collectUuids');
		$all      = ['seen'];
		$method->invokeArgs($service, [$cell, &$all]);

		$this->assertSame(array_merge(['seen'], $expected), $all);
	}//end testCollectsTheStringItemsOfEveryCellShape()
}//end class
