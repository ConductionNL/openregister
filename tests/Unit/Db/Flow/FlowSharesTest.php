<?php

/**
 * Unit tests for the flow share list: its shape, its columns and what it grants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use PHPUnit\Framework\TestCase;

/**
 * FlowShares, FlowViewer and FlowCredentialIdentity.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowSharesTest extends TestCase {

	/**
	 * A flow owned by anja with the given shares.
	 *
	 * @param array       $shares The share list.
	 * @param string|null $owner  The owner.
	 *
	 * @return Flow
	 */
	private function flow(array $shares = [], ?string $owner = 'anja'): Flow {
		$flow = new Flow();
		$flow->setOwner($owner);
		$flow->applyShares(FlowShares::normalise(entries: $shares));

		return $flow;
	}//end flow()

	/**
	 * Normalising defaults the permission to read and keeps the stronger of duplicates.
	 *
	 * @return void
	 */
	public function testNormaliseDefaultsAndCollapsesDuplicates(): void {
		$this->assertSame(
			[
				['type' => 'user', 'id' => 'bram', 'permission' => 'run'],
				['type' => 'group', 'id' => 'finance', 'permission' => 'read'],
			],
			FlowShares::normalise(entries: [
				['type' => 'user', 'id' => 'bram'],
				['type' => 'group', 'id' => 'finance'],
				['type' => 'user', 'id' => 'bram', 'permission' => 'run'],
			])
		);
	}//end testNormaliseDefaultsAndCollapsesDuplicates()

	/**
	 * A malformed entry refuses the whole list rather than being dropped.
	 *
	 * @return void
	 */
	public function testAMalformedEntryRefusesTheList(): void {
		foreach (
			[
				'not a list' => ['a' => ['type' => 'user', 'id' => 'x']],
				'no object' => ['bram'],
				'bad type' => [['type' => 'organisation', 'id' => 'x']],
				'empty id' => [['type' => 'user', 'id' => ' ']],
				'comma' => [['type' => 'group', 'id' => 'a,b']],
				'edit' => [['type' => 'user', 'id' => 'bram', 'permission' => 'edit']],
			] as $case => $entries
		) {
			try {
				FlowShares::normalise(entries: $entries);
				$this->fail($case . ' was accepted');
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame('', $e->getMessage(), $case);
			}
		}
	}//end testAMalformedEntryRefusesTheList()

	/**
	 * The derived columns follow the list, including clearing it.
	 *
	 * @return void
	 */
	public function testTheDerivedColumnsFollowTheList(): void {
		$flow = $this->flow(shares: [['type' => 'user', 'id' => 'bram'], ['type' => 'group', 'id' => 'finance', 'permission' => 'run']]);
		$this->assertSame(',bram,', $flow->getSharedUsers());
		$this->assertSame(',finance,', $flow->getSharedGroups());

		$flow->applyShares([]);
		$this->assertNull($flow->getSharedUsers());
		$this->assertNull($flow->getSharedGroups());
		$this->assertSame([], $flow->getSharedWith());
	}//end testTheDerivedColumnsFollowTheList()

	/**
	 * A reader sees the list, never the derived columns, and an absent identity reads as runner.
	 *
	 * @return void
	 */
	public function testTheJsonShowsTheListAndTheDefaultIdentity(): void {
		$json = $this->flow(shares: [['type' => 'user', 'id' => 'bram']])->jsonSerialize();

		$this->assertSame([['type' => 'user', 'id' => 'bram', 'permission' => 'read']], $json['sharedWith']);
		$this->assertSame('runner', $json['credentialIdentity']);
		$this->assertArrayNotHasKey('sharedUsers', $json);
		$this->assertArrayNotHasKey('sharedGroups', $json);
	}//end testTheJsonShowsTheListAndTheDefaultIdentity()

	/**
	 * Read is any naming entry; run takes a run entry; groups and everyone count.
	 *
	 * @return void
	 */
	public function testWhatTheListGrants(): void {
		$entries = FlowShares::normalise(entries: [['type' => 'user', 'id' => 'bram'], ['type' => 'group', 'id' => 'finance', 'permission' => 'run']]);

		$this->assertTrue(FlowShares::grants(entries: $entries, ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'read']));
		$this->assertFalse(FlowShares::grants(entries: $entries, ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'run']));
		$this->assertTrue(FlowShares::grants(entries: $entries, ask: ['uid' => 'carla', 'groupIds' => ['finance'], 'permission' => 'run']));
		$this->assertFalse(FlowShares::grants(entries: $entries, ask: ['uid' => 'dirk', 'groupIds' => ['sales'], 'permission' => 'read']));
		$this->assertFalse(FlowShares::grants(entries: $entries, ask: ['uid' => '', 'groupIds' => ['finance'], 'permission' => 'read']), 'no caller, no grant');
		$this->assertFalse(FlowShares::grants(entries: null, ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'read']));
		$this->assertFalse(FlowShares::grants(entries: [['type' => 'user']], ask: ['uid' => 'bram', 'groupIds' => [], 'permission' => 'read']), 'a broken stored entry grants nothing');

		$everyone = FlowShares::normalise(entries: [['type' => 'group', 'id' => 'authenticated', 'permission' => 'run']]);
		$this->assertTrue(FlowShares::grants(entries: $everyone, ask: ['uid' => 'dirk', 'groupIds' => [], 'permission' => 'run']));
	}//end testWhatTheListGrants()

	/**
	 * The viewer: owner and shares see; run needs a run share; only the owner edits.
	 *
	 * @return void
	 */
	public function testTheViewerRules(): void {
		$flow = $this->flow(shares: [['type' => 'user', 'id' => 'bram', 'permission' => 'read'], ['type' => 'user', 'id' => 'carla', 'permission' => 'run']]);
		$owner = new FlowViewer(uid: 'anja', groupIds: [], seesUnowned: false);
		$reader = new FlowViewer(uid: 'bram', groupIds: [], seesUnowned: true);
		$runner = new FlowViewer(uid: 'carla', groupIds: [], seesUnowned: false);
		$stranger = new FlowViewer(uid: 'dirk', groupIds: [], seesUnowned: true);

		$this->assertTrue($owner->sees(flow: $flow) && $owner->mayRun(flow: $flow) && $owner->mayEdit(flow: $flow));
		$this->assertTrue($reader->sees(flow: $flow));
		$this->assertFalse($reader->mayRun(flow: $flow));
		$this->assertFalse($reader->mayEdit(flow: $flow), 'a share never grants edit, even with flow.update');
		$this->assertTrue($runner->mayRun(flow: $flow));
		$this->assertFalse($runner->mayEdit(flow: $flow));
		$this->assertFalse($stranger->sees(flow: $flow));

		$unowned = $this->flow(owner: null);
		$this->assertTrue($stranger->sees(flow: $unowned), 'who may adopt sees what is waiting for adoption');
		$this->assertTrue($stranger->mayEdit(flow: $unowned));
		$this->assertFalse($stranger->mayRun(flow: $unowned), 'nobody runs an unowned flow');
		$this->assertFalse($runner->sees(flow: $unowned));
	}//end testTheViewerRules()

	/**
	 * Runner by default; owner mode lends the owner; an ownerless flow falls back to the runner.
	 *
	 * @return void
	 */
	public function testTheCredentialIdentity(): void {
		$flow = $this->flow();
		$this->assertSame('bram', FlowCredentialIdentity::resolve(flow: $flow, runAs: 'bram'));

		$flow->setCredentialIdentity(Flow::CREDENTIAL_IDENTITY_OWNER);
		$this->assertSame('anja', FlowCredentialIdentity::resolve(flow: $flow, runAs: 'bram'));

		$flow->setCredentialIdentity('something else');
		$this->assertSame('bram', FlowCredentialIdentity::resolve(flow: $flow, runAs: 'bram'), 'an unknown value is the default');

		$ownerless = $this->flow(owner: null);
		$ownerless->setCredentialIdentity(Flow::CREDENTIAL_IDENTITY_OWNER);
		$this->assertSame('bram', FlowCredentialIdentity::resolve(flow: $ownerless, runAs: 'bram'));
		$this->assertSame('bram', FlowCredentialIdentity::resolve(flow: null, runAs: 'bram'));
	}//end testTheCredentialIdentity()
}//end class
