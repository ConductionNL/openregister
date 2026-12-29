<?php

/**
 * The `writeOnly` inputs of a run in progress, held for this request only.
 *
 * A sensitive input (a PIN, a one-time code) must reach the steps that use
 * it and must never be written to the run's stored context or the audit
 * digest. So it never enters the context: the context carries only an opaque
 * reference, and the `openregister.action-inputs` node exchanges that
 * reference for the values here. The values die with the request, which is
 * why an action with a writeOnly input cannot run async (the schema save
 * refuses that combination).
 *
 * The steps carry the values in their items, so whatever stores a run (its
 * log of step inputs and outputs, its step rows, its final items, its context)
 * passes it through {@see redactItems()} and {@see redactLog()} first (by
 * key), and {@see redactCopies()} (a whole string equal to a secret of four
 * or more characters), so no timestamp, uuid or counter is cut into.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\Service\Flow\FlowResumeState;

/**
 * Request-scoped holder of writeOnly action inputs.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
 */
final class ObjectActionSecrets {

	/**
	 * The run-context key carrying the reference.
	 *
	 * @var string
	 */
	public const CONTEXT_KEY = 'inputsRef';

	/**
	 * What a held value is replaced by in stored run data.
	 */
	public const REDACTED = '[redacted]';

	/**
	 * The shortest secret also looked for outside its own key: as a whole
	 * copied string value, or as a whole token in a free text.
	 */
	public const MIN_EMBEDDED_LENGTH = 4;

	/**
	 * Keys the copy pass never enters, at any depth: the resume slots a
	 * suspended run reads back (FlowResumeState's context key) and the step
	 * log's metrics. A value there is the engine's own, never a step's copy.
	 */
	public const UNTOUCHED_KEYS = [
		FlowResumeState::CONTEXT_KEY,
		'durationMs',
		'itemsIn',
		'itemsOut',
		'count',
		'truncated',
		'firings',
		'sequence',
		'startedAt',
	];

	/**
	 * Held values by reference.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $held = [];

	/**
	 * Hold values and answer the reference that reads them back.
	 *
	 * @param array<string, mixed> $values The writeOnly inputs.
	 *
	 * @return string The reference.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function hold(array $values): string {
		$ref = bin2hex(random_bytes(16));
		self::$held[$ref] = $values;

		return $ref;
	}//end hold()

	/**
	 * The values held under a reference, or none.
	 *
	 * @param mixed $ref The reference from the run context.
	 *
	 * @return array<string, mixed> The values.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function read(mixed $ref): array {
		if (is_string($ref) === false) {
			return [];
		}

		return (self::$held[$ref] ?? []);
	}//end read()

	/**
	 * Items with the held inputs of this reference redacted where the
	 * `openregister.action-inputs` node puts them: `json.inputs.<name>`.
	 *
	 * BY KEY, NEVER BY VALUE. A secret "1" or "2026" also occurs in counters,
	 * timestamps and uuids, and those carry what a resumed run needs; only
	 * the named input is replaced.
	 *
	 * @param array<int|string, mixed> $items Flow items.
	 * @param mixed                    $ref   The reference the run's context carries.
	 *
	 * @return array<int|string, mixed> The items.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function redactItems(array $items, mixed $ref): array {
		$names = array_keys($this->read(ref: $ref));
		if ($names === []) {
			return $items;
		}

		foreach ($items as $index => $item) {
			if (is_array($item) === false || is_array($item['json']['inputs'] ?? null) === false) {
				continue;
			}

			$items[$index] = $this->redactedInputs(item: $item, names: $names);
		}

		return $items;
	}//end redactItems()

	/**
	 * The item with each named secret input replaced by the redaction marker.
	 *
	 * @param array<string, mixed> $item  The item, carrying `json.inputs`.
	 * @param array<int, string>   $names The secret input names.
	 *
	 * @return array<string, mixed> The redacted item.
	 */
	private function redactedInputs(array $item, array $names): array {
		foreach ($names as $name) {
			if (array_key_exists($name, $item['json']['inputs']) === true) {
				$item['json']['inputs'][$name] = self::REDACTED;
			}
		}

		return $item;
	}//end redactedInputs()

