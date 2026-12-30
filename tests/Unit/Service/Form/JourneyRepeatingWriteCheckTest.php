<?php

/**
 * A repeating journey write is refused at save for a bad list, a missing target, a repeating bundle and a property one target lacks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\JourneyAuthoringValidator;
use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The checks over the real authoring and destination validators, with in-memory schemas.
 *
 * `parkeerzaak` has `kenteken`, `afvalzaak` does not; both hold `product` and `bundel`.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyAuthoringValidator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyListField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\LocalConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FixedValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\ExtendingFormValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepContext::class)]
class JourneyRepeatingWriteCheckTest extends TestCase {

	/**
	 * The validator over `aanvraagbundel`, `parkeerzaak` and `afvalzaak`.
	 *
	 * @return JourneyAuthoringValidator The validator.
	 */
	private function validator(): JourneyAuthoringValidator {
		$schemas = [
			'aanvraagbundel' => ['omschrijving' => ['type' => 'string']],
			'parkeerzaak' => ['product' => ['type' => 'string'], 'kenteken' => ['type' => 'string'], 'bundel' => ['type' => 'string']],
			'afvalzaak' => ['product' => ['type' => 'string'], 'bundel' => ['type' => 'string']],
		];

		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			static function (string|int $id) use ($schemas): Schema {
				if (isset($schemas[$id]) === false) {
					throw new DoesNotExistException('No schema.');
				}

				$schema = new Schema();
				$schema->setSlug((string)$id);
				$schema->setRequired([]);
				$schema->setConfiguration([]);
				$schema->setProperties($schemas[$id]);

				return $schema;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s', '%3$s'], '%s', $text), $parameters)
		);

		return new JourneyAuthoringValidator(
			schemas: $mapper,
			destinations: new FormDestinationValidator(l10n: $l10n, rules: new FormFieldRules()),
			conditions: new LocalConditionEvaluator(),
			l10n: $l10n
		);
	}//end validator()

	/**
	 * A journey with a product list and, in its last step, a bundle and a write per product.
	 *
	 * @param array<string, mixed> $repeating Keys to change on the repeating write.
	 * @param array<string, mixed> $bundle    Keys to change on the bundle write.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function journey(array $repeating=[], array $bundle=[]): array {
		$products = [
			'key' => 'producten',
			'type' => 'product-list',
			'widget' => 'sub-objects',
			'columns' => [
				['key' => 'product', 'options' => ['parkeervergunning', 'afvalcontainer']],
				['key' => 'kenteken'],
			],
		];

		return [
			'access' => 'anonymous',
			'steps' => [
				['id' => 'kies', 'type' => 'form', 'fields' => [$products, 'toelichting']],
				[
					'id' => 'indienen',
					'type' => 'review',
					'writes' => [
						array_merge(
							['as' => 'bundel', 'bundle' => true, 'register' => 'zaken', 'schema' => 'aanvraagbundel', 'mapping' => ['fields' => [['field' => 'toelichting', 'property' => 'omschrijving']]]],
							$bundle
						),
						array_merge(
							[
								'as' => 'zaak',
								'forEach' => 'producten',
								'targetBy' => 'product',
								'targets' => [
									'parkeervergunning' => ['register' => 'zaken', 'schema' => 'parkeerzaak', 'typeValue' => 'PV'],
									'afvalcontainer' => ['register' => 'zaken', 'schema' => 'afvalzaak', 'typeValue' => 'AC'],
								],
								'mapping' => [
									'fields' => [['field' => 'item.product', 'property' => 'product']],
									'fixed' => ['bundel' => ['$write' => 'bundel']],
								],
							],
							$repeating
						),
					],
				],
				['id' => 'klaar', 'type' => 'confirmation'],
			],
		];
	}//end journey()

	/**
	 * The codes of the findings.
	 *
	 * @param list<array<string, mixed>> $findings The findings.
	 *
	 * @return list<string> Their codes.
	 */
	private function codes(array $findings): array {
		return array_column($findings, 'code');
	}//end codes()

	/**
	 * Two products each on their own target, under one bundle, is accepted.
	 *
	 * @return void
	 */
	public function testTwoProductsOnTheirOwnTargetsUnderABundleAreAccepted(): void {
		$this->assertSame([], $this->validator()->validate(body: $this->journey()));
	}//end testTwoProductsOnTheirOwnTargetsUnderABundleAreAccepted()

	/**
	 * A product without a target is refused, naming the product.
	 *
	 * @return void
	 */
	public function testAProductWithoutATargetIsRefusedAtSave(): void {
		$findings = $this->validator()->validate(
			body: $this->journey(repeating: ['targets' => ['parkeervergunning' => ['register' => 'zaken', 'schema' => 'parkeerzaak', 'typeValue' => 'PV']]])
		);

		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_MISSING], $this->codes($findings));
		$this->assertSame('afvalcontainer', $findings[0]['product']);
		$this->assertSame('indienen', $findings[0]['step']);
		$this->assertSame('zaak', $findings[0]['write']);
		$this->assertStringContainsString('afvalcontainer', $findings[0]['message']);
	}//end testAProductWithoutATargetIsRefusedAtSave()

	/**
	 * A mapped property one target's schema lacks is named with that target's value.
	 *
	 * @return void
	 */
	public function testAFieldMissingOnOneTargetIsNamed(): void {
		$findings = $this->validator()->validate(
			body: $this->journey(
				repeating: [
					'mapping' => [
						'fields' => [['field' => 'item.product', 'property' => 'product'], ['field' => 'item.kenteken', 'property' => 'kenteken']],
						'fixed' => ['bundel' => ['$write' => 'bundel']],
					],
				]
			)
		);

		$this->assertNotSame([], $findings);
		$this->assertSame(['afvalcontainer'], array_values(array_unique(array_column($findings, 'product'))));
		$this->assertSame('kenteken', $findings[0]['property']);
		$this->assertStringContainsString('afvalcontainer', $findings[0]['message']);
	}//end testAFieldMissingOnOneTargetIsNamed()

	/**
	 * `forEach` naming a field that is not a list, or no field at all, is refused.
	 *
	 * @return void
	 */
	public function testAForEachThatIsNotAListAnswerIsRefused(): void {
		$notAList = $this->validator()->validate(body: $this->journey(repeating: ['forEach' => 'toelichting']));
		$this->assertContains(JourneyRepeatingWriteCheck::FOREACH_NOT_A_LIST, $this->codes($notAList));

		$unknown = $this->validator()->validate(body: $this->journey(repeating: ['forEach' => 'nergens']));
		$this->assertContains(JourneyRepeatingWriteCheck::FOREACH_NOT_A_LIST, $this->codes($unknown));

		$empty = $this->validator()->validate(body: $this->journey(repeating: ['forEach' => ' ']));
		$this->assertContains(JourneyRepeatingWriteCheck::FOREACH_INVALID, $this->codes($empty));
	}//end testAForEachThatIsNotAListAnswerIsRefused()

	/**
	 * A list declared only in a later step is not in scope for an earlier step's write.
	 *
	 * @return void
	 */
	public function testAListOfALaterStepIsNotInScope(): void {
		$body = $this->journey();
		$body['steps'] = [$body['steps'][1], $body['steps'][0], $body['steps'][2]];

		$this->assertContains(JourneyRepeatingWriteCheck::FOREACH_NOT_A_LIST, $this->codes($this->validator()->validate(body: $body)));
	}//end testAListOfALaterStepIsNotInScope()

	/**
	 * `targets` or `targetBy` on a write that does not repeat, and `targets` without `targetBy`, are refused.
	 *
	 * @return void
	 */
	public function testTargetsWithoutForEachOrTargetByAreRefused(): void {
		$body = $this->journey();
		unset($body['steps'][1]['writes'][1]['forEach']);
		$this->assertContains(JourneyRepeatingWriteCheck::TARGETS_WITHOUT_FOREACH, $this->codes($this->validator()->validate(body: $body)));

		$body = $this->journey();
		unset($body['steps'][1]['writes'][1]['targetBy']);
		$this->assertContains(JourneyRepeatingWriteCheck::TARGET_BY_MISSING, $this->codes($this->validator()->validate(body: $body)));
	}//end testTargetsWithoutForEachOrTargetByAreRefused()

	/**
	 * A target without a schema is refused by name, and is not looked up.
	 *
	 * @return void
	 */
	public function testATargetWithoutASchemaIsRefused(): void {
		$findings = $this->validator()->validate(
			body: $this->journey(
				repeating: [
					'targets' => [
						'parkeervergunning' => ['register' => 'zaken', 'schema' => 'parkeerzaak'],
						'afvalcontainer' => ['register' => 'zaken'],
					],
				]
			)
		);

		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_INVALID], $this->codes($findings));
		$this->assertSame('afvalcontainer', $findings[0]['product']);
	}//end testATargetWithoutASchemaIsRefused()

	/**
	 * A repeating bundle, and a second bundle in one step, are refused.
	 *
	 * @return void
	 */
	public function testARepeatingOrSecondBundleIsRefused(): void {
		$repeating = $this->validator()->validate(body: $this->journey(repeating: ['bundle' => true]));
		$this->assertContains(JourneyRepeatingWriteCheck::BUNDLE_REPEATS, $this->codes($repeating));
		$this->assertContains(JourneyRepeatingWriteCheck::BUNDLE_TWICE, $this->codes($repeating));
	}//end testARepeatingOrSecondBundleIsRefused()

	/**
	 * The values come from an item schema's enum when the list declares no columns.
	 *
	 * @return void
	 */
	public function testTheValuesOfAnItemSchemaEnumAreChecked(): void {
		$body = $this->journey(repeating: ['targets' => ['parkeervergunning' => ['register' => 'zaken', 'schema' => 'parkeerzaak']]]);
		$body['steps'][0]['fields'][0] = [
			'key' => 'producten',
			'type' => 'array',
			'items' => ['properties' => ['product' => ['enum' => ['parkeervergunning', 'afvalcontainer']]]],
		];

		$findings = $this->validator()->validate(body: $body);
		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_MISSING], $this->codes($findings));
		$this->assertSame('afvalcontainer', $findings[0]['product']);
	}//end testTheValuesOfAnItemSchemaEnumAreChecked()

	/**
	 * A reference to an earlier write of the step is judged as an id; one to a write the step does not make first is refused by name.
	 *
	 * @return void
	 */
	public function testAReferenceToAWriteNotMadeBeforeIsRefused(): void {
		$body = $this->journey(repeating: ['mapping' => ['fields' => [['field' => 'item.product', 'property' => 'product']], 'fixed' => ['bundel' => ['$write' => 'later']]]]);
		$findings = $this->validator()->validate(body: $body);

		$this->assertSame([JourneyAuthoringValidator::WRITE_REFERENCE], array_values(array_unique($this->codes($findings))));
		$this->assertSame('bundel', $findings[0]['property']);
		$this->assertStringContainsString('later', $findings[0]['message']);

		// The bundle after the items: the items name a write not yet made.
		$body = $this->journey();
		$body['steps'][1]['writes'] = array_reverse($body['steps'][1]['writes']);
		$this->assertContains(JourneyAuthoringValidator::WRITE_REFERENCE, $this->codes($this->validator()->validate(body: $body)));
	}//end testAReferenceToAWriteNotMadeBeforeIsRefused()

	/**
	 * The declaration lookup finds a field of this step or an earlier one, and nothing later.
	 *
	 * @return void
	 */
	public function testTheFieldDeclarationIsLookedUpInScope(): void {
		$journey = new JourneyDefinition(id: 'j', body: $this->journey());

		$this->assertSame('product-list', $journey->fieldDeclarationInScope(stepId: 'indienen', name: 'producten')['type']);
		$this->assertSame('toelichting', $journey->fieldDeclarationInScope(stepId: 'kies', name: 'toelichting'));
		$this->assertNull($journey->fieldDeclarationInScope(stepId: 'kies', name: 'nergens'));
		$this->assertNull($journey->fieldDeclarationInScope(stepId: 'onbekend', name: 'producten'));
	}//end testTheFieldDeclarationIsLookedUpInScope()

	/**
	 * A write with one destination has no targets and does not repeat.
	 *
	 * @return void
	 */
	public function testAPlainWriteHasNoTargets(): void {
		$check = new JourneyRepeatingWriteCheck(l10n: $this->createMock(IL10N::class));

		$this->assertSame([], $check->targetsOf(write: ['register' => 'crm', 'schema' => 'contact']));
		$this->assertSame([], $check->targetsOf(write: ['targets' => [['schema' => 'x']]]));
		$this->assertFalse($check->repeats(write: ['register' => 'crm']));
		$this->assertTrue($check->repeats(write: ['forEach' => 'producten']));
		$this->assertSame('write2', $check->nameOf(write: [], index: 2));
		$this->assertSame('zaak', $check->nameOf(write: ['as' => ' zaak '], index: 2));
	}//end testAPlainWriteHasNoTargets()
}//end class
