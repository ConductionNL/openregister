<?php

declare(strict_types=1);

/**
 * Unit tests for RetentionArchivalChecks: the optional archival checks retention asks.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Archival\DestructionListLinkConflicts;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use OCA\OpenRegister\Service\RetentionArchivalChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands back exactly the checks it was given, and none by default.
 */
#[CoversClass(RetentionArchivalChecks::class)]
class RetentionArchivalChecksTest extends TestCase {

	/**
	 * Without arguments neither check is present.
	 *
	 * @return void
	 */
	public function testNoChecksByDefault(): void {
		$checks = new RetentionArchivalChecks();

		$this->assertNull(actual: $checks->inherited);
		$this->assertNull(actual: $checks->linkConflicts);
	}//end testNoChecksByDefault()

	/**
	 * Each check comes back under its own name, so the two are never swapped.
	 *
	 * @return void
	 */
	public function testEachCheckKeepsItsName(): void {
		$inherited = $this->createMock(originalClassName: InheritedAppraisal::class);
		$conflicts = $this->createMock(originalClassName: DestructionListLinkConflicts::class);

		$checks = new RetentionArchivalChecks(inherited: $inherited, linkConflicts: $conflicts);

		$this->assertSame(expected: $inherited, actual: $checks->inherited);
		$this->assertSame(expected: $conflicts, actual: $checks->linkConflicts);
		$this->assertNull(actual: (new RetentionArchivalChecks(linkConflicts: $conflicts))->inherited);
	}//end testEachCheckKeepsItsName()
}//end class
