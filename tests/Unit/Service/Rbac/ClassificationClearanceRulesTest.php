<?php

/**
 * ClassificationClearanceRulesTest — a scale's clearance rules decide who is cleared, as the block declared them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ClassificationClearanceRules;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearanceRules::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
final class ClassificationClearanceRulesTest extends TestCase {

	public function testEmptyRulesClearNobodyAndBindNoAdministrator(): void {
		$rules = new ClassificationClearanceRules();

		self::assertSame([[], null, false], [$rules->clearances, $rules->default, $rules->bindsAdmin]);
	}//end testEmptyRulesClearNobodyAndBindNoAdministrator()

	public function testAScaleBuiltFromRulesEqualsTheScaleItsBlockDeclares(): void {
		$block = [
			'property' => 'rubricering',
			'levels' => ['openbaar', 'intern', 'geheim'],
			'clearances' => [['group' => 'recherche', 'level' => 'geheim']],
			'default' => 'openbaar',
		];

		$built = new ClassificationScale(
			property: 'rubricering',
			levels: ['openbaar', 'intern', 'geheim'],
			rules: new ClassificationClearanceRules(clearances: [['group' => 'recherche', 'level' => 'geheim']], default: 'openbaar')
		);

		self::assertEquals(ClassificationScale::fromBlock(block: $block), $built);
		self::assertSame('rubricering', $built->property());
	}//end testAScaleBuiltFromRulesEqualsTheScaleItsBlockDeclares()

	public function testAScaleWithoutRulesEqualsOneWithEmptyRules(): void {
		self::assertEquals(
			new ClassificationScale(property: 'p', levels: ['a'], rules: new ClassificationClearanceRules()),
			new ClassificationScale(property: 'p', levels: ['a'])
		);
	}//end testAScaleWithoutRulesEqualsOneWithEmptyRules()
}//end class
