<?php

/**
 * Edge cases of a flow's share list that FlowSharesTest does not reach.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow\FlowShares;
use PHPUnit\Framework\TestCase;

/**
 * Pins FlowShares' duplicate, trimming, length, column, everyone and type rules.
 */
class FlowSharesEdgesTest extends TestCase {

	/**
	 * A run entry is not downgraded by a later read entry for the same principal,
	 * and a user and a group with the same name stay two entries.
	 *
	 * @return void
	 */
	public function testRunIsNotDowngradedAndTypesStayApart(): void {
		$this->assertSame(
			[
				['type' => 'user', 'id' => 'finance', 'permission' => 'run'],
				['type' => 'group', 'id' => 'finance', 'permission' => 'read'],
			],
			FlowShares::normalise(entries: [
				['type' => 'user', 'id' => 'finance', 'permission' => 'run'],
				['type' => 'group', 'id' => 'finance'],
				['type' => 'user', 'id' => 'finance', 'permission' => 'read'],
			])
		);
	}//end testRunIsNotDowngradedAndTypesStayApart()

	/**
	 * Ids are trimmed, so padded spellings collapse into one principal.
	 *
	 * @return void
	 */
	public function testIdsAreTrimmed(): void {
		$this->assertSame(
			[['type' => 'user', 'id' => 'bram', 'permission' => 'run']],
			FlowShares::normalise(entries: [['type' => 'user', 'id' => ' bram '], ['type' => 'user', 'id' => 'bram', 'permission' => 'run']])
		);
		$this->assertSame([], FlowShares::normalise(entries: []));
	}//end testIdsAreTrimmed()

	/**
	 * An id of 255 characters is accepted, 256 is refused, and so is a non-text id.
	 *
	 * @return void
	 */
	public function testIdLength(): void {
		$entries = FlowShares::normalise(entries: [['type' => 'group', 'id' => str_repeat('g', 255)]]);
		$this->assertSame(255, strlen($entries[0]['id']));

		foreach ([str_repeat('g', 256), 42, null] as $id) {
			try {
				FlowShares::normalise(entries: [['type' => 'group', 'id' => $id]]);
				$this->fail('accepted id ' . var_export($id, true));
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString('entry 0', $e->getMessage());
			}
		}
	}//end testIdLength()

	/**
	 * The refusal names the entry's position in the list.
	 *
	 * @return void
	 */
	public function testTheRefusalNamesTheEntry(): void {
		$this->expectExceptionMessage('Share entry 1: type must be "user" or "group".');
		FlowShares::normalise(entries: [['type' => 'user', 'id' => 'a'], ['type' => 'role', 'id' => 'b']]);
	}//end testTheRefusalNamesTheEntry()

	/**
	 * The derived column lists each id of one type once, comma-wrapped; none is null.
	 *
	 * @return void
	 */
	public function testColumn(): void {
		$entries = [
			['type' => 'user', 'id' => 'bram'],
			['type' => 'group', 'id' => 'finance'],
			['type' => 'user', 'id' => 'carla'],
			['type' => 'user', 'id' => 'bram'],
		];
		$this->assertSame(',bram,carla,', FlowShares::column(entries: $entries, type: FlowShares::TYPE_USER));
		$this->assertSame(',finance,', FlowShares::column(entries: $entries, type: FlowShares::TYPE_GROUP));
		$this->assertNull(FlowShares::column(entries: [['type' => 'user', 'id' => 'bram']], type: FlowShares::TYPE_GROUP));
		$this->assertNull(FlowShares::column(entries: [], type: FlowShares::TYPE_USER));
	}//end testColumn()

	/**
	 * Every signed-in caller is in the everyone group, once; blank and non-text group ids are dropped.
	 *
	 * @return void
	 */
	public function testWithEveryone(): void {
		$this->assertSame(['authenticated'], FlowShares::withEveryone(groupIds: []));
		$this->assertSame(['finance', 'authenticated'], FlowShares::withEveryone(groupIds: ['finance', '', 7, null, 'finance']));
		$this->assertSame(['authenticated'], FlowShares::withEveryone(groupIds: ['authenticated']));
	}//end testWithEveryone()

	/**
	 * A user entry never matches through the caller's groups, nor a group entry through the uid.
	 *
	 * @return void
	 */
	public function testTypesDoNotCrossInGrants(): void {
		$userNamedFinance = [['type' => 'user', 'id' => 'finance', 'permission' => 'run']];
		$this->assertFalse(FlowShares::grants(entries: $userNamedFinance, ask: ['uid' => 'carla', 'groupIds' => ['finance'], 'permission' => 'read']));

		$groupNamedBram = [['type' => 'group', 'id' => 'bram', 'permission' => 'run']];
		$this->assertFalse(FlowShares::grants(entries: $groupNamedBram, ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'read']));

		$this->assertFalse(FlowShares::grants(entries: ['bram'], ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'read']), 'a non-object stored entry grants nothing');
		$this->assertFalse(FlowShares::grants(entries: [['type' => 'user', 'id' => '']], ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'read']));
	}//end testTypesDoNotCrossInGrants()

	/**
	 * Of several entries naming the caller, a run entry anywhere grants run.
	 *
	 * @return void
	 */
	public function testAnyRunEntryGrantsRun(): void {
		$entries = [
			['type' => 'user', 'id' => 'carla', 'permission' => 'read'],
			['type' => 'group', 'id' => 'finance', 'permission' => 'run'],
		];
		$this->assertTrue(FlowShares::grants(entries: $entries, ask: ['uid' => 'carla', 'groupIds' => ['finance'], 'permission' => FlowShares::PERMISSION_RUN]));
		$this->assertFalse(FlowShares::grants(entries: $entries, ask: ['uid' => 'carla', 'groupIds' => [], 'permission' => FlowShares::PERMISSION_RUN]));
	}//end testAnyRunEntryGrantsRun()
}//end class