	/**
	 * Log entries with the item samples of each step (`input`, `output`) redacted.
	 *
	 * @param array<int, mixed> $log The entries.
	 * @param mixed             $ref The reference.
	 *
	 * @return array<int, mixed> The entries.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function redactLog(array $log, mixed $ref): array {
		foreach ($log as $index => $entry) {
			foreach (['input', 'output'] as $side) {
				if (is_array($entry) === true && is_array($entry[$side]['items'] ?? null) === true) {
					$entry[$side]['items'] = $this->redactItems(items: $entry[$side]['items'], ref: $ref);
				}
			}

			$log[$index] = $entry;
		}

		return $log;
	}//end redactLog()

	/**
	 * A free text (an error message) with every held value of at least
	 * {@see MIN_EMBEDDED_LENGTH} characters replaced where it stands as a whole
	 * token: not inside a longer run of letters or digits. Punctuation (a dash,
	 * an underscore) is a boundary, so "PIN-2026" and "user_2026" are caught;
	 * a date such as 2026-10-30 in the text loses its year too, which is
	 * acceptable in a free-text error and nowhere else.
	 *
	 * @param string|null $text The text.
	 * @param mixed       $ref  The reference.
	 *
	 * @return string|null The text.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function redactText(?string $text, mixed $ref): ?string {
		if ($text === null) {
			return null;
		}

		foreach ($this->copyableSecrets(ref: $ref) as $secret) {
			$pattern = '/(?<![A-Za-z0-9])' . preg_quote($secret, '/') . '(?![A-Za-z0-9])/';
			$text    = (string)preg_replace($pattern, self::REDACTED, $text);
		}

		return $text;
	}//end redactText()

	/**
	 * The data with every string, int or float whose whole value (as a string)
	 * equals a held value of at least {@see MIN_EMBEDDED_LENGTH} characters
	 * replaced: the copies a later step made (`json.code` set from
	 * `{{inputs.pin}}`, `json.num` from a numeric input).
	 *
	 * Exact match only, never a substring, so a timestamp or a uuid that
	 * contains the same digits stays intact; a counter like 1 is under the
	 * four-character minimum and stays; objects are never touched. The limit:
	 * a secret embedded inside a longer string is not found.
	 *
	 * @param mixed $data The data.
	 * @param mixed $ref  The reference.
	 *
	 * @return mixed The data.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function redactCopies(mixed $data, mixed $ref): mixed {
		$secrets = $this->copyableSecrets(ref: $ref);
		if ($secrets === []) {
			return $data;
		}

		return $this->replaceCopies(data: $data, copies: new SecretCopies(secrets: $secrets, numbers: $this->numericSecrets(ref: $ref)));
	}//end redactCopies()

	/**
	 * The string forms of the held values that were themselves numbers, of at
	 * least {@see MIN_EMBEDDED_LENGTH} characters. Only these match a number:
	 * a string PIN "1234" never matches the int 1234 (a duration, a year).
	 *
	 * @param mixed $ref The reference.
	 *
	 * @return array<int, string>
	 */
	private function numericSecrets(mixed $ref): array {
		$numbers = [];
		foreach ($this->read(ref: $ref) as $value) {
			if ((is_int($value) === true || is_float($value) === true) && strlen((string)$value) >= self::MIN_EMBEDDED_LENGTH) {
				$numbers[] = (string)$value;
			}
		}

		return $numbers;
	}//end numericSecrets()

	/**
	 * Walk the data, replacing whole-string copies.
	 *
	 * @param mixed        $data   The data.
	 * @param SecretCopies $copies The secrets a value may be a copy of.
	 *
	 * @return mixed The data.
	 */
	private function replaceCopies(mixed $data, SecretCopies $copies): mixed {
		if ($this->isSecretCopy(data: $data, copies: $copies) === true) {
			return self::REDACTED;
		}

		if (is_array($data) === false) {
			return $data;
		}

		foreach ($data as $key => $value) {
			// The resume slots a suspended run reads back, and the log's metrics.
			if (in_array($key, self::UNTOUCHED_KEYS, true) === true) {
				continue;
			}

			$data[$key] = $this->replaceCopies(data: $value, copies: $copies);
		}

		return $data;
	}//end replaceCopies()

	/**
	 * Whether a scalar is a copy of a secret: the secret text, or a number written as one.
	 *
	 * @param mixed        $data   The value.
	 * @param SecretCopies $copies The secrets and their numeric spellings.
	 *
	 * @return boolean Whether it must be redacted.
	 */
	private function isSecretCopy(mixed $data, SecretCopies $copies): bool {
		if (is_string($data) === true && in_array($data, $copies->secrets, true) === true) {
			return true;
		}

		return (is_int($data) === true || is_float($data) === true) && in_array((string)$data, $copies->numbers, true) === true;
	}//end isSecretCopy()

	/**
	 * The held values long enough to be looked for outside their own key.
	 *
	 * @param mixed $ref The reference.
	 *
	 * @return array<int, string>
	 */
	private function copyableSecrets(mixed $ref): array {
		return array_values(
			array_filter(
				$this->secretStrings(ref: $ref),
				static fn (string $secret): bool => strlen($secret) >= self::MIN_EMBEDDED_LENGTH
			)
		);
	}//end copyableSecrets()

	/**
	 * The held values as non-empty strings.
	 *
	 * @param mixed $ref The reference.
	 *
	 * @return array<int, string>
	 */
	private function secretStrings(mixed $ref): array {
		$secrets = [];
		foreach ($this->read(ref: $ref) as $value) {
			if (self::isSecretString(value: $value) === true) {
				$secrets[] = (string)$value;
			}
		}

		return $secrets;
	}//end secretStrings()

	/**
	 * Whether a held value is a scalar that reads as a non-empty string.
	 *
	 * @param mixed $value The held value.
	 *
	 * @return bool True for a non-empty string, an int or a float.
	 */
	private static function isSecretString(mixed $value): bool {
		if (is_string($value) === false && is_int($value) === false && is_float($value) === false) {
			return false;
		}

		return (string)$value !== '';
	}//end isSecretString()

	/**
	 * Forget the values held under a reference.
	 *
	 * @param string $ref The reference.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function release(string $ref): void {
		unset(self::$held[$ref]);
	}//end release()
}//end class
