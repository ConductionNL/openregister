<?php

/**
 * Direct tests for AuthorizationRuleEvaluator::rulesNameGroup() and entryNamesGroup().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator::class)]
final class AuthorizationRulesNameGroupTest extends TestCase {

	/**
	 * A rule list names a group as a plain entry or as an entry's `group`, compared strictly.
	 *
	 * @return void
	 */
	public function testRulesNameGroup(): void {
		$rules = new AuthorizationRuleEvaluator();

		$this->assertTrue($rules->rulesNameGroup(['admin', 'medewerkers'], 'medewerkers'));
		$this->assertTrue($rules->rulesNameGroup([['group' => 'behandelaars', 'match' => ['status' => 'open']]], 'behandelaars'));
		$this->assertFalse($rules->rulesNameGroup([['groep' => 'behandelaars'], 'admin'], 'behandelaars'));
		$this->assertFalse($rules->rulesNameGroup(['Medewerkers'], 'medewerkers'));
		$this->assertFalse($rules->rulesNameGroup([], 'medewerkers'));
		$this->assertFalse($rules->rulesNameGroup('medewerkers', 'medewerkers'));
		$this->assertFalse($rules->rulesNameGroup(null, 'medewerkers'));
	}

	/**
	 * One entry names a group as itself or under `group`; other shapes name none.
	 *
	 * @return void
	 */
	public function testEntryNamesGroup(): void {
		$rules = new AuthorizationRuleEvaluator();

		$this->assertTrue($rules->entryNamesGroup('public', 'public'));
		$this->assertTrue($rules->entryNamesGroup(['group' => 'public'], 'public'));
		$this->assertFalse($rules->entryNamesGroup(['public'], 'public'));
		$this->assertFalse($rules->entryNamesGroup(7, '7'));
		$this->assertFalse($rules->entryNamesGroup(['group' => 7], '7'));
	}
}
