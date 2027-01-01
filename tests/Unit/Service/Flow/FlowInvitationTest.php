<?php

/**
 * An invitation to run one flow, granted and withdrawn, read by the run
 * decision and by the engine's dispatch check side by side.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the invitation requirement of flow-invitation-path.
 */
class FlowInvitationTest extends TestCase {

	/**
	 * An enabled flow owned by anja, shared as given.
	 *
	 * @param array<int, array{type: string, id: string, permission: string}> $shares The share list.
	 *
	 * @return Flow The flow.
	 */
	private static function flow(array $shares): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-invite');
		$flow->setOwner('anja');
		$flow->setEnabled(true);
		$flow->applyShares(entries: $shares);

		return $flow;
	}//end flow()

	/**
	 * The run decision for bram, who holds `flow.update` and is in the given groups.
	 *
	 * Holding `flow.update` in every case proves the editing right plays no
	 * part: the verdict follows the invitation alone.
	 *
	 * @param array<int, string> $groups Bram's groups.
	 *
	 * @return FlowRunAuthorization The decision.
	 */
	private function authorizationForBram(array $groups): FlowRunAuthorization {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bram');

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('callerIsAdmin')->willReturn(false);
		$access->method('may')->willReturn(true);
		$access->method('groupIdsOf')->willReturn($groups);

		return new FlowRunAuthorization(access: $access);
	}//end authorizationForBram()

	/**
	 * The four cases the task names, each with its expected verdict.
	 *
	 * @return array<string, array{0: array, 1: array<int, string>, 2: string}>
	 */
	public static function invitations(): array {
		$user  = [['type' => 'user', 'id' => 'bram', 'permission' => 'run']];
		$group = [['type' => 'group', 'id' => 'finance', 'permission' => 'run']];

		return [
			'invited user'          => [$user, [], FlowRunAuthorization::ALLOWED],
			'invited group'         => [$group, ['finance'], FlowRunAuthorization::ALLOWED],
			'withdrawn invitation'  => [[], ['finance'], FlowRunAuthorization::NOT_YOURS],
			'uninvited colleague'   => [[['type' => 'user', 'id' => 'carla', 'permission' => 'run']], ['sales'], FlowRunAuthorization::NOT_YOURS],
			'read share is no invitation' => [[['type' => 'user', 'id' => 'bram', 'permission' => 'read']], [], FlowRunAuthorization::NOT_YOURS],
		];
	}//end invitations()

	/**
	 * The run decision follows the invitation, and dispatchability does not move with it.
	 *
	 * @param array              $shares   The flow's share list.
	 * @param array<int, string> $groups   Bram's groups.
	 * @param string             $expected The verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-an-invited-colleague-runs-a-private-flow
	 * @spec openspec/specs/flow-engine/spec.md#scenario-an-invitation-to-a-group-admits-its-members
	 */
	#[DataProvider('invitations')]
	public function testTheRunDecisionAndTheDispatchCheckAgree(array $shares, array $groups, string $expected): void {
		$flow = self::flow(shares: $shares);

		$this->assertSame($expected, $this->authorizationForBram(groups: $groups)->verdictFor(flow: $flow));
		$this->assertTrue(
			$flow->canDispatch(),
			'an invitation, granted or withdrawn, must not change whether the flow can be dispatched at all'
		);
	}//end testTheRunDecisionAndTheDispatchCheckAgree()

	/**
	 * Withdrawing on a stored flow refuses on the next decision: the verdict reads the list as it is now.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-withdrawn-invitation-refuses-again
	 */
	public function testWithdrawingAnInvitationRefusesTheNextRun(): void {
		$flow          = self::flow(shares: [['type' => 'group', 'id' => 'finance', 'permission' => 'run']]);
		$authorization = $this->authorizationForBram(groups: ['finance']);
		$this->assertTrue($authorization->mayRun(flow: $flow));

		$flow->applyShares(entries: []);

		$this->assertSame(FlowRunAuthorization::NOT_YOURS, $authorization->verdictFor(flow: $flow));
		$this->assertEmpty($flow->getSharedGroups(), 'the derived column must follow the list, or a query still finds the old invitation');
		$this->assertTrue($flow->canDispatch());
	}//end testWithdrawingAnInvitationRefusesTheNextRun()

	/**
	 * Where they disagree on nothing: an unowned flow is refused by both, invitation or not.
	 *
	 * @return void
	 */
	public function testAnUnownedFlowIsRefusedByBothEvenWhenInvited(): void {
		$flow = self::flow(shares: [['type' => 'user', 'id' => 'bram', 'permission' => 'run']]);
		$flow->setOwner(null);

		$this->assertSame(FlowRunAuthorization::NO_OWNER, $this->authorizationForBram(groups: [])->verdictFor(flow: $flow));
		$this->assertFalse($flow->canDispatch());
	}//end testAnUnownedFlowIsRefusedByBothEvenWhenInvited()
}//end class
