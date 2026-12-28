<?php

/**
 * OpenRegister ConditionOperandReader
 *
 * Finds the first reference operand in a condition clause's arguments and reads
 * the value the evaluation document holds at its path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * Names a clause's reference operand and the value it read.
 *
 * ConditionTracer decides which clause made a condition false; this class
 * answers the question that follows, the same way in both dialects: which
 * property did that clause read (`{"var": ...}` or `{"prop": ...}`), and what
 * did the document hold there.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class ConditionOperandReader {

	/**
	 * The keys that read a value off the document, in both dialects.
	 *
	 * @var array<int, string>
	 */
	private const REFERENCES = ['var', 'prop'];

	/**
	 * The first reference operand inside a list of arguments, with its value.
	 *
	 * A comparison is written reference-first by convention and by every
	 * example in the specs, so the first reference is the property the author
	 * was reasoning about. A comparison between two literals names neither.
	 *
	 * @param array<int|string, mixed> $args     The argument list.
	 * @param array<string, mixed>     $document The evaluation document.
	 *
	 * @return array{operand: string, value: mixed}|null The reference and its value, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function firstReference(array $args, array $document): ?array {
		foreach ($args as $arg) {
			$found = $this->referenceIn(arg: $arg, document: $document);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end firstReference()

	/**
	 * The reference one argument is, or holds when it is a nested expression.
	 *
	 * A nested expression may hold the reference:
	 * `{"gt": [{"-": [{"prop": "a"}, 1]}, 5]}`.
	 *
	 * @param mixed                $arg      One argument.
	 * @param array<string, mixed> $document The evaluation document.
	 *
	 * @return array{operand: string, value: mixed}|null The reference and its value, or null.
	 */
	private function referenceIn(mixed $arg, array $document): ?array {
		if (is_array($arg) === false || count($arg) !== 1) {
			return null;
		}

		$key = (string)array_key_first($arg);
		if (in_array($key, self::REFERENCES, true) === false) {
			return $this->firstReference(args: (array)($arg[$key] ?? []), document: $document);
		}

		return $this->referenceValue(reference: $arg[$key], document: $document);
	}//end referenceIn()

	/**
	 * A reference operand's path with the value the document holds there.
	 *
	 * @param mixed                $reference The reference operand's argument.
	 * @param array<string, mixed> $document  The evaluation document.
	 *
	 * @return array{operand: string, value: mixed}|null The path and value, or null when it names no property.
	 */
	private function referenceValue(mixed $reference, array $document): ?array {
		$path = $this->pathOf(reference: $reference);
		if ($path === null) {
			return null;
		}

		return ['operand' => $path, 'value' => $this->read(path: $path, document: $document)];
	}//end referenceValue()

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
	 * @param string               $path     The operand path.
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
	 * @param mixed  $value   The value reached so far.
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
