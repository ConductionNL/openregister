<?php

/**
 * Direct tests for LinkedTypesRule::knownLinkedTypes(): a stored linkedTypes list keeps only the types the
 * app still knows, in their stored order, and a list holding a non-string is dropped whole.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema\LinkedTypesRule;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\Schema\LinkedTypesRule
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class LinkedTypesRuleKnownTest extends TestCase {

	/**
	 * Every legacy type is known and kept, in the order it was stored.
	 *
	 * @return void
	 */
	public function testEveryLegacyTypeIsKeptInStoredOrder(): void {
		$legacy = ['deck', 'talk', 'calendar', 'todos', 'notes', 'contacts', 'mail', 'files'];

		$this->assertSame($legacy, (new LinkedTypesRule())->knownLinkedTypes($legacy));
	}

	/**
	 * Unknown types are dropped and the rest is re-indexed from zero.
	 *
	 * @return void
	 */
	public function testUnknownTypesAreDroppedAndTheListReindexed(): void {
		$this->assertSame(
			['mail', 'deck'],
			(new LinkedTypesRule())->knownLinkedTypes(['no-such-type', 'mail', 'Mail', ' deck', 'deck', ''])
		);
	}

	/**
	 * A list holding any non-string is dropped whole, even when its strings are known.
	 *
	 * @return void
	 */
	public function testAListWithANonStringKeepsNothing(): void {
		$rule = new LinkedTypesRule();

		$this->assertSame([], $rule->knownLinkedTypes(['mail', 7]));
		$this->assertSame([], $rule->knownLinkedTypes([null, 'files']));
		$this->assertSame([], $rule->knownLinkedTypes(['files', ['mail']]));
	}

	/**
	 * An empty list stays empty.
	 *
	 * @return void
	 */
	public function testAnEmptyListStaysEmpty(): void {
		$this->assertSame([], (new LinkedTypesRule())->knownLinkedTypes([]));
	}
}//end class
