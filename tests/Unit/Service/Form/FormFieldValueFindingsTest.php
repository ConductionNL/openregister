<?php

/**
 * The value family of findings for a field whose type fits: format, enum, constraints.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\FormFieldValueFindings;
use OCA\OpenRegister\Service\Form\MappedField;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
class FormFieldValueFindingsTest extends TestCase {

	private FormFieldValueFindings $findings;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$this->findings = new FormFieldValueFindings(l10n: $l10n, rules: new FormFieldRules());
	}//end setUp()

	/**
	 * The codes of the findings for one field into one property.
	 *
	 * @param array<string, mixed> $field    The mapping entry.
	 * @param array<string, mixed> $property The schema property.
	 *
	 * @return array<int, string>
	 */
	private function codes(array $field, array $property): array {
		return array_column($this->findings->findings(mapped: new MappedField(field: $field + ['field' => 'f', 'property' => 'p'], property: $property)), 'code');
	}//end codes()

	public function testAFittingTextFieldHasNoFindings(): void {
		$this->assertSame([], $this->codes(field: ['type' => 'text'], property: ['type' => 'string']));
	}//end testAFittingTextFieldHasNoFindings()

	public function testFreeTextIntoAnEnumIsUnconstrained(): void {
		$this->assertSame(
			[FormDestinationValidator::ENUM_UNCONSTRAINED],
			$this->codes(field: ['type' => 'text'], property: ['type' => 'string', 'enum' => ['website', 'phone']])
		);
	}//end testFreeTextIntoAnEnumIsUnconstrained()

	public function testEachOptionOutsideTheEnumIsOneFinding(): void {
		$this->assertSame(
			[FormDestinationValidator::ENUM_VALUE_UNKNOWN, FormDestinationValidator::ENUM_VALUE_UNKNOWN],
			$this->codes(field: ['type' => 'select', 'options' => ['website', 'fax', 'pigeon']], property: ['type' => 'string', 'enum' => ['website', 'phone']])
		);
	}//end testEachOptionOutsideTheEnumIsOneFinding()

	public function testALooserMaxLengthIsAConstraintFinding(): void {
		$this->assertSame(
			[FormDestinationValidator::CONSTRAINT_LOOSER],
			$this->codes(field: ['type' => 'text', 'maxLength' => 500], property: ['type' => 'string', 'maxLength' => 200])
		);
	}//end testALooserMaxLengthIsAConstraintFinding()
}//end class
