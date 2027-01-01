<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of MetadataConditionFindings' pure side: rule lists per action
 * and per denied action, match rules and their principal, findings only for
 * unknown metadata keys the edit adds (a stored identical condition is held,
 * a changed value is new), and assertNone.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\AuthorizationBlockException;
use OCA\OpenRegister\Service\Rbac\AuthorizationEdit;
use OCA\OpenRegister\Service\Rbac\MetadataConditionFindings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MetadataConditionFindingsDirectTest extends TestCase {

	public function testRuleListsPerActionAndPerDeniedAction(): void {
		$findings = new MetadataConditionFindings();
		$this->assertSame([], $findings->ruleLists(null));
		$this->assertSame(
			[
				'read' => [['group' => 'kcc']],
				'deny delete' => [['user' => 'bo']],
				'deny update' => [],
			],
			$findings->ruleLists([
				'read' => [['group' => 'kcc']],
				'update' => ['group' => 'not a list'],
				'create' => 'open',
				'deny' => ['delete' => [['user' => 'bo']], 'update' => [], 'read' => 'all'],
			])
		);
	}//end testRuleListsPerActionAndPerDeniedAction()

	public function testMatchRulesAndTheirPrincipal(): void {
		$findings = new MetadataConditionFindings();
		$this->assertSame(
			[
				['label' => 'read', 'principal' => 'group "kcc"', 'match' => ['_owner' => '$userId']],
				['label' => 'deny delete', 'principal' => 'an unnamed principal', 'match' => []],
			],
			$findings->matchRules([
				'read' => [['group' => 'kcc', 'match' => ['_owner' => '$userId']], ['group' => 'b'], 'loose', ['group' => 'c', 'match' => 'x']],
				'deny' => ['delete' => [['match' => []]]],
			])
		);

		$this->assertSame('group "kcc"', $findings->principalOf(['group' => 'kcc', 'user' => 'bo']));
		$this->assertSame('user "bo"', $findings->principalOf(['group' => ['kcc'], 'user' => 'bo']));
		$this->assertSame('an unnamed principal', $findings->principalOf(['user' => 5]));
	}//end testMatchRulesAndTheirPrincipal()

	public function testFindingsNameOnlyTheUnknownKeysAnEditAdds(): void {
		$findings = new MetadataConditionFindings();
		$authorization = ['read' => [['group' => 'kcc', 'match' => ['_owner' => '$userId', '_bogus' => 1, 'status' => 'open']]]];

		$found = $findings->findings(new AuthorizationEdit($authorization), 'schema "zaak"');
		$this->assertCount(1, $found);
		$this->assertStringStartsWith(
			'The read rule for group "kcc" in schema "zaak" has a condition on "_bogus", which is not metadata records carry, so it can never match.'
			.' Keys starting with "_" or "@self." name record metadata: id, slug, name,',
			$found[0]
		);
		$this->assertStringEndsWith(', expires, uuid.', $found[0]);

		$this->assertSame([], $findings->findings(new AuthorizationEdit($authorization, $authorization), 'schema "zaak"'));

		$changed = ['read' => [['group' => 'kcc', 'match' => ['_bogus' => 2]]]];
		$this->assertCount(1, $findings->findings(new AuthorizationEdit($changed, $authorization), 'x'));

		$otherGroup = ['read' => [['group' => 'other', 'match' => ['_bogus' => 1]]]];
		$this->assertCount(1, $findings->findings(new AuthorizationEdit($otherGroup, $authorization), 'x'));

		$deny = ['deny' => ['read' => [['user' => 'bo', 'match' => ['@self.nope' => true]]]]];
		$denied = $findings->findings(new AuthorizationEdit($deny), 'register "r"');
		$this->assertStringStartsWith('The deny read rule for user "bo" in register "r" has a condition on "@self.nope"', $denied[0]);
	}//end testFindingsNameOnlyTheUnknownKeysAnEditAdds()

	public function testAssertNoneJoinsTheFindings(): void {
		$findings = new MetadataConditionFindings();
		$findings->assertNone([]);

		$this->expectException(AuthorizationBlockException::class);
		$this->expectExceptionMessage('First. Second.');
		$findings->assertNone(['First.', 'Second.']);
	}//end testAssertNoneJoinsTheFindings()
}//end class
