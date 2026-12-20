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
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public function __construct(ObjectSchema $schema) {
		parent::__construct(info: $schema->info(), keywordValidator: null, types: $schema->types, before: $schema->before, after: $schema->after);
	}//end __construct()

	/**
	 * Validate every keyword group; one error carrying every group's error.
	 *
	 * @param ValidationContext $context The validation context.
	 *
	 * @return ValidationError|null The error, or null when the data is valid.
	 *
	 * @psalm-suppress InternalMethod Opis marks doValidate() internal; this subclass overrides it and keeps
	 *                                 Opis' own first-error path by deferring to it.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	#[\Override]
	public function doValidate(ValidationContext $context): ?ValidationError {
		$errors = [];
		foreach ($this->keywordGroups(type: $context->currentDataType()) as $group) {
			$error = $this->groupError(group: $group, context: $context);
			if ($error === null) {
				continue;
			}

			// Stopping at the first error is what opis's own doValidate() does.
			if ($context->stopAtFirstError() === true) {
				return $error;
			}

			$errors[] = $error;
		}

		return $this->combined(errors: $errors, context: $context);
	}//end doValidate()

	/**
	 * The error of one keyword group, or null when the group is empty or holds.
	 *
	 * @param mixed             $group   The keyword group.
	 * @param ValidationContext $context The validation context.
	 *
	 * @return ValidationError|null The error.
	 */
	private function groupError(mixed $group, ValidationContext $context): ?ValidationError {
		if ($group === null || $group === []) {
			return null;
		}

		return $this->applyKeywords(keywords: $group, context: $context);
	}//end groupError()

	/**
	 * The one error, or all of them under a single parent, or null without any.
	 *
	 * @param array<int, ValidationError> $errors  The errors of every group.
	 * @param ValidationContext           $context The validation context.
	 *
	 * @return ValidationError|null The combined error.
	 */
	private function combined(array $errors, ValidationContext $context): ?ValidationError {
		if (count($errors) <= 1) {
			return ($errors[0] ?? null);
		}

		return new ValidationError(
			keyword: '',
			schema: $this,
			data: DataInfo::fromContext(context: $context),
			message: 'Data must match schema',
			args: [],
			subErrors: $errors
		);
	}//end combined()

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
