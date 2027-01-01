<?php

/**
 * Direct tests for DeclaredGroupRights::ruleKey(): one stable key per rule, whatever the key order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Authorization\DeclaredGroupRights::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class)]
final class DeclaredGroupRightsRuleKeyTest extends TestCase {

	/**
	 * The rights reader under test.
	 *
	 * @var DeclaredGroupRights
	 */
	private DeclaredGroupRights $rights;

	/**
	 * Build the reader with a real collector.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rights = new DeclaredGroupRights(collector: new RbacGroupCollector());
	}//end setUp()

	/**
	 * A plain group name is its JSON string.
	 *
	 * @return void
	 */
	public function testAGroupNameIsItsJsonString(): void {
		$this->assertSame('"medewerkers"', $this->rights->ruleKey('medewerkers'));
	}//end testAGroupNameIsItsJsonString()

	/**
	 * The same conditional rule written with its keys in another order gets the same key.
	 *
	 * @return void
	 */
	public function testKeyOrderDoesNotChangeTheKey(): void {
		$one = ['group' => 'behandelaars', 'match' => ['status' => 'open', 'afdeling' => 'zaken']];
		$two = ['match' => ['afdeling' => 'zaken', 'status' => 'open'], 'group' => 'behandelaars'];

		$this->assertSame($this->rights->ruleKey($one), $this->rights->ruleKey($two));
		$this->assertSame('{"group":"behandelaars","match":{"afdeling":"zaken","status":"open"}}', $this->rights->ruleKey($two));
	}//end testKeyOrderDoesNotChangeTheKey()

	/**
	 * A list keeps its order: two lists in another order are different rules.
	 *
	 * @return void
	 */
	public function testListOrderIsKept(): void {
		$this->assertSame('{"in":["b","a"]}', $this->rights->ruleKey(['in' => ['b', 'a']]));
		$this->assertNotSame($this->rights->ruleKey(['in' => ['a', 'b']]), $this->rights->ruleKey(['in' => ['b', 'a']]));
	}//end testListOrderIsKept()

	/**
	 * Slashes and non-ASCII text stay unescaped.
	 *
	 * @return void
	 */
	public function testSlashesAndUnicodeAreNotEscaped(): void {
		$this->assertSame('{"group":"zorg/wijk één"}', $this->rights->ruleKey(['group' => 'zorg/wijk één']));
	}//end testSlashesAndUnicodeAreNotEscaped()

	/**
	 * Scalars other than text keep their JSON form; a value JSON cannot encode gives an empty key.
	 *
	 * @return void
	 */
	public function testScalarsAndUnencodableValues(): void {
		$this->assertSame('null', $this->rights->ruleKey(null));
		$this->assertSame('42', $this->rights->ruleKey(42));
		$this->assertSame('true', $this->rights->ruleKey(true));
		$this->assertSame('', $this->rights->ruleKey("\xB1\x31"));
	}//end testScalarsAndUnencodableValues()
}//end class
