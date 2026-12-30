<?php

/**
 * Tests for PermissionMatrixDecider: one verb for one subject in the permission matrix.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixDecider;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionMatrixDeciderTest extends TestCase {

	/**
	 * A staff member asking to read.
	 *
	 * @var array{administrator: bool, principals: array<int, string>, verb: string}
	 */
	private const ASK = ['administrator' => false, 'principals' => ['staff', 'alice'], 'verb' => 'read'];

	private function decide(?array $rules, array $ask=self::ASK): array {
		return (new PermissionMatrixDecider())->decide(rules: $rules, ask: $ask);
	}

	public function testAnAdministratorHoldsEveryVerbWhateverTheRules(): void {
		$decision = $this->decide(rules: ['grants' => [], 'denied' => [], 'enforcing' => true], ask: ['administrator' => true] + self::ASK);

		$this->assertSame(
			['granted' => true, 'rule' => PermissionMatrixDecider::RULE_ADMINISTRATOR, 'level' => '', 'role' => '', 'conditional' => false],
			$decision
		);
	}

	public function testNoDecidingBlockIsTheOpenDefault(): void {
		$decision = $this->decide(rules: null);

		$this->assertTrue($decision['granted']);
		$this->assertSame(PermissionMatrixDecider::RULE_DEFAULT, $decision['rule']);
	}

	public function testAVerbTheBlockDoesNotNameIsNotGranted(): void {
		$rules    = ['grants' => [['action' => 'update', 'principal' => 'staff', 'level' => 'schema']], 'denied' => []];
		$decision = $this->decide(rules: $rules);

		$this->assertFalse($decision['granted']);
		$this->assertSame(PermissionMatrixDecider::RULE_NONE, $decision['rule']);
	}

	public function testAGrantOnTheSchemaIsTheSchemaRuleWithItsLevelAndCondition(): void {
		$rules    = ['grants' => [['action' => 'read', 'principal' => 'staff', 'level' => 'schema', 'conditional' => true]], 'denied' => []];
		$decision = $this->decide(rules: $rules);

		$this->assertSame(
			['granted' => true, 'rule' => PermissionMatrixDecider::RULE_SCHEMA, 'level' => 'schema', 'role' => '', 'conditional' => true],
			$decision
		);
	}

	public function testAGrantFromTheRegisterIsTheRegisterDefault(): void {
		$rules    = ['grants' => [['action' => 'read', 'principal' => 'alice', 'level' => 'register']], 'denied' => []];
		$decision = $this->decide(rules: $rules);

		$this->assertSame(PermissionMatrixDecider::RULE_REGISTER, $decision['rule']);
		$this->assertSame('register', $decision['level']);
	}

	public function testAGrantThroughARoleIsTheRoleRule(): void {
		$rules    = ['grants' => [['action' => 'read', 'principal' => 'staff', 'level' => 'schema', 'role' => 'editor']], 'denied' => []];
		$decision = $this->decide(rules: $rules);

		$this->assertSame(PermissionMatrixDecider::RULE_ROLE, $decision['rule']);
		$this->assertSame('editor', $decision['role']);
	}

	public function testAGrantForAnotherPrincipalDoesNotCount(): void {
		$rules    = ['grants' => [['action' => 'read', 'principal' => 'bob', 'level' => 'schema']], 'denied' => []];
		$decision = $this->decide(rules: $rules);

		$this->assertFalse($decision['granted']);
	}

	public function testAnEnforcedDenyWinsOverAGrant(): void {
		$rules    = [
			'grants'    => [['action' => 'read', 'principal' => 'staff', 'level' => 'schema']],
			'denied'    => [['action' => 'read', 'principal' => 'alice', 'level' => 'register']],
			'enforcing' => true,
		];
		$decision = $this->decide(rules: $rules);

		$this->assertFalse($decision['granted']);
		$this->assertSame(PermissionMatrixDecider::RULE_DENY, $decision['rule']);
		$this->assertSame('register', $decision['level']);
	}

	public function testAStagedDenyKeepsTheGrantButNamesTheDeny(): void {
		$rules = [
			'grants' => [['action' => 'read', 'principal' => 'staff', 'level' => 'schema']],
			'denied' => [['action' => 'read', 'principal' => 'staff', 'level' => 'schema']],
		];

		$granted = $this->decide(rules: $rules);
		$this->assertTrue($granted['granted']);
		$this->assertSame(PermissionMatrixDecider::RULE_DENY_STAGED, $granted['rule']);

		$rules['grants'] = [];
		$this->assertFalse($this->decide(rules: $rules)['granted']);
	}

	public function testTheExporterKeepsTheSameRuleLabels(): void {
		$this->assertSame('deny-staged', PermissionMatrixExporter::RULE_DENY_STAGED);
		$this->assertSame(PermissionMatrixDecider::RULE_REGISTER, PermissionMatrixExporter::RULE_REGISTER);
		$this->assertSame('object-grant', PermissionMatrixExporter::RULE_OBJECT);
	}
}//end class
