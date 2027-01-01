<?php

/**
 * Direct tests for the TermRule constructor: its defaults and the fields it keeps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\RedactionPolicy\TermRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TypeError;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\TermRule::class)]
final class TermRuleConstructorTest extends TestCase {

	/**
	 * Only a uuid and a list: any entity type, no match rules, organisation-wide, local layer.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$rule = new TermRule(['uuid' => 'r', 'list' => TermRule::LIST_NEVER]);

		$this->assertSame('r', $rule->uuid);
		$this->assertSame(TermRule::LIST_NEVER, $rule->list);
		$this->assertNull($rule->entityType);
		$this->assertSame([], $rule->matchRules);
		$this->assertSame([], $rule->bases);
		$this->assertNull($rule->requestRef);
		$this->assertNull($rule->slug);
		$this->assertSame('local', $rule->layer);
	}//end testDefaults()

	/**
	 * Every given field is kept as given.
	 *
	 * @return void
	 */
	public function testKeepsEveryField(): void {
		$rule = new TermRule(
			[
				'uuid'       => 'u-1',
				'list'       => TermRule::LIST_ALWAYS,
				'entityType' => 'PERSON',
				'matchRules' => [['type' => 'exact', 'value' => 'Jan']],
				'bases'      => ['5.1.2e'],
				'requestRef' => 'woo-1',
				'slug'       => 'jan',
				'layer'      => 'base',
			]
		);

		$this->assertSame('PERSON', $rule->entityType);
		$this->assertSame([['type' => 'exact', 'value' => 'Jan']], $rule->matchRules);
		$this->assertSame(['5.1.2e'], $rule->bases);
		$this->assertSame('woo-1', $rule->requestRef);
		$this->assertSame('jan', $rule->slug);
		$this->assertSame('base', $rule->layer);
	}//end testKeepsEveryField()

	/**
	 * A field of the wrong type is refused, as the typed constructor arguments did.
	 *
	 * @return void
	 */
	public function testRefusesAWronglyTypedField(): void {
		$this->expectException(TypeError::class);
		new TermRule(['uuid' => 'r', 'list' => TermRule::LIST_ALWAYS, 'layer' => 3]);
	}//end testRefusesAWronglyTypedField()
}//end class
