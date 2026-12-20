<?php

/**
 * OpenRegister federated config engine failure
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
 * The answer to a bundle, publish or install the federation engine refused or failed.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedEngineFailure {
	/**
	 * Words in an install failure that make it a trust refusal (403) rather than a 500.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_INSTALL_MARKERS = ['allowlist', 'trusted', 'signature', 'crossOrganisation'];

	/**
	 * A 404 for an unknown configuration type, a 500 for anything else.
	 *
	 * @param Throwable $error What the engine threw.
	 *
	 * @return JSONResponse The error answer.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function answer(Throwable $error): JSONResponse {
		if ($error instanceof UnexpectedValueException) {
			return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end answer()

	/**
	 * The answer to an install the federation engine refused or failed.
	 *
	 * @param Throwable $error What the install threw.
	 *
	 * @return JSONResponse 404 unknown type, 403 trust or manage refusal, or 500.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function installAnswer(Throwable $error): JSONResponse {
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
	}//end installAnswer()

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
}//end class
