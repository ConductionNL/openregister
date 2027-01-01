<?php

/**
 * An audit row takes its object's register and schema as integer ids.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use PHPUnit\Framework\TestCase;

/**
 * Tests AuditTrail::stampObjectScope.
 */
class AuditTrailStampObjectScopeTest extends TestCase {
	/**
	 * The object's string ids land as integers.
	 *
	 * @return void
	 */
	public function testStringIdsBecomeIntegers(): void {
		$row = new AuditTrail();
		$row->stampObjectScope(register: '12', schema: '345');

		$this->assertSame(expected: 12, actual: $row->getRegister());
		$this->assertSame(expected: 345, actual: $row->getSchema());
		$scope = ['register' => true, 'schema' => true];
		$this->assertSame(expected: $scope, actual: array_intersect_key($row->getUpdatedFields(), $scope));
	}//end testStringIdsBecomeIntegers()

	/**
	 * An object without a register or schema leaves both null.
	 *
	 * @return void
	 */
	public function testNullStaysNull(): void {
		$row = new AuditTrail();
		$row->stampObjectScope(register: null, schema: null);

		$this->assertNull(actual: $row->getRegister());
		$this->assertNull(actual: $row->getSchema());
	}//end testNullStaysNull()
}//end class
