<?php

/**
 * MoveFitVerdicts - what a move says when the target schema does or does not fit
 *
 * Split out of MoveObject: turns the outcome of a validation into the verdict
 * `{fits, errors}` a move reports, naming the failing property where it can.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Opis\JsonSchema\ValidationResult;
use Throwable;

/**
 * Builds the fit verdict of a move.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
 */
class MoveFitVerdicts {

	/**
	 * The verdict when the target schema could not be checked at all: it does not fit.
	 *
	 * @param Throwable $error Why the validation could not run.
	 *
	 * @return array{fits: bool, errors: array<int, string>} The verdict.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
	 */
	public function uncheckable(Throwable $error): array {
		return [
			'fits' => false,
			'errors' => ['The target schema could not be checked, so nothing was moved: ' . $error->getMessage()],
		];
	}//end uncheckable()

	/**
	 * The verdict of a validation that ran: fits, or the sentences of what does not.
	 *
	 * @param ValidationResult $result The validation.
	 *
	 * @return array{fits: bool, errors: array<int, string>} The verdict.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
	 */
	public function verdictOf(ValidationResult $result): array {
		if ($result->isValid() === true) {
			return ['fits' => true, 'errors' => []];
		}

		return ['fits' => false, 'errors' => $this->errorsOf(result: $result)];
	}//end verdictOf()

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
	private function errorsOf(ValidationResult $result): array {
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
	}//end errorsOf()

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
