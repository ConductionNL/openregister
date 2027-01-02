<?php

/**
 * GroupRightsBlockRepair: one authorization block repaired to the declared rights.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\GroupRightsBlockRepair;
use OCA\OpenRegister\Service\Authorization\GroupRightsReconciler;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Authorization\GroupRightsBlockRepair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\DeclaredGroupRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class)]
final class GroupRightsBlockRepairTest extends TestCase {

	/**
	 * The repair under test, with the real rule reader.
	 *
	 * @return GroupRightsBlockRepair
	 */
	private static function repair(): GroupRightsBlockRepair {
		return new GroupRightsBlockRepair(rights: new DeclaredGroupRights(new RbacGroupCollector()));
	}//end repair()

	/**
	 * Each action is repaired on its own, roles is left alone, and every change is described.
	 *
	 * @return void
	 */
	public function testABlockIsRepairedPerActionAndTheChangesDescribed(): void {
		$out = self::repair()->repairBlock(
			live: ['read' => ['public', 'woo-extra'], 'update' => ['woo-redactie'], 'roles' => ['woo-extra']],
			want: ['declared' => ['read' => ['woo-redactie'], 'update' => ['woo-redactie']], 'groups' => ['woo-redactie', 'woo-extra']]
		);

		$this->assertSame(['read' => ['public', 'woo-redactie'], 'update' => ['woo-redactie'], 'roles' => ['woo-extra']], $out['block']);
		$this->assertSame(
			[
				['group' => 'woo-redactie', 'action' => 'read', 'direction' => GroupRightsReconciler::RESTORED],
				['group' => 'woo-extra', 'action' => 'read', 'direction' => GroupRightsReconciler::REMOVED],
			],
			$out['changes']
		);
	}//end testABlockIsRepairedPerActionAndTheChangesDescribed()

	/**
	 * Per action, every restored rule is described before every removed one, each in its own order.
	 *
	 * @return void
	 */
	public function testChangesListRestoredBeforeRemovedPerAction(): void {
		$out = self::repair()->repairBlock(
			live: ['read' => ['woo-extra', 'public', 'woo-old'], 'update' => ['woo-old']],
			want: [
				'declared' => ['read' => ['public', 'woo-redactie', 'woo-beheer'], 'update' => ['woo-beheer']],
				'groups'   => ['woo-redactie', 'woo-beheer', 'woo-extra', 'woo-old'],
			]
		);

		$this->assertSame(
			[
				['group' => 'woo-redactie', 'action' => 'read', 'direction' => GroupRightsReconciler::RESTORED],
				['group' => 'woo-beheer', 'action' => 'read', 'direction' => GroupRightsReconciler::RESTORED],
				['group' => 'woo-extra', 'action' => 'read', 'direction' => GroupRightsReconciler::REMOVED],
				['group' => 'woo-old', 'action' => 'read', 'direction' => GroupRightsReconciler::REMOVED],
				['group' => 'woo-beheer', 'action' => 'update', 'direction' => GroupRightsReconciler::RESTORED],
				['group' => 'woo-old', 'action' => 'update', 'direction' => GroupRightsReconciler::REMOVED],
			],
			$out['changes']
		);
	}//end testChangesListRestoredBeforeRemovedPerAction()

	/**
	 * An undeclared action that empties goes back to absent; a block that empties entirely keeps its actions as empty lists.
	 *
	 * @return void
	 */
	public function testAnEmptiedUndeclaredActionGoesBackToAbsent(): void {
		$out = self::repair()->repairBlock(live: ['delete' => ['woo-extra'], 'read' => ['public']], want: ['declared' => [], 'groups' => ['woo-extra']]);
		$this->assertSame(['read' => ['public']], $out['block']);

		$out = self::repair()->repairBlock(live: ['delete' => ['woo-extra']], want: ['declared' => [], 'groups' => ['woo-extra']]);
		$this->assertSame(['delete' => []], $out['block']);
		$this->assertSame([['group' => 'woo-extra', 'action' => 'delete', 'direction' => GroupRightsReconciler::REMOVED]], $out['changes']);
	}//end testAnEmptiedUndeclaredActionGoesBackToAbsent()

	/**
	 * A live action that is not a rule list is skipped; nothing to repair gives the block unchanged.
	 *
	 * @return void
	 */
	public function testNonListActionsAndUnchangedBlocks(): void {
		$live = ['read' => ['woo-redactie'], 'note' => 'not a list'];
		$out  = self::repair()->repairBlock(live: $live, want: ['declared' => ['read' => ['woo-redactie'], 'note' => ['woo-redactie']], 'groups' => ['woo-redactie']]);

		$this->assertSame($live, $out['block']);
		$this->assertSame([], $out['changes']);
	}//end testNonListActionsAndUnchangedBlocks()

	/**
	 * Only changed actions are written: an unchanged one keeps its place, an undeclared one that empties
	 * goes, and a declared action the block lacks comes after the live ones.
	 *
	 * @return void
	 */
	public function testOnlyChangedActionsAreWrittenInLiveOrderFirst(): void {
		$out = self::repair()->repairBlock(
			live: ['read' => ['woo-redactie'], 'update' => ['woo-extra']],
			want: ['declared' => ['create' => ['woo-redactie'], 'read' => ['woo-redactie']], 'groups' => ['woo-redactie', 'woo-extra']]
		);

		$this->assertSame(['read' => ['woo-redactie'], 'create' => ['woo-redactie']], $out['block']);
		$this->assertSame(
			[
				['group' => 'woo-extra', 'action' => 'update', 'direction' => GroupRightsReconciler::REMOVED],
				['group' => 'woo-redactie', 'action' => 'create', 'direction' => GroupRightsReconciler::RESTORED],
			],
			$out['changes']
		);
	}//end testOnlyChangedActionsAreWrittenInLiveOrderFirst()

	/**
	 * One rule list: a missing declared rule is restored, an undeclared managed one removed, others kept.
	 *
	 * @return void
	 */
	public function testRepairRules(): void {
		$repair = self::repair()->repairRules(live: ['public', 'woo-extra', 'team'], want: ['declared' => ['woo-redactie'], 'groups' => ['woo-redactie', 'woo-extra']]);

		$this->assertSame(['rules' => ['public', 'team', 'woo-redactie'], 'restored' => ['woo-redactie'], 'removed' => ['woo-extra']], $repair);
	}//end testRepairRules()
}//end class
