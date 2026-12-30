<?php

/**
 * MagicRequestMemo: the request-scoped memos MagicMapper keeps in one object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRequestMemo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Pins the memos' starting values, what forgetting the tables clears, and that a mapper built
 * without its constructor still has one memo object for the whole request.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRequestMemo::class)]
class MagicRequestMemoTest extends TestCase {

	/**
	 * A new memo knows nothing yet.
	 *
	 * @return void
	 */
	public function testANewMemoKnowsNothing(): void {
		$memo = new MagicRequestMemo();

		$this->assertSame(expected: [], actual: $memo->tableExists);
		$this->assertSame(expected: -1, actual: $memo->listedTablesMarked);
		$this->assertNull(actual: $memo->liveMagicTables);
		$this->assertSame(expected: [], actual: $memo->rowColumnToProperty);
		$this->assertNull(actual: $memo->unionRowTotal);
	}//end testANewMemoKnowsNothing()

	/**
	 * Forgetting the tables clears what a created or dropped table changes, and keeps the column maps and the last total.
	 *
	 * @return void
	 */
	public function testForgettingTheTablesClearsOnlyTheTableMemos(): void {
		$memo = new MagicRequestMemo();
		$memo->tableExists         = ['openregister_table_1_2' => true];
		$memo->listedTablesMarked  = 4;
		$memo->liveMagicTables     = ['openregister_table_1_2' => ['registerId' => 1, 'schemaId' => 2]];
		$memo->rowColumnToProperty = [2 => ['first_name' => 'firstName']];
		$memo->unionRowTotal       = 37;

		$memo->forgetTables();

		$this->assertSame(expected: [], actual: $memo->tableExists);
		$this->assertSame(expected: -1, actual: $memo->listedTablesMarked);
		$this->assertNull(actual: $memo->liveMagicTables);
		$this->assertSame(expected: [2 => ['first_name' => 'firstName']], actual: $memo->rowColumnToProperty);
		$this->assertSame(expected: 37, actual: $memo->unionRowTotal);
	}//end testForgettingTheTablesClearsOnlyTheTableMemos()

	/**
	 * A mapper built without its constructor makes its memo on first use and keeps that one object.
	 *
	 * @return void
	 */
	public function testAMapperKeepsOneMemoForTheRequest(): void {
		$mapper = (new ReflectionClass(objectOrClass: MagicMapper::class))->newInstanceWithoutConstructor();
		$read   = new ReflectionMethod(objectOrMethod: MagicMapper::class, method: 'requestMemo');

		$first = $read->invoke($mapper);
		$first->unionRowTotal = 12;

		$this->assertInstanceOf(expected: MagicRequestMemo::class, actual: $first);
		$this->assertSame(expected: $first, actual: $read->invoke($mapper));
		$this->assertSame(expected: 12, actual: $read->invoke($mapper)->unionRowTotal);
	}//end testAMapperKeepsOneMemoForTheRequest()
}//end class
