<?php

/**
 * Evaluating a schema's administered validations over one document.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\Support\AdministeredValidationChecks;

/**
 * Reads the validations a schema declares and evaluates them over a document.
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/object-lifecycle/spec.md
 */
class AdministeredValidationEvaluation {

	/**
	 * Constructor.
	 *
	 * @param AdministeredValidationChecks $checks The condition library, the translator and the validation evaluator.
	 */
	public function __construct(
		private readonly AdministeredValidationChecks $checks,
	) {
	}//end __construct()

	/**
	 * The validations a schema declares, or null when it declares none.
	 *
	 * @param Schema|null $schema The schema, or null when it could not be resolved.
	 *
	 * @return array<string, mixed>|null The declared validations; null when absent, empty or not a map.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/object-lifecycle/spec.md
	 */
	public function declaredOn(?Schema $schema): ?array {
		$declared = (($schema?->getConfiguration() ?? [])[AdministeredValidations::ANNOTATION] ?? null);
		if (is_array($declared) === false || $declared === []) {
			return null;
		}

		return $declared;
	}//end declaredOn()

	/**
	 * Evaluate the declared validations over the document, in the caller's language.
	 *
	 * @param ValidatedWrite       $write    The write, whose schema declares the validations and the condition library they may use.
	 * @param array<string, mixed> $document The document to evaluate.
	 *
	 * @return array{refusals: array<int, array<string, mixed>>, warnings: array<int, array<string, mixed>>} The outcome.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/object-lifecycle/spec.md
	 */
	public function evaluate(ValidatedWrite $write, array $document): array {
		$library = $this->checks->conditions->libraryFrom(annotation: ($write->configuration()[NamedConditionLibraryInterface::ANNOTATION] ?? null));
		$input   = new ValidationInput(
			document: $document,
			library: $library,
			language: $this->checks->l10n->getLanguageCode(),
			organisation: $write->object->getOrganisation()
		);

		return $this->checks->validations->evaluate(annotation: $this->declaredOn(schema: $write->schema), input: $input);
	}//end evaluate()
}//end class
