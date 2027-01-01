<?php

/**
 * Unit tests for QueriedSchema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\QueriedSchema;
use PHPUnit\Framework\TestCase;

/**
 * A queried schema carries the schema and, when given, its register.
 *
 * @covers \OCA\OpenRegister\Service\Query\QueriedSchema
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 */
final class QueriedSchemaTest extends TestCase
{
	/**
	 * Both parts are kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheSchemaAndTheRegister(): void {
		$schema   = new Schema();
		$register = new Register();

		$queried = new QueriedSchema(schema: $schema, register: $register);

		self::assertSame($schema, $queried->schema);
		self::assertSame($register, $queried->register);

	}//end testItKeepsTheSchemaAndTheRegister()

	/**
	 * Without a register, the register is absent; the schema may be absent too.
	 *
	 * @return void
	 */
	public function testTheRegisterAndTheSchemaMayBeAbsent(): void {
		$queried = new QueriedSchema(schema: null);

		self::assertNull($queried->schema);
		self::assertNull($queried->register);

	}//end testTheRegisterAndTheSchemaMayBeAbsent()
}//end class
