<?php

/**
 * Findings about a mapped field whose type fits: format, enum options, constraints.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\IL10N;

/**
 * The value family of FormDestinationValidator's findings.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */
final class FormFieldValueFindings {

	/**
	 * Constructor.
	 *
	 * @param IL10N          $l10n  Translations, for findings an author reads.
	 * @param FormFieldRules $rules The field-to-property compatibility rules.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly FormFieldRules $rules,
	) {

	}//end __construct()

	/**
	 * Every value finding for one field whose type fits: format, then enum, then constraints.
	 *
	 * @param MappedField $mapped The field and its property.
	 *
	 * @return array<int, array{field?: string, property: string, code: string, message: string}>
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
	 */
	public function findings(MappedField $mapped): array {
		return array_merge(
			$this->formatFindings(mapped: $mapped),
			$this->enumFindings(mapped: $mapped),
			$this->constraintFindings(mapped: $mapped)
		);
	}//end findings()

	/**
	 * Format findings for one field whose type fits.
	 *
	 * @param MappedField $mapped The field and its property.
	 *
	 * @return array<int, array{field?: string, property: string, code: string, message: string}>
	 */
	private function formatFindings(MappedField $mapped): array {
		if ($this->rules->formatFits(field: $mapped->field, property: $mapped->property) === true) {
			return [];
		}

		$message = $this->l10n->t(
			'Field "%1$s" does not produce the %2$s format that "%3$s" demands.',
			[$mapped->name, $mapped->format(), $mapped->propertyName]
		);

		return [$mapped->finding(code: FormDestinationValidator::FORMAT_MISMATCH, message: $message)];
	}//end formatFindings()

	/**
	 * Enum findings for one field: free text into an enum, or options outside it.
	 *
	 * @param MappedField $mapped The field and its property.
	 *
	 * @return array<int, array{field?: string, property: string, code: string, message: string}>
	 */
	private function enumFindings(MappedField $mapped): array {
		$enum = $this->rules->enumOf(property: $mapped->property);
		if ($enum === null) {
			return [];
		}

		$options = $this->rules->optionsOf(field: $mapped->field);
		if ($options === null) {
			return [$this->unconstrainedFinding(mapped: $mapped, enum: $enum)];
		}

		$outside = array_filter($options, static fn (mixed $option): bool => in_array($option, $enum, true) === false);
		return array_map(fn (mixed $option): array => $this->unknownOptionFinding(mapped: $mapped, option: $option), array_values($outside));
	}//end enumFindings()

	/**
	 * The finding for a free field that writes into an enum.
	 *
	 * @param MappedField       $mapped The field and its property.
	 * @param array<int, mixed> $enum   The values the property accepts.
	 *
	 * @return array{field: string, property: string, code: string, message: string}
	 */
	private function unconstrainedFinding(MappedField $mapped, array $enum): array {
		$message = $this->l10n->t(
			'Field "%1$s" lets anything be typed, but "%2$s" accepts only: %3$s.',
			[$mapped->name, $mapped->propertyName, $this->listOf(values: $enum)]
		);

		return $mapped->finding(code: FormDestinationValidator::ENUM_UNCONSTRAINED, message: $message);
	}//end unconstrainedFinding()

	/**
	 * The finding for one offered option the property's enum does not accept.
	 *
	 * @param MappedField $mapped The field and its property.
	 * @param mixed       $option The offered value.
	 *
	 * @return array{field: string, property: string, code: string, message: string}
	 */
	private function unknownOptionFinding(MappedField $mapped, mixed $option): array {
		$message = $this->l10n->t(
			'Field "%1$s" offers "%2$s", which "%3$s" does not accept.',
			[$mapped->name, $this->scalarLabel(value: $option), $mapped->propertyName]
		);

		return $mapped->finding(code: FormDestinationValidator::ENUM_VALUE_UNKNOWN, message: $message);
	}//end unknownOptionFinding()

	/**
	 * Constraint findings for one field: one per bound the field leaves looser.
	 *
	 * @param MappedField $mapped The field and its property.
	 *
	 * @return array<int, array{field?: string, property: string, code: string, message: string}>
	 */
	private function constraintFindings(MappedField $mapped): array {
		$findings = [];
		foreach ($this->rules->looserConstraints(field: $mapped->field, property: $mapped->property) as $constraint) {
			$message = $this->l10n->t(
				'Field "%1$s" allows more than "%2$s" does: set %3$s to %4$s or tighter.',
				[$mapped->name, $mapped->propertyName, $constraint, $this->scalarLabel(value: $mapped->property[$constraint])]
			);
			$findings[] = $mapped->finding(code: FormDestinationValidator::CONSTRAINT_LOOSER, message: $message);
		}

		return $findings;
	}//end constraintFindings()

	/**
	 * A list of values, for a message.
	 *
	 * @param array<int, mixed> $values The values.
	 *
	 * @return string The values joined.
	 */
	private function listOf(array $values): string {
		return implode(', ', array_map(fn ($value): string => $this->scalarLabel(value: $value), $values));
	}//end listOf()

	/**
	 * A value, for a message.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The printable form.
	 */
	private function scalarLabel(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);
	}//end scalarLabel()
}//end class
