<?php

/**
 * ApprovalChoice: what an archivist chose when approving a destruction list.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Archival\ApprovalChoice::class)]
final class ApprovalChoiceTest extends TestCase {

	/**
	 * The choice carries what the archivist chose.
	 *
	 * @return void
	 */
	public function testTheChoiceCarriesWhatWasChosen(): void {
		$choice = new ApprovalChoice(action: 'approve_partial', excludedIds: ['u-1'], exclusionReasons: ['u-1' => 'still in use']);

		$this->assertSame('approve_partial', $choice->action);
		$this->assertSame(['u-1'], $choice->excludedIds);
		$this->assertSame(['u-1' => 'still in use'], $choice->exclusionReasons);
	}//end testTheChoiceCarriesWhatWasChosen()

	/**
	 * Without arguments the whole list is approved and nothing is excluded.
	 *
	 * @return void
	 */
	public function testTheDefaultApprovesTheWholeList(): void {
		$choice = new ApprovalChoice();

		$this->assertSame('approve_all', $choice->action);
		$this->assertSame([], $choice->excludedIds);
		$this->assertSame([], $choice->exclusionReasons);
		$this->assertFalse($choice->excludesRecords());
	}//end testTheDefaultApprovesTheWholeList()

	/**
	 * Only a partial approval that names records takes records off the list.
	 *
	 * @return void
	 */
	public function testOnlyAPartialApprovalWithRecordsExcludesRecords(): void {
		$this->assertTrue((new ApprovalChoice(action: 'approve_partial', excludedIds: ['u-1']))->excludesRecords());
		$this->assertFalse((new ApprovalChoice(action: 'approve_partial'))->excludesRecords());
		$this->assertFalse((new ApprovalChoice(action: 'approve_all', excludedIds: ['u-1']))->excludesRecords());
	}//end testOnlyAPartialApprovalWithRecordsExcludesRecords()
}//end class
