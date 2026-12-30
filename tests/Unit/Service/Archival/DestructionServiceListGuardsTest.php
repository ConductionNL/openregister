<?php

/**
 * DestructionService: the approval choice, and the guards over a list's history and approvals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ApprovalChoice;
use OCA\OpenRegister\Service\Archival\DestructionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The service is built without its collaborators: the three units under test
 * read only their arguments.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\DestructionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ApprovalChoice::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DestructionServiceListGuardsTest extends TestCase {

	/**
	 * A service without collaborators.
	 *
	 * @return DestructionService The service.
	 */
	private function service(): DestructionService {
		return (new ReflectionClass(DestructionService::class))->newInstanceWithoutConstructor();
	}//end service()

	/**
	 * The approval choice carries what the caller chose.
	 *
	 * @return void
	 */
	public function testTheApprovalChoiceCarriesTheChoice(): void {
		$choice = $this->service()->approvalChoice('approve_partial', ['u-1'], ['u-1' => 'still in use']);

		$this->assertInstanceOf(ApprovalChoice::class, $choice);
		$this->assertSame('approve_partial', $choice->action);
		$this->assertSame(['u-1'], $choice->excludedIds);
		$this->assertSame(['u-1' => 'still in use'], $choice->exclusionReasons);
	}//end testTheApprovalChoiceCarriesTheChoice()

	/**
	 * A decision history that is no list counts no destructions over a conflict.
	 *
	 * @return void
	 */
	public function testAHistoryThatIsNoListCountsNothing(): void {
		$count = new ReflectionMethod(DestructionService::class, 'destroyedOverConflict');

		$this->assertSame(0, $count->invoke(null, ['decisions' => 'none']));
	}//end testAHistoryThatIsNoListCountsNothing()

	/**
	 * Fewer than two approvals cannot be the same archivist twice.
	 *
	 * @return void
	 */
	public function testOneApprovalIsNeverTheSameArchivistTwice(): void {
		$twice = new ReflectionMethod(DestructionService::class, 'sameArchivistTwice');

		$this->assertFalse($twice->invoke($this->service(), ['approvals' => [['userId' => 'anna']]]));
		$this->assertFalse($twice->invoke($this->service(), ['approvals' => [['userId' => 'anna'], ['userId' => 'bart']]]));
	}//end testOneApprovalIsNeverTheSameArchivistTwice()
}//end class
