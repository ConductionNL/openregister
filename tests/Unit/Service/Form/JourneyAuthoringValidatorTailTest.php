<?php

/**
 * JourneyAuthoringValidatorTailTest: a fixed mapping value that is not a write reference is a plain value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\JourneyAuthoringValidator;
use OCA\OpenRegister\Service\Form\JourneyWriteReferences;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Fixed values in a journey write.
 */
#[CoversClass(JourneyAuthoringValidator::class)]
#[CoversClass(JourneyWriteReferences::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FixedValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyFieldNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
#[UsesClass(LocalConditionEvaluator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepContext::class)]
class JourneyAuthoringValidatorTailTest extends TestCase {

	/**
	 * Fixed values that are text or a multi-key object are not write references and raise no finding.
	 *
	 * @return void
	 */
	public function testPlainFixedValuesAreNotWriteReferences(): void {
		$contact = new Schema();
		$contact->setSlug('contact');
		$contact->setRequired(['email']);
		$contact->setConfiguration([]);
		$contact->setProperties(['email' => ['type' => 'string'], 'name' => ['type' => 'string'], 'meta' => ['type' => 'object']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($contact);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s', '%3$s'], '%s', $text), $parameters)
		);

		$validator = new JourneyAuthoringValidator(
			schemas: $schemas,
			destinations: new FormDestinationValidator(l10n: $l10n, rules: new FormFieldRules()),
			conditions: new LocalConditionEvaluator(),
			l10n: $l10n
		);

		$findings = $validator->validate(
			body: [
				'access' => 'anonymous',
				'steps' => [
					[
						'id' => 'contact',
						'type' => 'form',
						'writes' => [[
							'register' => 'crm',
							'schema' => 'contact',
							'mapping' => [
								'fields' => [['field' => 'mail', 'property' => 'email', 'type' => 'email']],
								'fixed' => ['name' => 'Ada Lovelace', 'meta' => ['source' => 'portal', '$write' => 'not alone']],
							],
						]],
					],
					['id' => 'done', 'type' => 'confirmation'],
				],
			]
		);

		$this->assertNotContains(JourneyAuthoringValidator::WRITE_REFERENCE, array_column($findings, 'code'));
	}//end testPlainFixedValuesAreNotWriteReferences()
}//end class
