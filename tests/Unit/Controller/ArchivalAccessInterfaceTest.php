<?php

/**
 * The archival desks reach the caller's access through its contract, not through the class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The seven desks and the desk bundle name the contract, and the class keeps it.
 */
#[CoversClass(ArchivalAccess::class)]
class ArchivalAccessInterfaceTest extends TestCase {

	/**
	 * The class implements every method of the contract it is reached through.
	 *
	 * @return void
	 */
	public function testTheClassImplementsTheContract(): void {
		$this->assertTrue(is_subclass_of(ArchivalAccess::class, ArchivalAccessInterface::class));

		$methods = array_map(
			static fn ($method): string => $method->getName(),
			(new ReflectionClass(ArchivalAccessInterface::class))->getMethods()
		);
		sort($methods);

		$this->assertSame(
			[
				'checkArchivistRole',
				'currentUserId',
				'logError',
				'recordAssignment',
				'recordAudit',
				'requireArchivistWithReason',
				'unreadableList',
			],
			$methods
		);
	}//end testTheClassImplementsTheContract()

	/**
	 * Each desk asks for the contract in its constructor, so none of them names the class.
	 *
	 * @return void
	 */
	public function testTheDesksAskForTheContract(): void {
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
					$type = (string) $parameter->getType();
				}
			}

			$this->assertSame(ArchivalAccessInterface::class, $type, $desk . ' takes the access contract');
		}

		$bundle = (string) (new ReflectionClass(ArchivalDesks::class))->getProperty('access')->getType();
		$this->assertSame(ArchivalAccessInterface::class, $bundle);
	}//end testTheDesksAskForTheContract()
}//end class
