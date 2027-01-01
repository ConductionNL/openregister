<?php

/**
 * Unit tests for the PermissionMatrixRequest value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The inputs of one permission matrix export. Every constructor argument is carried unchanged.
 */
#[CoversClass(PermissionMatrixRequest::class)]
final class PermissionMatrixRequestValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$registers = ['r1'];
		$schemas = ['s1'];
		$subjects = ['group:editors'];
		$denyEnforcing = false;
		$objectGrants = ['o1' => ['read']];

		$value = new PermissionMatrixRequest(registers: $registers, schemas: $schemas, subjects: $subjects, denyEnforcing: $denyEnforcing, objectGrants: $objectGrants);

		$this->assertSame($registers, $value->registers);
		$this->assertSame($schemas, $value->schemas);
		$this->assertSame($subjects, $value->subjects);
		$this->assertSame($denyEnforcing, $value->denyEnforcing);
		$this->assertSame($objectGrants, $value->objectGrants);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
