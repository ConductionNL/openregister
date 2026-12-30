<?php

/**
 * A journey step, next rule or write reference of the wrong shape is refused, not read as a value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\JourneyAuthoringValidator;
use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Shape edges of the author-time checks: a step that is not an object, an id
 * that is not text, a next rule that is not an object, and a write reference
 * naming no earlier write.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyAuthoringValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\LocalConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FixedValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepContext::class)]
class JourneyAuthoringValidatorShapeTest extends TestCase {

	/**
	 * The validator, with `contact` the only schema the author can see.
	 *
	 * @return JourneyAuthoringValidator The validator.
	 */
	private function validator(): JourneyAuthoringValidator {
		$contact = new Schema();
		$contact->setSlug('contact');
		$contact->setRequired([]);
		$contact->setConfiguration([]);
		$contact->setProperties(['email' => ['type' => 'string'], 'parent' => ['type' => 'string']]);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($contact): Schema {
				if ($id === 'contact') {
					return $contact;
				}

				throw new DoesNotExistException('No schema.');
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s', '%3$s'], '%s', $text), $parameters)
		);

		return new JourneyAuthoringValidator(
			schemas: $schemas,
			destinations: new FormDestinationValidator(l10n: $l10n, rules: new FormFieldRules()),
			conditions: new LocalConditionEvaluator(),
			l10n: $l10n
		);
	}//end validator()

	/**
	 * A step that is not an object, or whose id is not text, is named by its position.
	 *
	 * @return void
	 */
	public function testAStepWithoutATextIdIsNamedByItsPosition(): void {
		$findings = $this->validator()->validate(
			body: ['access' => 'anonymous', 'steps' => ['form', ['id' => 7, 'type' => 'form'], ['id' => 'done', 'type' => 'confirmation']]]
		);

		$this->assertSame([JourneyAuthoringValidator::STEP_ID, JourneyAuthoringValidator::STEP_ID], array_column($findings, 'code'));
		$this->assertSame(['#1', '#2'], array_column($findings, 'step'));
	}//end testAStepWithoutATextIdIsNamedByItsPosition()

	/**
	 * A next rule that is not an object leads nowhere; a `when` that is not an object is no condition.
	 *
	 * @return void
	 */
	public function testANextRuleOfTheWrongShapeLeadsNowhere(): void {
		$findings = $this->validator()->validate(
			body: [
				'access' => 'anonymous',
				'steps' => [
					['id' => 'about', 'type' => 'form', 'next' => ['done', ['step' => 'done', 'when' => 'always'], ['step' => 9]]],
					['id' => 'done', 'type' => 'confirmation'],
				],
			]
		);

		$this->assertSame([JourneyAuthoringValidator::NEXT_TARGET, JourneyAuthoringValidator::NEXT_TARGET], array_column($findings, 'code'));
		$this->assertSame(['about', 'about'], array_column($findings, 'step'));
	}//end testANextRuleOfTheWrongShapeLeadsNowhere()

	/**
	 * A `{ "$write": "<as>" }` value naming no earlier write of the step is refused; one naming an earlier write is not.
	 *
	 * @return void
	 */
	public function testAWriteReferenceMustNameAnEarlierWriteOfTheStep(): void {
		$findings = $this->validator()->validate(
			body: [
				'access' => 'anonymous',
				'steps' => [
					[
						'id' => 'contact',
						'type' => 'form',
						'writes' => [
							['register' => 'crm', 'schema' => 'contact', 'as' => 'first', 'mapping' => ['fixed' => ['parent' => ['$write' => 'later']]]],
							['register' => 'crm', 'schema' => 'contact', 'as' => 'later', 'mapping' => ['fixed' => ['parent' => ['$write' => 'first']]]],
						],
					],
				],
			]
		);

		$this->assertSame([JourneyAuthoringValidator::WRITE_REFERENCE], array_column($findings, 'code'));
		$this->assertSame('parent', $findings[0]['property']);
		$this->assertSame('contact', $findings[0]['step']);
	}//end testAWriteReferenceMustNameAnEarlierWriteOfTheStep()

	/**
	 * A payment step that is not an object is not judged as a payment step.
	 *
	 * @return void
	 */
	public function testOnlyAnObjectStepOfTypePaymentIsJudgedAsAPayment(): void {
		$findings = $this->validator()->validate(
			body: ['access' => 'anonymous', 'steps' => [['id' => 'pay', 'type' => 'payment']]]
		);

		$this->assertContains(JourneyAuthoringValidator::PAYMENT_STEP, array_column($findings, 'code'));
	}//end testOnlyAnObjectStepOfTypePaymentIsJudgedAsAPayment()
}//end class
