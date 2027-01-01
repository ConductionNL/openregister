<?php

/**
 * Which actions an authorization edit gives to someone new.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\AddedGrants;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see AddedGrants}.
 */
class AddedGrantsTest extends TestCase {

	/**
	 * A group added to an action's rule grants that action.
	 *
	 * @return void
	 */
	public function testAGroupAddedToAnActionGrantsIt(): void {
		$this->assertSame(
			['delete'],
			(new AddedGrants())->between(
				old: ['read' => ['redactie'], 'delete' => ['beheer']],
				new: ['read' => ['redactie'], 'delete' => ['beheer', 'redactie']]
			)
		);
	}//end testAGroupAddedToAnActionGrantsIt()

	/**
	 * A new action key grants that action.
	 *
	 * @return void
	 */
	public function testANewActionGrantsIt(): void {
		$this->assertSame(['update'], (new AddedGrants())->between(old: ['read' => ['redactie']], new: ['read' => ['redactie'], 'update' => ['redactie']]));
	}//end testANewActionGrantsIt()

	/**
	 * Keeping, reordering or removing entries grants nothing.
	 *
	 * @return void
	 */
	public function testKeepingReorderingOrRemovingGrantsNothing(): void {
		$old = ['read' => ['a', 'b'], 'delete' => ['beheer', 'redactie']];

		$this->assertSame([], (new AddedGrants())->between(old: $old, new: $old));
		$this->assertSame([], (new AddedGrants())->between(old: $old, new: ['read' => ['b', 'a'], 'delete' => ['beheer', 'redactie']]));
		$this->assertSame([], (new AddedGrants())->between(old: $old, new: ['read' => ['a']]));
	}//end testKeepingReorderingOrRemovingGrantsNothing()

	/**
	 * A rule object is compared by content, not by key order; a changed rule is a new grant.
	 *
	 * @return void
	 */
	public function testARuleObjectIsComparedByContent(): void {
		$old = ['update' => [['group' => 'redactie', 'match' => ['assignee' => '$userId']]]];

		$this->assertSame([], (new AddedGrants())->between(old: $old, new: ['update' => [['match' => ['assignee' => '$userId'], 'group' => 'redactie']]]));
		$this->assertSame(['update'], (new AddedGrants())->between(old: $old, new: ['update' => [['group' => 'redactie']]]));
	}//end testARuleObjectIsComparedByContent()

	/**
	 * A block sent as JSON text is read as its decoded form, and no block grants nothing.
	 *
	 * @return void
	 */
	public function testJsonTextAndNullBlocksAreRead(): void {
		$this->assertSame(['manage'], (new AddedGrants())->between(old: '{"read":["a"]}', new: '{"read":["a"],"manage":["a"]}'));
		$this->assertSame(['read'], (new AddedGrants())->between(old: null, new: ['read' => ['a']]));
		$this->assertSame([], (new AddedGrants())->between(old: ['read' => ['a']], new: null));
	}//end testJsonTextAndNullBlocksAreRead()

	/**
	 * A key whose value is not a list of rules, such as a role matrix, is not an action rule.
	 *
	 * @return void
	 */
	public function testAKeyThatIsNotAnActionListIsIgnored(): void {
		$this->assertSame([], (new AddedGrants())->between(old: [], new: ['matrix' => ['field' => 'role', 'rows' => []], 0 => ['x']]));
	}//end testAKeyThatIsNotAnActionListIsIgnored()

	/**
	 * A group added to a role in the role matrix grants every action of that role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testAGroupAddedToARoleGrantsTheRolesActions(): void {
		$definitions = [['name' => 'viewer', 'actions' => ['read']], ['name' => 'editor', 'actions' => ['read', 'update', 'delete']]];

		$this->assertSame(
			['read', 'update', 'delete'],
			(new AddedGrants())->between(
				old: ['roles' => ['viewer' => ['public'], 'editor' => ['behandelaars']]],
				new: ['roles' => ['viewer' => ['public'], 'editor' => ['behandelaars', 'stagiairs']]],
				definitions: $definitions
			)
		);
		$this->assertSame(
			[],
			(new AddedGrants())->between(
				old: ['roles' => ['editor' => ['behandelaars', 'stagiairs']]],
				new: ['roles' => ['editor' => ['stagiairs']]],
				definitions: $definitions
			),
			'removing a group from a role grants nothing'
		);
	}//end testAGroupAddedToARoleGrantsTheRolesActions()

	/**
	 * A group moved to a role that already holds an action through a plain rule grants only what is new.
	 *
	 * @return void
	 */
	public function testARoleAndAPlainRuleCountTogether(): void {
		$definitions = [['name' => 'editor', 'actions' => ['read', 'update']]];

		$this->assertSame(
			['update'],
			(new AddedGrants())->between(
				old: ['read' => ['stagiairs']],
				new: ['roles' => ['editor' => ['stagiairs']]],
				definitions: $definitions
			)
		);
	}//end testARoleAndAPlainRuleCountTogether()

	/**
	 * A role definition that gains an action, or a new role, is reported per role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARoleDefinitionThatGainsAnActionIsReported(): void {
		$this->assertSame(
			['editor' => ['delete'], 'auditor' => ['read']],
			(new AddedGrants())->roleActionsAdded(
				old: [['name' => 'viewer', 'actions' => ['read']], ['name' => 'editor', 'actions' => ['read', 'update']]],
				new: [['name' => 'viewer', 'actions' => ['read']], ['name' => 'editor', 'actions' => ['update', 'read', 'delete']], ['name' => 'auditor', 'actions' => ['read']]]
			)
		);
		$this->assertSame([], (new AddedGrants())->roleActionsAdded(old: null, new: [['name' => '', 'actions' => ['read']], 'junk']));
	}//end testARoleDefinitionThatGainsAnActionIsReported()
	/**
	 * A role matrix entry that is not a role name with groups, an unknown role, or a matrix without definitions grants nothing.
	 *
	 * @return void
	 */
	public function testAMalformedRoleMatrixGrantsNothing(): void {
		$definitions = [['name' => 'editor', 'actions' => ['update']], 'junk', ['name' => 7, 'actions' => ['read']]];

		$this->assertSame(
			[],
			(new AddedGrants())->between(old: [], new: '{"roles":{"editor":"stagiairs","ghost":["x"]}}', definitions: $definitions)
		);
		$this->assertSame([], (new AddedGrants())->between(old: [], new: ['roles' => ['editor' => ['x']]]));
		$this->assertSame([], (new AddedGrants())->between(old: [], new: ['roles' => 'editor'], definitions: $definitions));
		$this->assertSame(['update'], (new AddedGrants())->between(old: '{"roles":{"editor":[]}}', new: '{"roles":{"editor":["x"]}}', definitions: $definitions));
	}//end testAMalformedRoleMatrixGrantsNothing()

	/**
	 * Two roles that share an action both add their groups to it: a later role does not hide an earlier one's group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testRolesSharingAnActionKeepEachOthersGroups(): void {
		$definitions = [['name' => 'viewer', 'actions' => ['read']], ['name' => 'editor', 'actions' => ['read', 'update']]];

		$this->assertSame(
			['read'],
			(new AddedGrants())->between(
				old: ['roles' => ['viewer' => ['public'], 'editor' => ['behandelaars']]],
				new: ['roles' => ['viewer' => ['public', 'stagiairs'], 'editor' => ['behandelaars']]],
				definitions: $definitions
			)
		);
	}//end testRolesSharingAnActionKeepEachOthersGroups()
}//end class
