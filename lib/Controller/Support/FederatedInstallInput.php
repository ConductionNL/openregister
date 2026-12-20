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

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;
use UnexpectedValueException;

/**
 * The checks on a shared-configuration install's input and the status its failure answers with.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedInstallInput {
	/**
	 * Words in an install failure that make it a trust refusal (403) rather than a 500.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_INSTALL_MARKERS = ['allowlist', 'trusted', 'signature', 'crossOrganisation'];

	/**
	 * The 400 an install request earns, checked in order: a type, a repo and path, their shape.
	 *
	 * @param string $type The requested type.
	 * @param string $repo The requested repo.
	 * @param string $path The requested path.
	 *
	 * @return JSONResponse|null The 400, or null when the request is well-formed.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function error(string $type, string $repo, string $path): ?JSONResponse {
		if ($type === '') {
			return new JSONResponse(['error' => 'An install needs a type.'], Http::STATUS_BAD_REQUEST);
		}

		if ($repo === '' || $path === '') {
			return new JSONResponse(['error' => 'An install needs a repo and a path.'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->isOneRepo(repo: $repo) === false || $this->isPlainPath(path: $path) === false) {
			return new JSONResponse(
				['error' => 'An install needs one owner/name repo and a path without empty, "." or ".." segments.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end error()

	/**
	 * The answer to an install the federation engine refused or failed.
	 *
	 * @param Throwable $error What the install threw.
	 *
	 * @return JSONResponse 404 unknown type, 403 trust or manage refusal, or 500.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function failure(Throwable $error): JSONResponse {
		if ($error instanceof UnexpectedValueException) {
			return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_NOT_FOUND);
		}

		if ($error instanceof NotAuthorizedException) {
			// A bundle that would change a register or schema the caller may
			// not manage, or that seeds objects, is refused for this caller.
			return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_FORBIDDEN);
		}

		$message = $error->getMessage();
		return new JSONResponse(['error' => $message], $this->failureStatus(message: $message));
	}//end failure()

	/**
	 * The status of a failed install.
	 *
	 * A blocked source, an untrusted key, a bad signature or a crossing rule
	 * is a 403; anything else a 500.
	 *
	 * @param string $message The failure message.
	 *
	 * @return integer 403 for a trust failure, 500 otherwise.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	private function failureStatus(string $message): int {
		foreach (self::FORBIDDEN_INSTALL_MARKERS as $marker) {
			if (str_contains($message, $marker) === true) {
				return Http::STATUS_FORBIDDEN;
			}
		}

		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end failureStatus()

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
