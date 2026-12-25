<?php

/**
 * OpenRegister webhook replies trait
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * The answers every webhook route refuses with, used as `self::`.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
trait WebhookRepliesTrait {

	/**
	 * The 422 an owned webhook's subscription is refused with, naming the field.
	 *
	 * @param array{field: string, message: string} $refusal The refusal.
	 *
	 * @return JSONResponse
	 */
	private static function ownedWebhookRefused(array $refusal): JSONResponse {
		return new JSONResponse(data: ['error' => $refusal['message'], 'field' => $refusal['field']], statusCode: 422);
	}//end ownedWebhookRefused()

	/**
	 * Build a 403 response for callers without admin rights.
	 *
	 * @return JSONResponse JSON 403 response with a generic error message.
	 */
	private static function forbiddenResponse(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Administrator privileges are required to manage webhooks',
			],
			statusCode: 403
		);
	}//end forbiddenResponse()

	/**
	 * The 404 answer for a webhook id that does not exist.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function webhookNotFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Webhook not found'], statusCode: 404);
	}//end webhookNotFound()
}//end trait
