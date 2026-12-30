<?php

/**
 * Tests for the next-rule checks of a journey step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers take positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\JourneyNextRuleCheck;
use OCA\OpenRegister\Service\Form\JourneyStepContext;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rule to a declared step with known operators passes; an unknown target or operator is named.
 */
#[CoversClass(JourneyNextRuleCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\LocalConditionEvaluator::class)]
class JourneyNextRuleCheckTest extends TestCase {

	/**
	 * The findings for one step of a journey with steps `a` and `b`.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function findings(array $step): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$journey = new JourneyDefinition(id: 'j', body: ['steps' => [['id' => 'a'], ['id' => 'b']]]);

		return (new JourneyNextRuleCheck(conditions: new LocalConditionEvaluator(), l10n: $l10n))
			->findings(step: $step, context: new JourneyStepContext(stepId: 'a', journey: $journey));
	}//end findings()

	/**
	 * Rules to declared steps, with and without a known condition, give nothing.
	 *
	 * @return void
	 */
	public function testSoundRulesPass(): void {
		$step = ['id' => 'a', 'next' => [['when' => ['field' => 'kind', 'op' => 'eq', 'value' => 'x'], 'step' => 'b'], ['step' => 'a']]];

		$this->assertSame(expected: [], actual: $this->findings(step: $step));
	}//end testSoundRulesPass()

	/**
	 * A step without rules gives nothing.
	 *
	 * @return void
	 */
	public function testAStepWithoutRulesPasses(): void {
		$this->assertSame(expected: [], actual: $this->findings(step: ['id' => 'a']));
	}//end testAStepWithoutRulesPasses()

	/**
	 * A rule to an undeclared step, and a rule naming no step, are each named once.
	 *
	 * @return void
	 */
	public function testAnUnknownTargetIsNamed(): void {
		$findings = $this->findings(step: ['id' => 'a', 'next' => [['step' => 'zzz'], 'not a rule']]);

		$this->assertSame(
			expected: [JourneyNextRuleCheck::NEXT_TARGET, JourneyNextRuleCheck::NEXT_TARGET],
			actual: array_column($findings, 'code')
		);
		$this->assertSame(expected: ['a', 'a'], actual: array_column($findings, 'step'));
	}//end testAnUnknownTargetIsNamed()

	/**
	 * A rule whose condition uses an unknown operator is named, its target being sound.
	 *
	 * @return void
	 */
	public function testAnUnknownOperatorIsNamed(): void {
		$findings = $this->findings(step: ['id' => 'a', 'next' => [['when' => ['field' => 'kind', 'op' => 'like', 'value' => 'x'], 'step' => 'b']]]);

		$this->assertSame(expected: [JourneyNextRuleCheck::NEXT_OPERATOR], actual: array_column($findings, 'code'));
	}//end testAnUnknownOperatorIsNamed()
}//end class
