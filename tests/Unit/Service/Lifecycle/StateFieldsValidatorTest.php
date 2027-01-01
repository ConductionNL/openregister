<?php

/**
 * StateFieldsValidator: a lifecycle state's field rules are refused when malformed, naming what is wrong.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\StateConditionSite;
use OCA\OpenRegister\Service\Lifecycle\StateConditionValidator;
use OCA\OpenRegister\Service\Lifecycle\StateFieldsValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateConditionSite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateConditionValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRuleScope::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldsValidator::class)]
final class StateFieldsValidatorTest extends TestCase {

	/**
	 * The errors for one state block, over the declared properties status, bedrag and toelichting.
	 *
	 * @param array<string, mixed> $block The state block
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function errors(array $block): array {
		$site = new StateConditionSite(state: 'besloten', label: 'fields', properties: ['status' => [], 'bedrag' => [], 'toelichting' => []]);

		return (new StateFieldsValidator(conditions: new StateConditionValidator()))->validate(block: $block, site: $site);
	}//end errors()

	/**
	 * A block without fields has nothing to check; a well-formed one passes.
	 *
	 * @return void
	 */
	public function testAbsentAndWellFormedPass(): void {
		$this->assertSame([], $this->errors(block: []));
		$this->assertSame(
			[],
			$this->errors(
				block: [
					'fields' => [
						'readOnly' => [['fields' => ['status', 'bedrag']]],
						'hidden'   => [['field' => 'toelichting', 'groups' => 'burgers']],
						'required' => [['fields' => ['toelichting'], 'groups' => ['behandelaars'], 'when' => ['==' => [['var' => 'status'], 'open']]]],
					],
				]
			)
		);
	}//end testAbsentAndWellFormedPass()

	/**
	 * Fields that are not a non-empty object are refused once.
	 *
	 * @return void
	 */
	public function testFieldsMustBeANonEmptyObject(): void {
		foreach (['hidden', []] as $fields) {
			$errors = $this->errors(block: ['fields' => $fields]);

			$this->assertCount(1, $errors);
			$this->assertSame('lifecycle-state-fields-malformed', $errors[0]['code']);
			$this->assertStringContainsString('states."besloten".fields must be a non-empty object', $errors[0]['message']);
		}
	}//end testFieldsMustBeANonEmptyObject()

	/**
	 * A kind other than hidden, readOnly or required is refused by name.
	 *
	 * @return void
	 */
	public function testUnknownKindIsRefused(): void {
		$errors = $this->errors(block: ['fields' => ['writeOnly' => [['fields' => ['status']]]]]);

		$this->assertSame(
			[
				[
					'code'    => 'lifecycle-state-fields-unknown-kind',
					'message' => 'x-openregister-lifecycle.states."besloten".fields declares "writeOnly"; only hidden, readOnly, required are rule kinds.',
				],
			],
			$errors
		);
	}//end testUnknownKindIsRefused()

	/**
	 * A kind's entries must be a non-empty list.
	 *
	 * @return void
	 */
	public function testKindEntriesMustBeANonEmptyList(): void {
		$errors = $this->errors(block: ['fields' => ['hidden' => [], 'required' => 'status']]);

		$this->assertSame(['lifecycle-state-fields-malformed', 'lifecycle-state-fields-malformed'], array_column($errors, 'code'));
		$this->assertSame('x-openregister-lifecycle.states."besloten".fields."hidden" must be a non-empty list of entries.', $errors[0]['message']);
		$this->assertStringContainsString('fields."required" must be', $errors[1]['message']);
	}//end testKindEntriesMustBeANonEmptyList()

	/**
	 * An entry that is not an object, or names no field, is refused for its shape.
	 *
	 * @return void
	 */
	public function testEntryShapeIsRefused(): void {
		$errors = $this->errors(block: ['fields' => ['hidden' => ['status', ['groups' => 'x'], ['fields' => 5]]]]);

		$this->assertSame(array_fill(0, 3, 'lifecycle-state-field-entry-malformed'), array_column($errors, 'code'));
		$this->assertStringContainsString('must be an object with a "fields" list', $errors[0]['message']);
		$this->assertStringContainsString('must name at least one field', $errors[1]['message']);
		$this->assertStringContainsString('must name at least one field', $errors[2]['message']);
	}//end testEntryShapeIsRefused()

	/**
	 * Each field name that is not a string, or is not declared, is refused on its own.
	 *
	 * @return void
	 */
	public function testFieldNamesAreChecked(): void {
		$errors = $this->errors(block: ['fields' => ['readOnly' => [['fields' => ['status', '', 7, 'zaaktype']]]]]);

		$this->assertSame(
			['lifecycle-state-field-entry-malformed', 'lifecycle-state-field-entry-malformed', 'lifecycle-state-field-missing'],
			array_column($errors, 'code')
		);
		$this->assertSame(
			'x-openregister-lifecycle.states."besloten".fields."readOnly" names field "zaaktype", which is not declared in `properties`.',
			$errors[2]['message']
		);
	}//end testFieldNamesAreChecked()

	/**
	 * Groups must be a group id or a non-empty list of non-empty strings.
	 *
	 * @return void
	 */
	public function testGroupsAreChecked(): void {
		foreach ([[], 5, ['beheer', ''], ['beheer', 3]] as $groups) {
			$errors = $this->errors(block: ['fields' => ['hidden' => [['fields' => ['status'], 'groups' => $groups]]]]);

			$this->assertCount(1, $errors, var_export($groups, true));
			$this->assertSame('lifecycle-state-field-groups-malformed', $errors[0]['code']);
		}
	}//end testGroupsAreChecked()

	/**
	 * A rule's condition, under when or condition, is checked against the properties and labelled with its kind.
	 *
	 * @return void
	 */
	public function testConditionIsChecked(): void {
		$errors = $this->errors(
			block: [
				'fields' => [
					'required' => [
						['fields' => ['bedrag'], 'condition' => ['==' => [['var' => 'mandaat'], true]]],
						['fields' => ['bedrag'], 'when' => 'yes'],
					],
				],
			]
		);

		$this->assertCount(2, $errors);
		$this->assertSame('lifecycle-state-condition-property-missing', $errors[0]['code']);
		$this->assertStringContainsString('fields."required" condition reads property "mandaat"', $errors[0]['message']);
		$this->assertStringContainsString('fields."required" condition must be a non-empty condition object', $errors[1]['message']);
	}//end testConditionIsChecked()

	/**
	 * Every error of every entry is collected, not only the first.
	 *
	 * @return void
	 */
	public function testErrorsAreCollected(): void {
		$errors = $this->errors(
			block: ['fields' => ['hidden' => [['fields' => ['nope'], 'groups' => []]], 'readOnly' => [['field' => 'ook-niet']]]]
		);

		$this->assertSame(
			['lifecycle-state-field-missing', 'lifecycle-state-field-groups-malformed', 'lifecycle-state-field-missing'],
			array_column($errors, 'code')
		);
	}//end testErrorsAreCollected()
}//end class
