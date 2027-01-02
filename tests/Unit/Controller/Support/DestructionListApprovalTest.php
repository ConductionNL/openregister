<?php

/**
 * The state of one destruction list while a user approves it: exclusions, dropped entries and the second approver.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DestructionListApproval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Excluding keeps who and why, dropping removes entries by uuid, and a second approval must be by someone else.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\DestructionListApproval::class)]
final class DestructionListApprovalTest extends TestCase {
	/**
	 * A fresh approval is empty.
	 *
	 * @return void
	 */
	public function testItStartsEmpty(): void {
		$approval = new DestructionListApproval();

		self::assertSame('', $approval->id);
		self::assertSame([], $approval->listData);
		self::assertSame('', $approval->status);
		self::assertSame('', $approval->userId);
	}//end testItStartsEmpty()

	/**
	 * An exclusion is recorded with its reason and the user who made it, and its uuid is returned.
	 *
	 * @return void
	 */
	public function testAnExclusionKeepsTheReasonAndTheUser(): void {
		$approval         = new DestructionListApproval();
		$approval->userId = 'anna';

		self::assertSame('u-1', $approval->exclude(['uuid' => 'u-1', 'reason' => 'Open dispute']));
		self::assertSame('u-2', $approval->exclude(['uuid' => 'u-2']));

		self::assertSame(
			[
				['uuid' => 'u-1', 'reason' => 'Open dispute', 'excludedBy' => 'anna'],
				['uuid' => 'u-2', 'reason' => 'No reason provided', 'excludedBy' => 'anna'],
			],
			$approval->listData['excluded']
		);
	}//end testAnExclusionKeepsTheReasonAndTheUser()

	/**
	 * An exclusion without a uuid is ignored.
	 *
	 * @return void
	 */
	public function testAnExclusionWithoutAUuidIsIgnored(): void {
		$approval = new DestructionListApproval();

		self::assertNull($approval->exclude(['reason' => 'No object named']));
		self::assertSame([], $approval->listData);
	}//end testAnExclusionWithoutAUuidIsIgnored()

	/**
	 * Dropping removes the entries with the given uuids, keeps the others in order and renumbers the list.
	 *
	 * @return void
	 */
	public function testDroppingRemovesTheNamedEntries(): void {
		$approval           = new DestructionListApproval();
		$approval->listData = ['objects' => [['uuid' => 'a'], ['uuid' => 'b'], ['uuid' => 'c'], ['title' => 'no uuid']]];

		$approval->dropEntries(['b', 'x']);

		self::assertSame([['uuid' => 'a'], ['uuid' => 'c'], ['title' => 'no uuid']], $approval->listData['objects']);
	}//end testDroppingRemovesTheNamedEntries()

	/**
	 * Dropping from a list without objects leaves an empty list of objects.
	 *
	 * @return void
	 */
	public function testDroppingFromAListWithoutObjectsLeavesNone(): void {
		$approval = new DestructionListApproval();

		$approval->dropEntries(['a']);

		self::assertSame([], $approval->listData['objects']);
	}//end testDroppingFromAListWithoutObjectsLeavesNone()

	/**
	 * Only a second approval by the user who approved first counts as a repeat.
	 *
	 * @return void
	 */
	public function testOnlyASecondApprovalByTheFirstApproverIsARepeat(): void {
		$approval         = new DestructionListApproval();
		$approval->userId = 'anna';

		self::assertFalse($approval->repeatsFirstApprover());

		$approval->listData = ['approvals' => [['userId' => 'anna']]];
		self::assertFalse($approval->repeatsFirstApprover());

		$approval->listData = ['approvals' => [['userId' => 'anna'], ['userId' => 'bob']]];
		self::assertTrue($approval->repeatsFirstApprover());

		$approval->userId = 'bob';
		self::assertFalse($approval->repeatsFirstApprover());
	}//end testOnlyASecondApprovalByTheFirstApproverIsARepeat()
}//end class
