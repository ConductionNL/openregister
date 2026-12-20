<?php

/**
 * AllErrorsObjectSchema: an Opis object schema that runs every keyword group.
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
use Opis\JsonSchema\Helper;
use Opis\JsonSchema\Info\DataInfo;
use Opis\JsonSchema\Schemas\ObjectSchema;
use Opis\JsonSchema\ValidationContext;

/**
 * Opis' ObjectSchema returns after the first keyword group (before, by type,
 * after) that fails. With stopAtFirstError off this one runs every group and
 * reports every error, as Ajv does with `allErrors`.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class AllErrorsObjectSchema extends ObjectSchema {

	/**
	 * The same schema, collecting.
	 *
	 * @param ObjectSchema $schema The schema Opis parsed, without a keyword validator.
	 *
	 * @return self The collecting schema.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public static function of(ObjectSchema $schema): self {
		return new self($schema->info(), null, $schema->types, $schema->before, $schema->after);
	}//end of()

	/**
	 * Validate every keyword group; one error carrying every group's error.
	 *
	 * @param ValidationContext $context The validation context.
	 *
	 * @return ValidationError|null The error, or null when the data is valid.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	#[\Override]
	public function doValidate(ValidationContext $context): ?ValidationError {
		if ($context->stopAtFirstError() === true) {
			return parent::doValidate(context: $context);
		}

		$errors = $this->groupErrors(context: $context);
		if ($errors === []) {
			return null;
		}

		if (count($errors) === 1) {
			return $errors[0];
		}

		return $this->combinedError(errors: $errors, context: $context);
	}//end doValidate()

	/**
	 * The error of every keyword group that fails.
	 *
	 * @param ValidationContext $context The validation context.
	 *
	 * @return array<int, ValidationError> The errors, in group order.
	 */
	private function groupErrors(ValidationContext $context): array {
		$errors = [];
		foreach ($this->keywordGroups(type: $context->currentDataType()) as $group) {
			if ($group === null || $group === []) {
				continue;
			}

			$error = $this->applyKeywords(keywords: $group, context: $context);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end groupErrors()

	/**
	 * One error that holds several.
	 *
	 * @param array<int, ValidationError> $errors  The errors.
	 * @param ValidationContext           $context The validation context.
	 *
	 * @return ValidationError The combined error.
	 */
	private function combinedError(array $errors, ValidationContext $context): ValidationError {
		return new ValidationError(
			keyword: '',
			schema: $this,
			data: DataInfo::fromContext(context: $context),
			message: 'Data must match schema',
			args: [],
			subErrors: $errors
		);
	}//end combinedError()

	/**
	 * The keyword groups to apply, in order: before, the data type's, its JSON super type's, after.
	 *
	 * @param string|null $type The current data type.
	 *
	 * @return array<int, mixed>
	 */
	private function keywordGroups(?string $type): array {
		$groups = [$this->before];
		if ($this->types !== null && $type !== null) {
			$groups[] = ($this->types[$type] ?? null);
			$super    = Helper::getJsonSuperType(type: $type);
			if ($super !== null) {
				$groups[] = ($this->types[$super] ?? null);
			}
		}

		$groups[] = $this->after;

		return $groups;
	}//end keywordGroups()
}//end class
