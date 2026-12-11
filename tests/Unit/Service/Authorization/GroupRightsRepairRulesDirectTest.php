<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\GroupDeclarationSources;
use OCA\OpenRegister\Service\Authorization\GroupRightsReconciler;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\Authorization\RuntimeGroupRights;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * GroupRightsReconciler::repairRules called directly on one action's rule list: a live
 * rule of a managed group that is not declared is removed, a declared rule that is missing
 * is restored (once, at the end), and everything else stays in place. Rules compare by
 * content, so a conditional rule with its keys in another order is the same rule.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class GroupRightsRepairRulesDirectTest extends TestCase {

	private function reconciler(): GroupRightsReconciler {
		$config = $this->createMock(IAppConfig::class);
		$rights = new DeclaredGroupRights(new RbacGroupCollector());
		$catalog = new SchemaCatalog(
			$this->createMock(RegisterMapperInterface::class),
			$this->createMock(SchemaMapperInterface::class),
			$this->createMock(MagicMapperInterface::class)
		);
		return new GroupRightsReconciler(
			new GroupDeclarationSources($catalog, $config),
			$rights,
			$this->createMock(IEventDispatcher::class),
			new NullLogger(),
			new RuntimeGroupRights($config, $rights)
		);
	}//end reconciler()

	public function testAnUndeclaredRightOfAManagedGroupIsRemovedAndAMissingOneRestored(): void {
		$conditional = ['group' => 'woo-beheer', 'match' => ['status' => 'concept']];
		$repair = $this->reconciler()->repairRules(
			['public', 'team-noord', 'woo-extra'],
			['woo-redactie', $conditional],
			['woo-redactie', 'woo-beheer', 'woo-extra']
		);

		$this->assertSame(['public', 'team-noord', 'woo-redactie', $conditional], $repair['rules']);
		$this->assertSame(['woo-redactie', $conditional], $repair['restored']);
		$this->assertSame(['woo-extra'], $repair['removed']);
	}//end testAnUndeclaredRightOfAManagedGroupIsRemovedAndAMissingOneRestored()

	public function testADeclaredRuleAlreadyLiveStaysWhereItIs(): void {
		$repair = $this->reconciler()->repairRules(
			[['group' => 'woo-beheer', 'match' => ['status' => 'concept']], 'woo-redactie'],
			['woo-redactie', ['match' => ['status' => 'concept'], 'group' => 'woo-beheer']],
			['woo-redactie', 'woo-beheer']
		);

		$this->assertSame([['group' => 'woo-beheer', 'match' => ['status' => 'concept']], 'woo-redactie'], $repair['rules']);
		$this->assertSame([], $repair['restored']);
		$this->assertSame([], $repair['removed']);
	}//end testADeclaredRuleAlreadyLiveStaysWhereItIs()

	public function testAReservedPrincipalAndAGrouplessRuleAreNeverRemoved(): void {
		$repair = $this->reconciler()->repairRules(['public', ['match' => ['x' => 1]]], [], ['public']);

		$this->assertSame(['public', ['match' => ['x' => 1]]], $repair['rules']);
		$this->assertSame([], $repair['removed']);
	}//end testAReservedPrincipalAndAGrouplessRuleAreNeverRemoved()

	public function testADeclaredRuleListedTwiceIsRestoredOnce(): void {
		$repair = $this->reconciler()->repairRules([], ['woo-redactie', 'woo-redactie'], ['woo-redactie']);

		$this->assertSame(['woo-redactie'], $repair['rules']);
		$this->assertSame(['woo-redactie'], $repair['restored']);
	}//end testADeclaredRuleListedTwiceIsRestoredOnce()
}//end class
