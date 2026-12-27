<?php

/**
 * An install of a shared configuration bundle, as one request asks for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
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
 * Checks the repo and path of an install, fetches the bundle from them and installs it.
 *
 * The bundle is fetched here from the requested repo and path, and that repo is the
 * source the allowlist judges; a bundle or source in the request body is never
 * trusted. The install gate stays with the controller.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigInstall {

	/**
	 * Words in an install failure that make it a trust refusal (403) rather than a 500.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_INSTALL_MARKERS = ['allowlist', 'trusted', 'signature', 'crossOrganisation'];

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		private readonly FederatedConfigControllerServices $services,
	) {
	}//end __construct()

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
	public function inputError(string $type, string $repo, string $path): ?JSONResponse {
		if ($type === '') {
			return $this->badInstall(error: 'An install needs a type.');
		}

		if ($repo === '' || $path === '') {
			return $this->badInstall(error: 'An install needs a repo and a path.');
		}

		return $this->installShapeError(repo: $repo, path: $path);
	}//end inputError()

	/**
	 * The 400 for a repo that is not one owner/name or a path with an empty, "." or ".." segment, or null.
	 *
	 * @param string $repo The requested repo.
	 * @param string $path The requested path.
	 *
	 * @return JSONResponse|null The 400, or null when both are well-formed.
	 */
	private function installShapeError(string $repo, string $path): ?JSONResponse {
		if ($this->isOneRepo(repo: $repo) === true && $this->isPlainPath(path: $path) === true) {
			return null;
		}

		return $this->badInstall(error: 'An install needs one owner/name repo and a path without empty, "." or ".." segments.');
	}//end installShapeError()

	/**
	 * A 400 reply for a malformed install request.
	 *
	 * @param string $error The error message.
	 *
	 * @return JSONResponse The 400.
	 */
	private function badInstall(string $error): JSONResponse {
		return new JSONResponse(['error' => $error], Http::STATUS_BAD_REQUEST);
	}//end badInstall()

	/**
	 * Fetch the bundle from the requested repo and path, then install it with that repo as its source.
	 *
	 * @param string $type The bundle type.
	 * @param string $repo The owner/name repo.
	 * @param string      $path         The bundle's path in it.
	 * @param string|null $credentialId The caller's chosen store credential, or null for none.
	 *
	 * @return JSONResponse The install result, or 404 when the bundle cannot be read.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function installFrom(string $type, string $repo, string $path, ?string $credentialId): JSONResponse {
		try {
			$bundle = $this->services->service->fetchBundle(repo: $repo, path: $path, credentialId: $credentialId);
		} catch (Throwable $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->runInstall(type: $type, bundle: $bundle, source: $repo);
	}//end installFrom()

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

	/**
	 * Install a fetched bundle of a type and map a failure to its status.
	 *
	 * @param string $type   The shareable configuration type id.
	 * @param array  $bundle The bundle fetched from the source.
	 * @param string $source The repo the bundle was fetched from.
	 *
	 * @return JSONResponse The install result, 404 unknown type, 403 trust or manage refusal, or 500.
	 */
	private function runInstall(string $type, array $bundle, string $source): JSONResponse {
		try {
			$result = $this->services->service->install(typeId: $type, bundle: $bundle, source: $source);
		} catch (UnexpectedValueException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (NotAuthorizedException $e) {
			// A bundle that would change a register or schema the caller may
			// not manage, or that seeds objects, is refused for this caller.
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$message = $e->getMessage();
			return new JSONResponse(['error' => $message], $this->installFailureStatus(message: $message));
		}

		return new JSONResponse($result);
	}//end runInstall()

	/**
	 * The status of a failed install.
	 *
	 * A blocked source, an untrusted key, a bad signature or a crossing rule
	 * is a 403; anything else a 500.
	 *
	 * @param string $message The failure message.
	 *
	 * @return integer 403 for a trust failure, 500 otherwise.
	 */
	private function installFailureStatus(string $message): int {
		foreach (self::FORBIDDEN_INSTALL_MARKERS as $marker) {
			if (str_contains($message, $marker) === true) {
				return Http::STATUS_FORBIDDEN;
			}
		}

		return Http::STATUS_INTERNAL_SERVER_ERROR;
	}//end installFailureStatus()
}//end class
