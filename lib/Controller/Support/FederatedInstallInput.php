<?php

/**
 * OpenRegister federated config install input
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * A shared-configuration install's type, repo and path, and the 400 a malformed one earns.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedInstallInput {
	/**
	 * The requested type.
	 *
	 * @var string
	 */
	public readonly string $type;

	/**
	 * The requested repo.
	 *
	 * @var string
	 */
	public readonly string $repo;

	/**
	 * The requested path.
	 *
	 * @var string
	 */
	public readonly string $path;

	/**
	 * Read the install's type, repo and path off the request, trimmed.
	 *
	 * @param IRequest $request The install request.
	 */
	public function __construct(IRequest $request) {
		$this->type = trim((string)$request->getParam('type', ''));
		$this->repo = trim((string)$request->getParam('repo', ''));
		$this->path = trim((string)$request->getParam('path', ''));
	}//end __construct()

	/**
	 * The 400 an install request earns, checked in order: a type, a repo and path, their shape.
	 *
	 * @return JSONResponse|null The 400, or null when the request is well-formed.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function error(): ?JSONResponse {
		return ($this->missing() ?? $this->malformed());
	}//end error()

	/**
	 * The 400 for an install without a type, or without a repo and path.
	 *
	 * @return JSONResponse|null The 400, or null when all three are given.
	 */
	private function missing(): ?JSONResponse {
		if ($this->type === '') {
			return new JSONResponse(['error' => 'An install needs a type.'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->repo === '' || $this->path === '') {
			return new JSONResponse(['error' => 'An install needs a repo and a path.'], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end missing()

	/**
	 * The 400 for a repo that is not one owner/name pair or a path with empty, "." or ".." segments.
	 *
	 * @return JSONResponse|null The 400, or null when both are well-formed.
	 */
	private function malformed(): ?JSONResponse {
		if ($this->isOneRepo(repo: $this->repo) === false || $this->isPlainPath(path: $this->path) === false) {
			return new JSONResponse(
				['error' => 'An install needs one owner/name repo and a path without empty, "." or ".." segments.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end malformed()

	/**
	 * Whether a repo is exactly one `owner/name` pair, the string the allowlist judges.
	 *
	 * @param string $repo The requested repo.
	 *
	 * @return bool True for one owner and one name, neither `.` nor `..`.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	private function isOneRepo(string $repo): bool {
		if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo) !== 1) {
			return false;
		}

		foreach (explode('/', $repo) as $part) {
			if ($part === '.' || $part === '..') {
				return false;
			}
		}

		return true;
	}//end isOneRepo()

	/**
	 * Whether a path inside the repo names a file without climbing out of it.
	 *
	 * @param string $path The requested path.
	 *
	 * @return bool True when no segment is empty, `.` or `..`.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	private function isPlainPath(string $path): bool {
		foreach (explode('/', $path) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				return false;
			}
		}

		return true;
	}//end isPlainPath()
}//end class
