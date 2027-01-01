<?php

/**
 * Direct tests for StateFieldsValidator: the `fields` block of a lifecycle state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\StateConditionSite;
use OCA\OpenRegister\Service\Lifecycle\StateConditionValidator;
use OCA\OpenRegister\Service\Lifecycle\StateFieldsValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Every refusal of a state's `fields` block, by code and message, and the shapes it accepts.
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldsValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateConditionSite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateConditionValidator::class)]
final class StateFieldsValidatorCasesTest extends TestCase {

	/**
	 * Validate a state's block with the properties `status`, `bedrag` and `toelichting` declared.
	 *
	 * @param array<string, mixed> $block The state block.
	 *
	 * @return array<int, array{code: string, message: string}> The errors.
	 */
	private static function validate(array $block): array {
		$site = new StateConditionSite(
			state: 'open',
			label: 'fields',
			properties: ['status' => ['type' => 'string'], 'bedrag' => ['type' => 'number'], 'toelichting' => ['type' => 'string']]
		);

		return (new StateFieldsValidator(conditions: new StateConditionValidator()))->validate(block: $block, site: $site);
	}//end validate()

	/**
	 * A state without `fields` has nothing to check.
	 *
	 * @return void
	 */
	public function testAStateWithoutFieldsHasNoErrors(): void {
		$this->assertSame([], self::validate(block: ['label' => 'Open']));
	}//end testAStateWithoutFieldsHasNoErrors()

	/**
	 * Every rule kind, with a list of names, a single name, a group id, a list of groups and a condition on a declared
	 * property, is well-formed.
	 *
	 * @return void
	 */
	public function testEveryRuleKindInEveryAcceptedShapeIsWellFormed(): void {
		$block = [
			'fields' => [
				'hidden'   => [['fields' => ['toelichting'], 'groups' => 'burgers']],
				'readOnly' => [['field' => 'bedrag', 'groups' => ['behandelaars', 'admin']]],
				'required' => [['fields' => ['status', 'bedrag'], 'when' => ['>' => [['var' => 'bedrag'], 100]]]],
			],
		];

		$this->assertSame([], self::validate(block: $block));
	}//end testEveryRuleKindInEveryAcceptedShapeIsWellFormed()

	/**
	 * An empty `fields` block, or one that is not an object, is malformed and names the state.
	 *
	 * @return void
	 */
	public function testAnEmptyOrScalarFieldsBlockIsMalformed(): void {
		foreach ([[], 'hidden'] as $fields) {
			$errors = self::validate(block: ['fields' => $fields]);

			$this->assertSame(['lifecycle-state-fields-malformed'], array_column($errors, 'code'));
			$this->assertStringContainsString('states."open".fields must be a non-empty object', $errors[0]['message']);
		}
	}//end testAnEmptyOrScalarFieldsBlockIsMalformed()

	/**
	 * A rule kind outside hidden, readOnly and required is refused by name, and its entries are not read.
	 *
	 * @return void
	 */
	public function testAnUnknownRuleKindIsRefusedByName(): void {
		$errors = self::validate(block: ['fields' => ['optional' => [['fields' => ['nope']]]]]);

		$this->assertSame(
			[
				[
					'code'    => 'lifecycle-state-fields-unknown-kind',
					'message' => 'x-openregister-lifecycle.states."open".fields declares "optional"; only hidden, readOnly, required are rule kinds.',
				],
			],
			$errors
		);
	}//end testAnUnknownRuleKindIsRefusedByName()

	/**
	 * A known rule kind with no entries, or with entries that are not a list, is malformed.
	 *
	 * @return void
	 */
	public function testAKnownKindWithoutEntriesIsMalformed(): void {
		foreach ([[], 'status'] as $entries) {
			$errors = self::validate(block: ['fields' => ['hidden' => $entries]]);

			$this->assertSame(['lifecycle-state-fields-malformed'], array_column($errors, 'code'));
			$this->assertSame('x-openregister-lifecycle.states."open".fields."hidden" must be a non-empty list of entries.', $errors[0]['message']);
		}
	}//end testAKnownKindWithoutEntriesIsMalformed()

	/**
	 * An entry that is not an object, or that names no field, is malformed, with the rule's path in the message.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNoObjectOrNamesNoFieldIsMalformed(): void {
		$errors = self::validate(block: ['fields' => ['readOnly' => ['status', ['groups' => 'admin'], ['fields' => 7]]]]);

		$this->assertSame(
			[
				'An entry of x-openregister-lifecycle.states."open".fields."readOnly" must be an object with a "fields" list.',
				'An entry of x-openregister-lifecycle.states."open".fields."readOnly" must name at least one field.',
				'An entry of x-openregister-lifecycle.states."open".fields."readOnly" must name at least one field.',
			],
			array_column($errors, 'message')
		);
		$this->assertSame(array_fill(0, 3, 'lifecycle-state-field-entry-malformed'), array_column($errors, 'code'));
	}//end testAnEntryThatIsNoObjectOrNamesNoFieldIsMalformed()

	/**
	 * Each name that is not a string, or that `properties` does not declare, is its own error; declared names pass.
	 *
	 * @return void
	 */
	public function testEachBadFieldNameIsItsOwnError(): void {
		$errors = self::validate(block: ['fields' => ['required' => [['fields' => ['status', '', 'zaaknummer', 3]]]]]);

		$this->assertSame(
			[
				'lifecycle-state-field-entry-malformed',
				'lifecycle-state-field-missing',
				'lifecycle-state-field-entry-malformed',
			],
			array_column($errors, 'code')
		);
		$this->assertSame(
			'x-openregister-lifecycle.states."open".fields."required" names field "zaaknummer", which is not declared in `properties`.',
			$errors[1]['message']
		);
	}//end testEachBadFieldNameIsItsOwnError()

	/**
	 * `groups` that is an empty list, not a list, or lists an empty or non-string member is malformed; once per entry.
	 *
	 * @return void
	 */
	public function testMalformedGroupsAreRefusedOncePerEntry(): void {
		foreach ([[], 5, ['behandelaars', ''], ['behandelaars', 9, '']] as $groups) {
			$errors = self::validate(block: ['fields' => ['hidden' => [['fields' => ['status'], 'groups' => $groups]]]]);

			$this->assertSame(['lifecycle-state-field-groups-malformed'], array_column($errors, 'code'), json_encode($groups));
		}
	}//end testMalformedGroupsAreRefusedOncePerEntry()

	/**
	 * A rule's condition, under `when` or `condition`, is checked against the declared properties with the rule kind as
	 * its label; a field error and a condition error on one entry are both reported.
	 *
	 * @return void
	 */
	public function testARuleConditionIsCheckedUnderWhenOrCondition(): void {
		foreach (['when', 'condition'] as $key) {
			$errors = self::validate(
				block: ['fields' => ['readOnly' => [['fields' => ['onbekend'], $key => ['==' => [['var' => 'zaaktype'], 'x']]]]]]
			);

			$this->assertSame(['lifecycle-state-field-missing', 'lifecycle-state-condition-property-missing'], array_column($errors, 'code'), $key);
			$this->assertStringContainsString('fields."readOnly" condition', $errors[1]['message'], $key);
		}

		$errors = self::validate(block: ['fields' => ['readOnly' => [['fields' => ['status'], 'when' => []]]]]);
		$this->assertSame(['lifecycle-state-condition-malformed'], array_column($errors, 'code'));
	}//end testARuleConditionIsCheckedUnderWhenOrCondition()

	/**
	 * The errors of every kind and entry are collected in declaration order, not stopped at the first.
	 *
	 * @return void
	 */
	public function testErrorsOfEveryKindAreCollectedInOrder(): void {
		$errors = self::validate(
			block: [
				'fields' => [
					'hidden'   => [['fields' => ['a']]],
					'secret'   => [['fields' => ['status']]],
					'required' => [['fields' => ['b']], ['fields' => ['status'], 'groups' => []]],
				],
			]
		);

		$this->assertSame(
			[
				'lifecycle-state-field-missing',
				'lifecycle-state-fields-unknown-kind',
				'lifecycle-state-field-missing',
				'lifecycle-state-field-groups-malformed',
			],
			array_column($errors, 'code')
		);
	}//end testErrorsOfEveryKindAreCollectedInOrder()
}//end class
