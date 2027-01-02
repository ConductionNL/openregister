<?php

/**
 * The archival desks reach the archival access through its interface, not through the class.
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

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalAccessInterface;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRecorder;
use OCA\OpenRegister\Controller\Support\ArchivalDesks;
use OCA\OpenRegister\Controller\Support\ArchivalEntryReads;
use OCA\OpenRegister\Controller\Support\ArchivalListViews;
use OCA\OpenRegister\Controller\Support\ArchivalNominationDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAssignments;
use OCA\OpenRegister\Controller\Support\ArchivalReviewDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewQueue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The implementation carries every method of the contract, and no desk is typed against the class.
 */
#[CoversNothing]
class ArchivalAccessInterfaceTest extends TestCase {

	/**
	 * Every method of the contract is a public method of the implementation.
	 *
	 * @return void
	 */
	public function testTheImplementationCarriesEveryMethodOfTheContract(): void {
		$class = new ReflectionClass(objectOrClass: ArchivalAccess::class);
		$this->assertTrue(condition: $class->implementsInterface(interface: ArchivalAccessInterface::class));

		$contract = [];
		foreach ((new ReflectionClass(objectOrClass: ArchivalAccessInterface::class))->getMethods() as $method) {
			$contract[] = $method->getName();
		}

		$this->assertEqualsCanonicalizing(
			expected: ['checkArchivistRole', 'currentUserId', 'logError', 'recordAssignment', 'recordAudit', 'requireArchivistWithReason', 'unreadableList'],
			actual: $contract
		);
	}//end testTheImplementationCarriesEveryMethodOfTheContract()

	/**
	 * Each desk asks for the contract: a desk that names the class again raises the class's fan-in.
	 *
	 * @return void
	 */
	public function testNoDeskIsTypedAgainstTheImplementation(): void {
		$desks = [
			ArchivalAnswerRecorder::class,
			ArchivalEntryReads::class,
			ArchivalListViews::class,
			ArchivalNominationDesk::class,
			ArchivalReviewAssignments::class,
			ArchivalReviewDesk::class,
			ArchivalReviewQueue::class,
		];

		foreach ($desks as $desk) {
			$type = null;
			foreach ((new ReflectionClass($desk))->getConstructor()->getParameters() as $parameter) {
				if ($parameter->getName() === 'access') {
					$type = $parameter->getType();
				}
			}

			$this->assertInstanceOf(expected: ReflectionNamedType::class, actual: $type, message: $desk . ' takes an access parameter');
			$this->assertSame(expected: ArchivalAccessInterface::class, actual: $type->getName(), message: $desk);
		}

		$property = (new ReflectionClass(ArchivalDesks::class))->getProperty('access')->getType();
		$this->assertSame(expected: ArchivalAccessInterface::class, actual: $property->getName());
	}//end testNoDeskIsTypedAgainstTheImplementation()
}//end class
