<?php

/**
 * Findings for the required properties of a form's destination that nothing fills.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ServerFilledProperty;
use OCP\IL10N;

/**
 * The required family of FormDestinationValidator's findings.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */
final class FormRequiredFindings {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations, for findings an author reads.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Findings for required properties no field, fixed value or server default fills.
	 *
	 * @param Schema             $schema  The destination schema.
	 * @param array<int, string> $sourced The properties the mapping fills.
	 *
	 * @return array<int, array{property: string, code: string, message: string}>
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ServerFilledProperty::isServerFilled() reads a schema property; there is no instance to inject.
	 */
	public function findings(Schema $schema, array $sourced): array {
		$properties = $schema->getProperties();
		$findings = [];
		foreach ($this->requiredOf(schema: $schema) as $name) {
			if (in_array($name, $sourced, true) === true || ServerFilledProperty::isServerFilled(property: (array)($properties[$name] ?? [])) === true) {
				continue;
			}

			$findings[] = (new FormFinding(
				property: $name,
				code: FormDestinationValidator::REQUIRED_UNMAPPED,
				message: $this->l10n->t('"%1$s" is required, and no field, fixed value or server default fills it.', [$name])
			))->toArray();
		}

		return $findings;
	}//end findings()

	/**
	 * The required properties of a schema: its `required` list, then each property flagged `required: true`, once each.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string> The property names.
	 */
	private function requiredOf(Schema $schema): array {
		$required = $schema->getRequired();
		foreach ($schema->getProperties() as $name => $property) {
			if (is_array($property) === true && ($property['required'] ?? false) === true) {
				$required[] = (string)$name;
			}
		}

		return array_values(array_unique(array_map('strval', $required)));
	}//end requiredOf()
}//end class
