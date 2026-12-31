<?php

/**
 * Direct tests for JourneyRepeatingWriteCheck::findings, called on a real JourneyDefinition
 * without the authoring validator in front of it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck;
use OCA\OpenRegister\Service\Form\JourneyStepContext;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class JourneyRepeatingWriteFindingsDirectTest extends TestCase {

	private function check(): JourneyRepeatingWriteCheck {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s'], '%s', $text), $parameters)
		);

		return new JourneyRepeatingWriteCheck($l10n);
	}

	private function journey(): JourneyDefinition {
		return new JourneyDefinition('aanvraag', [
			'steps' => [
				[
					'id' => 'kies',
					'type' => 'form',
					'fields' => [
						['key' => 'producten', 'type' => 'product-list', 'columns' => [['key' => 'product', 'options' => ['parkeren', 'afval']]]],
						'toelichting',
						['key' => 'naam', 'type' => 'text'],
					],
				],
				['id' => 'indienen', 'type' => 'review'],
			],
		]);
	}

	/**
	 * @param array<int, array<string, mixed>> $findings The findings.
	 *
	 * @return string[]
	 */
	private function codes(array $findings): array {
		return array_column($findings, 'code');
	}

	public function testAWellFormedRepeatingWriteAndOneBundleHaveNoFindings(): void {
		$writes = [
			['as' => 'bundel', 'bundle' => true, 'register' => 'r', 'schema' => 's'],
			[
				'forEach' => 'producten',
				'targetBy' => 'product',
				'targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p'], 'afval' => ['register' => 'r', 'schema' => 'a']],
			],
		];

		$this->assertSame([], $this->check()->findings($writes, new JourneyStepContext(stepId: 'indienen', journey: $this->journey())));
	}

	public function testEachFindingNamesTheStepTheWriteAndTheProduct(): void {
		$writes = [
			[
				'forEach' => 'producten',
				'targetBy' => 'product',
				'targets' => ['parkeren' => ['register' => 'r']],
			],
		];

		$findings = $this->check()->findings($writes, new JourneyStepContext(stepId: 'indienen', journey: $this->journey()));

		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_INVALID, JourneyRepeatingWriteCheck::TARGET_MISSING], $this->codes($findings));
		$this->assertSame(
			[
				'step' => 'indienen',
				'write' => 'write0',
				'property' => '',
				'code' => 'write-target-invalid',
				'message' => 'parkeren: the target needs a register and a schema.',
				'product' => 'parkeren',
			],
			$findings[0]
		);
		$this->assertSame('afval', $findings[1]['product']);
		$this->assertSame('afval can be chosen for product, but the write has no target for it.', $findings[1]['message']);
	}

	public function testANumberLikeValueMatchesItsTargetAndEveryMissingValueIsNamedInListOrder(): void {
		$journey = new JourneyDefinition('aanvraag', [
			'steps' => [
				[
					'id' => 'kies',
					'type' => 'form',
					'fields' => [
						['key' => 'regels', 'type' => 'product-list', 'columns' => [['key' => 'code', 'options' => ['10', 'b', '20', 'a']]]],
					],
				],
				['id' => 'indienen', 'type' => 'review'],
			],
		]);
		$writes  = [
			[
				'forEach' => 'regels',
				'targetBy' => 'code',
				'targets' => ['10' => ['register' => 'r', 'schema' => 's'], 'a' => ['register' => 'r', 'schema' => 't']],
			],
		];

		$findings = $this->check()->findings($writes, new JourneyStepContext(stepId: 'indienen', journey: $journey));

		// The key '10' is stored as the integer 10 and still matches the value '10'.
		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_MISSING, JourneyRepeatingWriteCheck::TARGET_MISSING], $this->codes($findings));
		$this->assertSame(['b', '20'], array_column($findings, 'product'));
		$this->assertSame([0, 1], array_keys($findings));
	}

	public function testAWriteThatRepeatsOverNoListOrNothing(): void {
		$check = $this->check();

		$this->assertSame(
			[JourneyRepeatingWriteCheck::FOREACH_NOT_A_LIST],
			$this->codes($check->findings([['forEach' => 'toelichting']], new JourneyStepContext(stepId: 'indienen', journey: $this->journey())))
		);
		$this->assertSame(
			[JourneyRepeatingWriteCheck::FOREACH_NOT_A_LIST],
			$this->codes($check->findings([['forEach' => 'naam']], new JourneyStepContext(stepId: 'indienen', journey: $this->journey()))),
			'a declared field that holds no items is no list'
		);
		$this->assertSame(
			[JourneyRepeatingWriteCheck::FOREACH_INVALID],
			$this->codes($check->findings([['forEach' => '  ']], new JourneyStepContext(stepId: 'indienen', journey: $this->journey())))
		);
	}

	public function testTargetsWithoutRepeatingOrWithoutTargetBy(): void {
		$write    = ['as' => ' zaak ', 'targets' => ['x' => ['register' => 'r', 'schema' => 's']]];
		$findings = $this->check()->findings([$write], new JourneyStepContext(stepId: 'indienen', journey: $this->journey()));

		$this->assertSame(
			[JourneyRepeatingWriteCheck::TARGETS_WITHOUT_FOREACH, JourneyRepeatingWriteCheck::TARGET_BY_MISSING],
			$this->codes($findings)
		);
		$this->assertSame('zaak', $findings[0]['write']);
	}

	public function testABundleThatRepeatsAndASecondBundle(): void {
		$writes = [
			['bundle' => true],
			['bundle' => true, 'forEach' => 'producten'],
		];

		$findings = $this->check()->findings($writes, new JourneyStepContext(stepId: 'indienen', journey: $this->journey()));

		$this->assertSame([JourneyRepeatingWriteCheck::BUNDLE_REPEATS, JourneyRepeatingWriteCheck::BUNDLE_TWICE], $this->codes($findings));
		$this->assertSame('write1', $findings[0]['write']);
	}

	public function testTheFindingsOfOneWriteComeInTheirFixedOrder(): void {
		$check = $this->check();

		$this->assertSame(
			[JourneyRepeatingWriteCheck::FOREACH_INVALID, JourneyRepeatingWriteCheck::TARGETS_WITHOUT_FOREACH, JourneyRepeatingWriteCheck::TARGET_BY_MISSING],
			$this->codes($check->findings([['forEach' => 5, 'targets' => ['x' => ['register' => 'r', 'schema' => 's']]]], new JourneyStepContext(stepId: 'indienen', journey: $this->journey())))
		);
		$this->assertSame(
			[JourneyRepeatingWriteCheck::TARGETS_WITHOUT_FOREACH],
			$this->codes($check->findings([['targetBy' => 'product']], new JourneyStepContext(stepId: 'indienen', journey: $this->journey()))),
			'targetBy alone is only out of place, not missing'
		);
		$notAList = $check->findings([['forEach' => ' toelichting ', 'targetBy' => 'product', 'targets' => []]], new JourneyStepContext(stepId: 'indienen', journey: $this->journey()));
		$this->assertSame([JourneyRepeatingWriteCheck::FOREACH_NOT_A_LIST], $this->codes($notAList));
		$this->assertSame(
			'A write of step indienen repeats over toelichting, which is not a list answer of this step or an earlier one.',
			$notAList[0]['message']
		);
	}
}
