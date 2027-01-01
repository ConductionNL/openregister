<?php

/**
 * SampleValidationErrors: the refusals of a save's pre-write checks, per property.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;

/**
 * Turns the exception a save's pre-write checks throw into one entry per
 * refused property, naming the rule.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
 */
final class SampleValidationErrors {

	/**
	 * The start of the message a unique-field refusal carries.
	 *
	 * @var string
	 */
	private const UNIQUE_MESSAGE = 'Fields are not unique';

	/**
	 * The refusals a schema validation or a write rule threw.
	 *
	 * A schema refusal carries the validator's error tree and is split per
	 * JSON pointer; a write rule (bounds, groups, geometry, read-only, lens)
	 * carries a message alone.
	 *
	 * @param ValidationException $exception The refusal.
	 *
	 * @return array<int, array{property: string|null, message: string, rule: string}>
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public static function fromValidation(ValidationException $exception): array {
		$tree = $exception->getErrors();
		if ($tree === null) {
			return [['property' => null, 'message' => $exception->getMessage(), 'rule' => 'write-rule']];
		}

		$formatter = new ErrorFormatter();
		[$errors, $handled] = self::missingRequired(error: $tree, formatter: $formatter);
		$errors = array_merge($errors, self::schemaErrors(formatted: $formatter->format($tree), handled: $handled));

		if ($errors === []) {
			return [['property' => null, 'message' => $exception->getMessage(), 'rule' => 'schema']];
		}

		return $errors;
	}//end fromValidation()

	/**
	 * One schema error per formatted message that the missing-required pass did not already report.
	 *
	 * @param array<mixed>  $formatted The formatter's messages, keyed by JSON pointer.
	 * @param array<string> $handled   Pointer and message pairs already reported, joined by a newline.
	 *
	 * @return array<int, array{property: ?string, message: string, rule: string}> The errors.
	 */
	private static function schemaErrors(array $formatted, array $handled): array {
		$errors = [];
		foreach ($formatted as $pointer => $messages) {
			foreach ((array) $messages as $message) {
				if (in_array((string) $pointer . "\n" . (string) $message, $handled, true) === true) {
					continue;
				}

				$errors[] = ['property' => self::property(pointer: (string) $pointer), 'message' => (string) $message, 'rule' => 'schema'];
			}
		}

		return $errors;
	}//end schemaErrors()

	/**
	 * A row per missing required property, named by its own path.
	 *
	 * The validator reports `required` on the object that lacks the property, so
	 * the formatter keys it by that object's pointer (the root for a top-level
	 * property) and the row would name no property. Each missing property gets
	 * its own row instead; the formatter's message for that error is returned as
	 * handled so it is not listed twice.
	 *
	 * @param ValidationError $error     The error tree.
	 * @param ErrorFormatter  $formatter The formatter, for the handled messages.
	 *
	 * @return array{0: array<int, array{property: string|null, message: string, rule: string}>, 1: list<string>}
	 */
	private static function missingRequired(ValidationError $error, ErrorFormatter $formatter): array {
		[$rows, $handled] = self::ownMissingRequired(error: $error, formatter: $formatter);
		foreach ($error->subErrors() as $sub) {
			[$subRows, $subHandled] = self::missingRequired(error: $sub, formatter: $formatter);
			$rows    = [...$rows, ...$subRows];
			$handled = [...$handled, ...$subHandled];
		}

		return [$rows, $handled];
	}//end missingRequired()

	/**
	 * The missing-property rows of one `required` error, and the message it handled.
	 *
	 * @param ValidationError $error     The error node.
	 * @param ErrorFormatter  $formatter The formatter whose message the node's own text is matched by.
	 *
	 * @return array{0: array<int, array{property: string|null, message: string, rule: string}>, 1: list<string>} The rows and the handled messages.
	 */
	private static function ownMissingRequired(ValidationError $error, ErrorFormatter $formatter): array {
		$rows = [];
		if ($error->keyword() !== 'required') {
			return [$rows, []];
		}

		$path = array_map('strval', $error->data()->fullPath());
		foreach ((array) ($error->args()['missing'] ?? []) as $missing) {
			$property = implode('/', [...$path, (string) $missing]);
			$rows[]   = ['property' => $property, 'message' => 'The required property ' . $property . ' is missing.', 'rule' => 'schema'];
		}

		if ($rows === []) {
			return [$rows, []];
		}

		return [$rows, ['/' . implode('/', $path) . "\n" . $formatter->formatErrorMessage($error)]];
	}//end ownMissingRequired()

	/**
	 * The refusals a unique-field or extended-field-type check threw, keyed by property.
	 *
	 * @param CustomValidationException $exception The refusal.
	 *
	 * @return array<int, array{property: string|null, message: string, rule: string}>
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public static function fromCustom(CustomValidationException $exception): array {
		$rule = 'field-type';
		if (str_starts_with($exception->getMessage(), self::UNIQUE_MESSAGE) === true) {
			$rule = 'unique';
		}

		$errors = self::perProperty(exception: $exception, rule: $rule);
		if ($errors === []) {
			return [['property' => null, 'message' => $exception->getMessage(), 'rule' => $rule]];
		}

		return $errors;
	}//end fromCustom()

	/**
	 * One error per message the refusal holds for a property, all under the same rule.
	 *
	 * @param CustomValidationException $exception The refusal.
	 * @param string                    $rule      The rule the refusal broke.
	 *
	 * @return array<int, array{property: string, message: string, rule: string}>
	 */
	private static function perProperty(CustomValidationException $exception, string $rule): array {
		$errors = [];
		foreach ($exception->getErrors() as $property => $messages) {
			foreach ((array) $messages as $message) {
				$errors[] = ['property' => (string) $property, 'message' => (string) $message, 'rule' => $rule];
			}
		}

		return $errors;
	}//end perProperty()

	/**
	 * The property a JSON pointer names: the pointer without its leading slash, null for the root.
	 *
	 * @param string $pointer The pointer, e.g. `/gemeente` or `/adres/postcode`.
	 *
	 * @return string|null
	 */
	private static function property(string $pointer): ?string {
		$property = ltrim($pointer, '/');
		if ($property === '') {
			return null;
		}

		return $property;
	}//end property()
}//end class
