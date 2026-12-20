<?php

/**
 * OpenRegister ConditionReferenceValue
 *
 * The value a json-logic `var`/`prop` reference reads from the evaluated document.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

/**
 * Resolves a condition reference to its dot path and the value at that path.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class ConditionReferenceValue {
	/**
	 * A reference operand's path with the value the document holds there.
	 *
	 * @param mixed                $reference The reference operand's argument.
	 * @param array<string, mixed> $document  The evaluation document.
	 *
	 * @return array{operand: string, value: mixed}|null The path and value, or null when it names no property.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function of(mixed $reference, array $document): ?array {
		$path = $this->pathOf(reference: $reference);
		if ($path === null) {
			return null;
		}

		return ['operand' => $path, 'value' => $this->read(path: $path, document: $document)];
	}//end of()

	/**
	 * The property path a reference operand names.
	 *
	 * JSONLogic writes `{"var": "bedrag"}` and also accepts
	 * `{"var": ["bedrag", "default"]}`, where the path is the first element.
	 * Anything that is not a non-empty string names no property.
	 *
	 * @param mixed $reference The reference operand's argument.
	 *
	 * @return string|null The path, or null when the operand names no property.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function pathOf(mixed $reference): ?string {
		$path = $this->firstOf(reference: $reference);
		if (is_string($path) === false || $path === '') {
			return null;
		}

		return $path;
	}//end pathOf()

	/**
	 * A reference's argument, or its first element when it is a non-empty list.
	 *
	 * @param mixed $reference The reference operand's argument.
	 *
	 * @return mixed The candidate path.
	 */
	private function firstOf(mixed $reference): mixed {
		if (is_array($reference) === true && $reference !== []) {
			return $reference[array_key_first($reference)];
		}

		return $reference;
	}//end firstOf()

	/**
	 * Read a dotted path out of the evaluation document.
	 *
	 * @param string $path The operand path.
	 * @param array<string, mixed> $document The evaluation document.
	 *
	 * @return mixed The value at the path, or null when the path is absent.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function read(string $path, array $document): mixed {
		$value = $document;
		foreach (explode('.', $path) as $segment) {
			// Once a segment is absent the value is null, and every step below null stays null.
			$value = $this->step(value: $value, segment: $segment);
		}

		return $value;
	}//end read()

	/**
	 * One segment down a dotted path.
	 *
	 * @param mixed $value The value reached so far.
	 * @param string $segment The next segment.
	 *
	 * @return mixed The value under the segment, or null when there is none.
	 */
	private function step(mixed $value, string $segment): mixed {
		if (is_array($value) === true && array_key_exists($segment, $value) === true) {
			return $value[$segment];
		}

		return null;
	}//end step()
}//end class
