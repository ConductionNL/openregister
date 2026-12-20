<?php

/**
 * OpenRegister DuplicateRequestParams
 *
 * The request parameters the duplicate-detection API reads: the unsaved
 * candidate body, a caller-supplied score cut-off and the file scope of a
 * near-duplicate request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use InvalidArgumentException;
use OCP\IRequest;

/**
 * Reads the duplicate-detection request parameters.
 *
 * @spec openspec/specs/duplicate-detection/spec.md
 */
final class DuplicateRequestParams {
	/**
	 * Wire the request.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The posted body, with the routing keys and every control removed.
	 *
	 * The cut-off is `_threshold`, not `threshold`, on purpose. A schema is
	 * free to declare a property called `threshold`, a permit register
	 * plausibly does, and a control sharing that name would silently drop the
	 * candidate's own value out of the comparison: the exact class of quiet
	 * wrong answer this endpoint exists to avoid. The underscore prefix is
	 * already the API's reserved namespace (`_extend`, `_ids`, `_watching`,
	 * `_unread`, `_dedupOverride`), so nothing that starts with one can be a
	 * property.
	 *
	 * @return array<string, mixed> The candidate body.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function candidate(): array {
		$candidate = $this->request->getParams();

		foreach (['register', 'schema', '_route', '@self', 'id'] as $reserved) {
			unset($candidate[$reserved]);
		}

		foreach (array_keys($candidate) as $key) {
			if (is_string($key) === true && str_starts_with($key, '_') === true) {
				unset($candidate[$key]);
			}
		}

		return $candidate;
	}//end candidate()

	/**
	 * A caller-supplied score cut-off, or null to use the schema's.
	 *
	 * One definition for both entry points. The listing spells the parameter
	 * `threshold` and the check spells it `_threshold`, because the check's
	 * body IS candidate data and a schema may legitimately declare a property
	 * called `threshold`; what they must not differ on is how the value is
	 * read, which is why the spelling is a parameter here and the parsing is
	 * not duplicated.
	 *
	 * Anything that is not a number is ignored rather than refused: a stray
	 * cut-off is not worth failing a read over, and falling back to the
	 * schema's own threshold is the answer the caller would have got by not
	 * sending one.
	 *
	 * @param string $key The request parameter to read.
	 *
	 * @return float|null The cut-off, or null when none was usably supplied.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function threshold(string $key): ?float {
		$value = $this->request->getParam($key);
		if ($value === null || (string)$value === '' || is_numeric($value) === false) {
			return null;
		}

		return (float)$value;
	}//end threshold()

	/**
	 * A list request parameter of strings, given as `key[]=a&key[]=b` or as `key=a,b`.
	 *
	 * @param string $key The parameter.
	 *
	 * @return list<string> The trimmed values, without empties.
	 *
	 * @throws InvalidArgumentException When the parameter is neither a list nor a string.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function strings(string $key): array {
		$values = [];
		foreach ($this->rawList(key: $key) as $value) {
			if (is_scalar($value) === true && trim((string)$value) !== '') {
				$values[] = trim((string)$value);
			}
		}

		return $values;
	}//end strings()

	/**
	 * A list request parameter of file ids, given as `key[]=1&key[]=2` or as `key=1,2`.
	 *
	 * @param string $key The parameter.
	 *
	 * @return list<int> The file ids.
	 *
	 * @throws InvalidArgumentException When the parameter is not a list or a value is not a positive integer.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function fileIds(string $key): array {
		return array_map(
			fn (string $value): int => $this->fileIdValue(key: $key, value: $value),
			$this->strings(key: $key)
		);
	}//end fileIds()

	/**
	 * The `folderId` request parameter, or null when it is absent.
	 *
	 * @return int|null The folder id.
	 *
	 * @throws InvalidArgumentException When it is not a positive integer.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function folderId(): ?int {
		$raw = $this->request->getParam('folderId');
		if ($raw === null || (is_string($raw) === true && trim($raw) === '')) {
			return null;
		}

		return $this->folderIdValue(raw: $raw);
	}//end folderId()

	/**
	 * A present `folderId` value read as a folder id.
	 *
	 * @param mixed $raw The parameter as given.
	 *
	 * @return int The folder id.
	 *
	 * @throws InvalidArgumentException When it is not a positive integer.
	 */
	private function folderIdValue(mixed $raw): int {
		if (is_scalar($raw) === false || ctype_digit(trim((string)$raw)) === false || (int)$raw <= 0) {
			throw new InvalidArgumentException('folderId must be a folder id');
		}

		return (int)$raw;
	}//end folderIdValue()

	/**
	 * A list request parameter as given: an array, or a comma-separated string split on its commas.
	 *
	 * @param string $key The parameter.
	 *
	 * @return array<mixed> The raw values.
	 *
	 * @throws InvalidArgumentException When the parameter is neither a list nor a string.
	 */
	private function rawList(string $key): array {
		$raw = $this->request->getParam($key, []);
		if (is_string($raw) === true) {
			$raw = explode(',', $raw);
		}

		if (is_array($raw) === false) {
			throw new InvalidArgumentException($key.' must be a list');
		}

		return $raw;
	}//end rawList()

	/**
	 * One trimmed list value read as a file id.
	 *
	 * @param string $key   The parameter, for the error message.
	 * @param string $value The trimmed, non-empty value.
	 *
	 * @return int The file id.
	 *
	 * @throws InvalidArgumentException When the value is not a positive integer.
	 */
	private function fileIdValue(string $key, string $value): int {
		if (ctype_digit($value) === false || (int)$value <= 0) {
			throw new InvalidArgumentException($key.' must hold file ids');
		}

		return (int)$value;
	}//end fileIdValue()
}//end class
