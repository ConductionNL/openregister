<?php

/**
 * AllErrorsAllOfKeyword: an `allOf` that tries every branch and reports each failing one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Info\DataInfo;
use Opis\JsonSchema\Keywords\AllOfKeyword;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\ValidationContext;

/**
 * Like Opis' AllOfKeyword, which returns at the first failing branch, but
 * with stopAtFirstError off every branch is validated and every failing one
 * is a sub-error, as Ajv reports with `allErrors`.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class AllErrorsAllOfKeyword extends AllOfKeyword {

	/**
	 * The collecting keyword over the same branches.
	 *
	 * @param AllOfKeyword $keyword The keyword Opis parsed.
	 *
	 * @return self The collecting keyword.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public static function of(AllOfKeyword $keyword): self {
		return new self($keyword->value);
	}//end of()

	/**
	 * Validate every branch; one error carrying each failing branch's error.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param Schema            $schema  The schema holding the keyword.
	 *
	 * @return ValidationError|null The error, or null when every branch holds.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	#[\Override]
	public function validate(ValidationContext $context, Schema $schema): ?ValidationError {
		if ($context->stopAtFirstError() === true) {
			return parent::validate(context: $context, schema: $schema);
		}

		$errors = $this->falseBranchErrors(context: $context, schema: $schema) + $this->schemaBranchErrors(context: $context);
		if ($errors === []) {
			return null;
		}

		ksort($errors);
		return new ValidationError(
			keyword: 'allOf',
			schema: $schema,
			data: DataInfo::fromContext(context: $context),
			message: 'The data should match all schemas',
			args: [],
			subErrors: array_values($errors)
		);
	}//end validate()

	/**
	 * One error per `false` branch, which no data satisfies.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param Schema            $schema  The schema holding the keyword.
	 *
	 * @return array<int, ValidationError> The errors, by branch index.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	private function falseBranchErrors(ValidationContext $context, Schema $schema): array {
		$errors = [];
		foreach ($this->value as $index => $value) {
			if ($value === false) {
				$errors[$index] = $this->error(
					schema: $schema,
					context: $context,
					keyword: 'allOf',
					message: 'The data should match all schemas',
					args: ['index' => $index]
				);
			}
		}

		return $errors;
	}//end falseBranchErrors()

	/**
	 * Validate every schema branch, recording what they evaluated.
	 *
	 * @param ValidationContext $context The validation context.
	 *
	 * @return array<int, ValidationError> The failing branches' errors, by branch index.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	private function schemaBranchErrors(ValidationContext $context): array {
		$object = $this->createArrayObject(context: $context);
		$errors = [];
		foreach (array_keys($this->value) as $index) {
			if (is_bool($this->value[$index]) === true) {
				continue;
			}

			$branch = $this->loadedBranch(context: $context, index: $index);
			$error  = $context->validateSchemaWithoutEvaluated(schema: $branch, maxErrors: null, reset_on_error_only: false, array: $object);
			if ($error !== null) {
				$errors[$index] = $error;
			}
		}

		$this->addEvaluatedFromArrayObject(object: $object, context: $context);
		return $errors;
	}//end schemaBranchErrors()

	/**
	 * A branch as a schema, loading (and keeping) one still held as a plain object.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param int               $index   The branch index.
	 *
	 * @return mixed The branch, a Schema once loaded.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	private function loadedBranch(ValidationContext $context, int $index): mixed {
		$value = $this->value[$index];
		if (is_object($value) === true && ($value instanceof Schema) === false) {
			$value = $context->loader()->loadObjectSchema(data: $value);
			$this->value[$index] = $value;
		}

		return $value;
	}//end loadedBranch()
}//end class
