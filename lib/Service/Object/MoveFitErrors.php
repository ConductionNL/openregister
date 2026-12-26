<?php

/**
 * OpenRegister Move Fit Errors
 *
 * The sentences a move answers with when the object does not fit the target
 * schema: one per validation sub-error, naming the property where it can.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Opis\JsonSchema\ValidationResult;

/**
 * Turns a failed target-schema validation into the sentences a move refusal carries.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
 */
final class MoveFitErrors {
	/**
	 * The sentences of a failed validation: one per sub-error, else the summary, else a fallback.
	 *
	 * `subErrors()`, not `errors()`: opis names it that, and the top-level
	 * error is a summary of them. A caller told only the summary gets "the
	 * data must match schema" and cannot see WHICH property is missing,
	 * which is the whole content of the refusal.
	 *
	 * @param ValidationResult $result The failed validation.
	 *
	 * @return list<string> The sentences
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function of(ValidationResult $result): array {
		$top = $result->error();
		$errors = [];
		foreach (($top?->subErrors() ?? []) as $error) {
			$errors[] = $this->sentenceFor(error: $error);
		}

		if ($errors === [] && $top !== null) {
			$errors[] = $this->sentenceFor(error: $top);
		}

		if ($errors === []) {
			$errors[] = 'The object does not fit the target schema.';
		}

		return $errors;
	}//end of()


	/**
	 * One validation error, as a sentence naming the property where it can.
	 *
	 * @param object $error The opis error.
	 *
	 * @return string The sentence.
	 */
	private function sentenceFor(object $error): string {
		$message = $this->messageOf(error: $error);
		$path = $this->pathOf(error: $error);

		if ($path !== '' && $message !== '') {
			return $path . ': ' . $message;
		}

		if ($message !== '') {
			return $message;
		}

		return 'invalid';
	}//end sentenceFor()


	/**
	 * The message of a validation error, or '' when it has none.
	 *
	 * @param object $error The error.
	 *
	 * @return string The message
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function messageOf(object $error): string {
		if (method_exists($error, 'message') === true) {
			return (string)$error->message();
		}

		return '';
	}//end messageOf()


	/**
	 * The data path of a validation error joined by '/', or '' when it has none.
	 *
	 * @param object $error The error.
	 *
	 * @return string The path
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function pathOf(object $error): string {
		if (method_exists($error, 'data') === false) {
			return '';
		}

		$info = $error->data();
		if (is_object($info) === true && method_exists($info, 'path') === true) {
			return implode('/', (array)$info->path());
		}

		return '';
	}//end pathOf()

}//end class
