<?php

/**
 * Authorization decides, fail-closed: a non-member is denied; an
 * unresolvable role denies naming the role; no backend denies; no rules
 * anywhere denies everyone but an administrator; rules derive from the
 * nearest ancestor and then the plan root.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Service\Case\CasePlanAuthorizationService;
use OCA\OpenRegister\Service\Case\CasePlanTree;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Service\Case\CasePlanAct;

/**
 * Coverage of CasePlanAuthorizationService.
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanAuthorizationService::class)]
#[CoversClass(\OCA\OpenRegister\Exception\CaseAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanTree::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups::class)]
class CasePlanAuthorizationServiceTest extends TestCase {

	/**
	 * A group backend where `alice` is in `behandelaars` and `boss` is admin;
	 * the group `ghost` does not exist.
	 *
	 * @return IGroupManager The mocked backend.
	 */
	private function groupBackend(): IGroupManager {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'boss');
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $uid === 'alice' && $gid === 'behandelaars');
		$groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => $gid !== 'ghost');

		return $groups;
	}//end groups()

	/**
	 * A tree: a root stage (rules: behandelaars) with a child without rules
	 * and a grandchild with its own rules (user:carol).
	 *
	 * @return array{CasePlanTree, CaseItem, CaseItem, CaseItem} tree, root, child, grandchild.
	 */
	private function tree(): array {
		$root = CaseFixtures::row(id: 1, key: 'root', type: CaseItem::TYPE_STAGE, state: CaseItem::STATE_ACTIVE);
		$root->setAuthorizationRules(['behandelaars']);
		$root->setPlanSettings(['authorization' => ['role:beslissers']]);
		$child = CaseFixtures::row(id: 2, key: 'child', type: CaseItem::TYPE_STAGE, state: CaseItem::STATE_ACTIVE, parentId: 1);
		$child->setPlanSettings(['authorization' => ['role:beslissers']]);
		$grandchild = CaseFixtures::row(id: 3, key: 'gc', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE, parentId: 2);
		$grandchild->setAuthorizationRules(['user:carol']);
		$grandchild->setPlanSettings(['authorization' => ['role:beslissers']]);

		return [new CasePlanTree(items: [$root, $child, $grandchild]), $root, $child, $grandchild];
	}//end tree()

	/**
	 * A member passes; a non-member is denied; rules derive from the ancestor.
	 *
	 * @return void
	 */
	public function testMembershipDecidesAndRulesDeriveFromTheNearestAncestor(): void {
		[$tree, $root, $child, $grandchild] = $this->tree();
		$service = new CasePlanAuthorizationService(groupManager: $this->groupBackend());

		$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $root, tree: $tree);
		$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $child, tree: $tree);
		$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'carol'), item: $grandchild, tree: $tree);
		$this->assertSame(['behandelaars'], $service->effectiveRules(item: $child, tree: $tree));
		$this->assertSame(['role:beslissers'], $service->effectiveRules(item: null, tree: $tree), 'The root derives from the plan settings.');

		try {
			$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $grandchild, tree: $tree);
			$this->fail('alice is not carol');
		} catch (CaseAccessDeniedException $denial) {
			$this->assertStringContainsString("Verb 'enable' denied", $denial->getMessage());
		}

		$this->expectException(CaseAccessDeniedException::class);
		$service->assertMayAct(act: new CasePlanAct(verb: 'attach', actor: 'stranger'), item: $root, tree: $tree);
	}//end testMembershipDecidesAndRulesDeriveFromTheNearestAncestor()

	/**
	 * An administrator passes everything; nobody passes anonymously.
	 *
	 * @return void
	 */
	public function testAdministratorsPassAndAnonymousNeverDoes(): void {
		[$tree, , , $grandchild] = $this->tree();
		$service = new CasePlanAuthorizationService(groupManager: $this->groupBackend());

		$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'boss'), item: $grandchild, tree: $tree);
		$service->assertMayAdminister(act: new CasePlanAct(verb: 'delete-plan', actor: 'boss'), settings: []);
		$this->assertTrue($service->isAdministrator(uid: 'boss'));
		$this->assertFalse($service->isAdministrator(uid: null));
		$this->assertSame('alice', $service->assertIdentified(uid: ' alice ', verb: 'x'));

		foreach ([null, '', '  '] as $anonymous) {
			try {
				$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: $anonymous), item: $grandchild, tree: $tree);
				$this->fail('anonymous must be denied');
			} catch (CaseAccessDeniedException $denial) {
				$this->assertStringContainsString('no acting identity', $denial->getMessage());
			}
		}
	}//end testAdministratorsPassAndAnonymousNeverDoes()

	/**
	 * An unresolvable role denies NAMING THE ROLE; a resolvable one is a membership test.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRoleDeniesNamingIt(): void {
		$service = new CasePlanAuthorizationService(groupManager: $this->groupBackend());
		$item = CaseFixtures::row(id: 1, key: 'advice', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE);
		$item->setAuthorizationRules(['role:ghost']);
		$tree = new CasePlanTree(items: [$item]);

		try {
			$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
			$this->fail('ghost does not resolve');
		} catch (CaseAccessDeniedException $denial) {
			$this->assertStringContainsString("role 'ghost' does not resolve", $denial->getMessage());
		}

		$item->setAuthorizationRules(['role:behandelaars']);
		$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
		$this->addToAssertionCount(1);
	}//end testAnUnresolvableRoleDeniesNamingIt()

	/**
	 * No group backend: every membership decision denies, a role cannot resolve, nobody is admin.
	 *
	 * @return void
	 */
	public function testWithoutABackendEverythingDenies(): void {
		$service = new CasePlanAuthorizationService(groupManager: null);
		$item = CaseFixtures::row(id: 1, key: 'x', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE);
		$item->setAuthorizationRules(['behandelaars']);
		$tree = new CasePlanTree(items: [$item]);

		$this->assertFalse($service->isAdministrator(uid: 'boss'));
		try {
			$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
			$this->fail('no backend, no membership');
		} catch (CaseAccessDeniedException) {
			$this->addToAssertionCount(1);
		}

		$item->setAuthorizationRules(['role:behandelaars']);
		try {
			$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
			$this->fail('no backend, no role');
		} catch (CaseAccessDeniedException $denial) {
			$this->assertStringContainsString('no group backend', $denial->getMessage());
		}

		// user: rules need no backend.
		$item->setAuthorizationRules(['user:alice']);
		$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
	}//end testWithoutABackendEverythingDenies()

	/**
	 * A throwing backend grants nothing; no rules anywhere denies non-admins;
	 * malformed rules admit nobody.
	 *
	 * @return void
	 */
	public function testAThrowingBackendAndMissingOrMalformedRulesDeny(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willThrowException(new RuntimeException('ldap down'));
		$groups->method('isInGroup')->willThrowException(new RuntimeException('ldap down'));
		$groups->method('groupExists')->willThrowException(new RuntimeException('ldap down'));
		$service = new CasePlanAuthorizationService(groupManager: $groups);

		$this->assertFalse($service->isAdministrator(uid: 'boss'));
		$item = CaseFixtures::row(id: 1, key: 'x', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE);
		$item->setPlanSettings([]);
		$tree = new CasePlanTree(items: [$item]);
		try {
			$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
			$this->fail('no rules anywhere');
		} catch (CaseAccessDeniedException $denial) {
			$this->assertStringContainsString('no authorization is declared', $denial->getMessage());
		}

		$item->setAuthorizationRules(['behandelaars', 42, '', 'role:ghost']);
		try {
			$service->assertMayAct(act: new CasePlanAct(verb: 'enable', actor: 'alice'), item: $item, tree: $tree);
			$this->fail('throwing backend');
		} catch (CaseAccessDeniedException) {
			$this->addToAssertionCount(1);
		}

		$this->expectException(CaseAccessDeniedException::class);
		$service->assertMayAdminister(act: new CasePlanAct(verb: 'create-plan', actor: 'alice'), settings: ['authorization' => 'not-a-list']);
	}//end testAThrowingBackendAndMissingOrMalformedRulesDeny()
}//end class
