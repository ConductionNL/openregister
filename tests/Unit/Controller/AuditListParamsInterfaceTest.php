<?php

/**
 * The audit trail desks reach the list parameters through their interface, not through the class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\Support\AuditExports;
use OCA\OpenRegister\Controller\Support\AuditListParams;
use OCA\OpenRegister\Controller\Support\AuditListParamsInterface;
use OCA\OpenRegister\Controller\Support\AuditObjectTrails;
use OCA\OpenRegister\Controller\Support\AuditOffsetPages;
use OCA\OpenRegister\Controller\Support\AuditTrailDesks;
use OCA\OpenRegister\Controller\Support\AuditTrailReads;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The implementation carries the contract, and no desk declares the class as the type of its list parameters.
 */
#[CoversNothing]
class AuditListParamsInterfaceTest extends TestCase {

	/**
	 * The class implements the contract, which holds the five reads the desks and the controller make.
	 *
	 * @return void
	 */
	public function testTheClassImplementsTheContract(): void {
		$class = new ReflectionClass(objectOrClass: AuditListParams::class);
		$this->assertTrue(condition: $class->implementsInterface(interface: AuditListParamsInterface::class));

		$contract = [];
		foreach ((new ReflectionClass(objectOrClass: AuditListParamsInterface::class))->getMethods() as $method) {
			$contract[] = $method->getName();
		}

		$this->assertEqualsCanonicalizing(
			expected: ['extractRequestParameters', 'listScope', 'pageFilters', 'requestedCategory', 'wantsCursor'],
			actual: $contract
		);
	}//end testTheClassImplementsTheContract()

	/**
	 * Each desk declares the contract as the type of its list parameters.
	 *
	 * @return void
	 */
	public function testNoDeskIsTypedAgainstTheClass(): void {
		foreach ([AuditExports::class, AuditObjectTrails::class, AuditOffsetPages::class, AuditTrailDesks::class, AuditTrailReads::class] as $desk) {
			$property = (new ReflectionClass($desk))->getProperty('listParams')->getType();
			$this->assertSame(expected: AuditListParamsInterface::class, actual: $property->getName(), message: $desk);
		}
	}//end testNoDeskIsTypedAgainstTheClass()
}//end class
