<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of DeclaredRuleDescriptors: one descriptor per calculation, per
 * state with a fields block and per transition with a condition, each with its
 * kind, key, label, source path, actions, condition, positive integer ceiling,
 * scope and enabled flag.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rules\DeclaredRuleDescriptors::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptorJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleEffect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleVocabulary::class)]
final class DeclaredRuleDescriptorsTest extends TestCase {

	private function fields(RuleDescriptor $descriptor): array {
		$json = $descriptor->jsonSerialize();
		unset($json['id'], $json['order']);
		return $json;
	}//end fields()

	public function testCalculationsSkipNonArrayDeclarations(): void {
		$rules = (new DeclaredRuleDescriptors('case'))->calculations(
			[
				'age'  => ['expression' => ['now' => []], 'maxObjects' => 50, 'scope' => ['property' => 'status', 'value' => 1]],
				'flat' => 'x',
				7      => ['enabled' => false, 'maxObjects' => 0],
			]
		);

		$this->assertCount(2, $rules);
		$this->assertSame(
			[
				'kind'       => RuleVocabulary::KIND_CALCULATION,
				'schema'     => 'case',
				'key'        => 'age',
				'label'      => 'age',
				'source'     => 'x-openregister-calculations.age',
				'enabled'    => true,
				'actions'    => [RuleVocabulary::ACTION_SET_VALUE],
				'condition'  => ['now' => []],
				'maxObjects' => 50,
				'scope'      => ['property' => 'status', 'value' => '1'],
			],
			$this->fields($rules[0])
		);
		$this->assertSame('7', $rules[1]->getKey());
		$this->assertFalse($rules[1]->isEnabled());
		$this->assertNull($rules[1]->getMaxObjects());
		$this->assertNull($rules[1]->getCondition());
		$this->assertNull($rules[1]->getScope());
	}//end testCalculationsSkipNonArrayDeclarations()

	public function testStateFieldRulesNeedAFieldsBlock(): void {
		$descriptors = new DeclaredRuleDescriptors('case');
		$rules       = $descriptors->stateFieldRules(
			[
				'closed' => ['fields' => ['amount' => 'readOnly'], 'condition' => ['==' => [1, 1]], 'maxObjects' => '9'],
				'open'   => ['condition' => 'x'],
				'draft'  => ['fields' => 'amount'],
				'bad'    => 'fields',
			]
		);

		$this->assertCount(1, $rules);
		$this->assertSame(
			[
				'kind'       => RuleVocabulary::KIND_STATE_FIELD_RULE,
				'schema'     => 'case',
				'key'        => 'closed',
				'label'      => 'closed',
				'source'     => 'x-openregister-lifecycle.states.closed.fields',
				'enabled'    => true,
				'actions'    => [RuleVocabulary::ACTION_HIDE_FIELD, RuleVocabulary::ACTION_READ_ONLY_FIELD, RuleVocabulary::ACTION_REQUIRE_FIELD],
				'condition'  => ['==' => [1, 1]],
				'maxObjects' => null,
				'scope'      => null,
			],
			$this->fields($rules[0])
		);
		$this->assertSame([], $descriptors->stateFieldRules('closed'));
	}//end testStateFieldRulesNeedAFieldsBlock()

	public function testLifecycleConditionsNeedACondition(): void {
		$descriptors = new DeclaredRuleDescriptors('case');
		$rules       = $descriptors->lifecycleConditions(
			[
				'close'  => ['condition' => ['var' => 'paid'], 'label' => 'Close the case', 'enabled' => 0, 'maxObjects' => -1],
				'reopen' => ['condition' => false],
				'start'  => ['condition' => null],
				'skip'   => ['label' => 'x'],
				'bad'    => 'condition',
			]
		);

		$this->assertCount(2, $rules);
		$this->assertSame(
			[
				'kind'       => RuleVocabulary::KIND_LIFECYCLE_CONDITION,
				'schema'     => 'case',
				'key'        => 'close',
				'label'      => 'Close the case',
				'source'     => 'x-openregister-lifecycle.transitions.close.condition',
				'enabled'    => true,
				'actions'    => [RuleVocabulary::ACTION_REFUSE_TRANSITION],
				'condition'  => ['var' => 'paid'],
				'maxObjects' => null,
				'scope'      => null,
			],
			$this->fields($rules[0])
		);
		$this->assertSame('reopen', $this->fields($rules[1])['label']);
		$this->assertFalse($rules[1]->getCondition());
		$this->assertSame([], $descriptors->lifecycleConditions(null));
	}//end testLifecycleConditionsNeedACondition()
}//end class
