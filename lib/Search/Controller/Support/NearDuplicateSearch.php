<?php

/**
 * OpenRegister near duplicate search
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use InvalidArgumentException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Near-identical text groups among the files a request names and the caller may read.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
 */
final class NearDuplicateSearch {
	/**
	 * Bundle the request and the duplicate-detection services.
	 *
	 * @param IRequest                    $request  The current request.
	 * @param DuplicateControllerServices $services The duplicate-detection API services.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly DuplicateControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The near-duplicate groups of the files the request names, or the refusal.
	 *
	 * @param float|null $threshold A caller-supplied score cut-off, or null for the configured one.
	 *
	 * @return JSONResponse `groups` and `notCompared`; 400 for a bad scope, 401 without a user, 503 without a scope service.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function groups(?float $threshold): JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$found = $this->found(threshold: $threshold);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['groups' => $found['groups'], 'notCompared' => $found['notCompared']]);
	}//end groups()

	/**
	 * Why the request is refused: no signed-in user (401), or no scope service (503).
	 *
	 * @return JSONResponse|null The refusal, or null when the request may proceed.
	 */
	private function refusal(): ?JSONResponse {
		if ($this->services->session->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->services->detection->nearDuplicates === null) {
			return new JSONResponse(['error' => 'Near-duplicate detection is not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return null;
	}//end refusal()

	/**
	 * The text groups among the readable files the request names.
	 *
	 * @param float|null $threshold The score cut-off, or null for the configured one.
	 *
	 * @return array{groups: list<mixed>, notCompared: list<mixed>}
	 *
	 * @throws InvalidArgumentException When a parameter is malformed or the scope is refused.
	 */
	private function found(?float $threshold): array {
		$fileIds = $this->services->detection->nearDuplicates?->readableFileIds(
			scope: [
				'objectIds' => $this->listParam(key: 'objectIds', ints: false),
				'folderId'  => $this->folderIdParam(),
				'fileIds'   => $this->listParam(key: 'fileIds', ints: true),
			]
		) ?? [];

		return $this->services->detection->duplicates->findTextGroups(fileIds: $fileIds, threshold: $threshold);
	}//end found()

	/**
	 * A list request parameter, given as `key[]=a&key[]=b` or as `key=a,b`.
	 *
	 * @param string $key  The parameter.
	 * @param bool   $ints Whether the values are file ids: a value that is not a positive integer is refused.
	 *
	 * @return ($ints is true ? list<int> : list<string>) The values, without empties.
	 *
	 * @throws InvalidArgumentException When a file id is not a positive integer.
	 */
	private function listParam(string $key, bool $ints): array {
		$values = array_map(
			static fn (mixed $value): string => trim((string)$value),
			array_filter($this->rawListParam(key: $key), static fn (mixed $value): bool => is_scalar($value) === true && trim((string)$value) !== '')
		);
		if ($ints === false) {
			return array_values($values);
		}

		return array_map(fn (string $value): int => $this->fileIdValue(key: $key, value: $value), array_values($values));
	}//end listParam()

	/**
	 * A list request parameter as given: an array, or a comma-separated string split on its commas.
	 *
	 * @param string $key The parameter.
	 *
	 * @return array<mixed> The raw values.
	 *
	 * @throws InvalidArgumentException When the parameter is neither a list nor a string.
	 */
	private function rawListParam(string $key): array {
		$raw = $this->request->getParam($key, []);
		if (is_string($raw) === true) {
			$raw = explode(',', $raw);
		}

		if (is_array($raw) === false) {
			throw new InvalidArgumentException($key.' must be a list');
		}

		return $raw;
	}//end rawListParam()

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

	/**
	 * The `folderId` request parameter, or null when it is absent.
	 *
	 * @return int|null The folder id.
	 *
	 * @throws InvalidArgumentException When it is not a positive integer.
	 */
	private function folderIdParam(): ?int {
		$raw = $this->request->getParam('folderId');
		if ($this->isAbsent(raw: $raw) === true) {
			return null;
		}

		if ($this->isFileId(raw: $raw) === false) {
			throw new InvalidArgumentException('folderId must be a folder id');
		}

		return (int)$raw;
	}//end folderIdParam()

	/**
	 * Whether a raw parameter is missing or a blank string.
	 *
	 * @param mixed $raw The parameter as given.
	 *
	 * @return bool
	 */
	private function isAbsent(mixed $raw): bool {
		return $raw === null || (is_string($raw) === true && trim($raw) === '');
	}//end isAbsent()

	/**
	 * Whether a raw parameter is a positive integer.
	 *
	 * @param mixed $raw The parameter as given.
	 *
	 * @return bool
	 */
	private function isFileId(mixed $raw): bool {
		return is_scalar($raw) === true && ctype_digit(trim((string)$raw)) === true && (int)$raw > 0;
	}//end isFileId()
}//end class
