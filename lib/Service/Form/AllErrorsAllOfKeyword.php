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
use Opis\JsonSchema\Keywords\AllOfKeyword;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\ValidationContext;

/**
 * Like Opis' AllOfKeyword, which returns at the first failing branch, but
 * with stopAtFirstError off every branch is validated and every failing one
 * is a sub-error, as Ajv reports with `allErrors`.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class AllErrorsAllOfKeyword extends AllOfKeyword {

	/**
	 * The collecting keyword over the same branches.
	 *
	 * @param AllOfKeyword $keyword The keyword Opis parsed.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public function __construct(AllOfKeyword $keyword) {
		parent::__construct(value: $keyword->value);
	}//end __construct()

	/**
	 * Validate every branch; one error carrying each failing branch's error.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param Schema            $schema  The schema holding the keyword.
	 *
	 * @return ValidationError|null The error, or null when every branch holds.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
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

		return $this->allOfError(context: $context, schema: $schema, errors: $errors);
	}//end validate()

	/**
	 * The one `allOf` error that carries every failing branch, in branch order.
	 *
	 * @param ValidationContext           $context The validation context.
	 * @param Schema                      $schema  The schema holding the keyword.
	 * @param array<int, ValidationError> $errors  The failing branches' errors, by branch index.
	 *
	 * @return ValidationError The error.
	 */
	private function allOfError(ValidationContext $context, Schema $schema, array $errors): ValidationError {
		ksort($errors);
		return new ValidationError(
			keyword: 'allOf',
			schema: $schema,
			data: (new ContextDataInfo())->of(context: $context),
			message: 'The data should match all schemas',
			args: [],
			subErrors: array_values($errors)
		);
	}//end allOfError()

	/**
	 * One error per `false` branch, which no data satisfies.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param Schema            $schema  The schema holding the keyword.
	 *
	 * @return array<int, ValidationError> The errors, by branch index.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	private function schemaBranchErrors(ValidationContext $context): array {
		$object = $this->createArrayObject(context: $context);
		$errors = [];
		foreach (array_keys($this->value) as $index) {
			$error = $this->branchError(context: $context, index: $index, object: $object);
			if ($error !== null) {
				$errors[$index] = $error;
			}
		}

		$this->addEvaluatedFromArrayObject(object: $object, context: $context);
		return $errors;
	}//end schemaBranchErrors()

	/**
	 * The error of one schema branch, or null for a boolean branch or a branch that holds.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param int                 $index   The branch index.
	 * @param \ArrayObject|null $object  What the branches evaluated so far.
	 *
	 * @return ValidationError|null The error.
	 */
	private function branchError(ValidationContext $context, int $index, ?\ArrayObject $object): ?ValidationError {
		if (is_bool($this->value[$index]) === true) {
			return null;
		}

		$branch = $this->loadedBranch(context: $context, index: $index);
		return $context->validateSchemaWithoutEvaluated(schema: $branch, maxErrors: null, reset_on_error_only: false, array: $object);
	}//end branchError()

	/**
	 * A branch as a schema, loading (and keeping) one still held as a plain object.
	 *
	 * @param ValidationContext $context The validation context.
	 * @param int               $index   The branch index.
	 *
	 * @return mixed The branch, a Schema once loaded.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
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
