<?php

/**
 * Unit tests for RelatedRowFilterRequest.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\RelatedRowFilterRequest;
use PHPUnit\Framework\TestCase;

/**
 * A related-row filter request carries the query and the queried schema, and places that schema in a register.
 *
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowFilterRequest
 * @uses   \OCA\OpenRegister\Service\Query\QueriedSchema
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 */
final class RelatedRowFilterRequestTest extends TestCase
{
	/**
	 * queriedIn() pairs the request's schema with the register the query runs against.
	 *
	 * @return void
	 */
	public function testQueriedInPairsTheSchemaWithTheRegister(): void {
		$schema   = new Schema();
		$register = new Register();

		$queried = (new RelatedRowFilterRequest(query: ['_ref' => []], schema: $schema))->queriedIn(register: $register);

		self::assertSame(expected: $schema, actual: $queried->schema);
		self::assertSame(expected: $register, actual: $queried->register);
	}//end testQueriedInPairsTheSchemaWithTheRegister()

	/**
	 * Without a schema, the queried schema is absent but the register is still given.
	 *
	 * @return void
	 */
	public function testQueriedInWithoutASchemaKeepsTheRegister(): void {
		$register = new Register();

		$queried = (new RelatedRowFilterRequest(query: []))->queriedIn(register: $register);

		self::assertNull(actual: $queried->schema);
		self::assertSame(expected: $register, actual: $queried->register);
	}//end testQueriedInWithoutASchemaKeepsTheRegister()
}//end class
