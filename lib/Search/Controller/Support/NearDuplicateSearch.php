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
	 */
	public function groups(?float $threshold): JSONResponse {
		if ($this->services->session->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$scope = $this->services->nearDuplicates;
		if ($scope === null) {
			return new JSONResponse(['error' => 'Near-duplicate detection is not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		try {
			$fileIds = $scope->readableFileIds(
				objectIds: $this->listParam(key: 'objectIds', ints: false),
				folderId: $this->folderIdParam(),
				fileIds: $this->listParam(key: 'fileIds', ints: true)
			);
			$found   = $this->services->duplicates->findTextGroups(fileIds: $fileIds, threshold: $threshold);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['groups' => $found['groups'], 'notCompared' => $found['notCompared']]);
	}//end groups()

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
		$values = [];
		foreach ($this->rawListParam(key: $key) as $value) {
			if (is_scalar($value) === false || trim((string)$value) === '') {
				continue;
			}

			$value = trim((string)$value);
			if ($ints === true) {
				$value = $this->fileIdValue(key: $key, value: $value);
			}

			$values[] = $value;
		}

		return $values;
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
		if ($raw === null || (is_string($raw) === true && trim($raw) === '')) {
			return null;
		}

		if (is_scalar($raw) === false || ctype_digit(trim((string)$raw)) === false || (int)$raw <= 0) {
			throw new InvalidArgumentException('folderId must be a folder id');
		}

		return (int)$raw;
	}//end folderIdParam()
}//end class
