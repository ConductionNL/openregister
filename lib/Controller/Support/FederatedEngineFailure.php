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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;
use UnexpectedValueException;

/**
 * The answer to a bundle or publish the federation engine refused or failed.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedEngineFailure {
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
}//end class
