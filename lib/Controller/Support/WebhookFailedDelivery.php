<?php

/**
 * OpenRegister webhook failed delivery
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

use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The 500 answer of a delivery that failed, carrying the latest log's error when there is one.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookFailedDelivery {

	/**
	 * Webhook log mapper.
	 *
	 * @var WebhookLogMapperInterface
	 */
	private readonly WebhookLogMapperInterface $webhookLogMapper;

	/**
	 * Constructor.
	 *
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(WebhooksControllerServices $services) {
		$this->webhookLogMapper = $services->mappers->webhookLogMapper;
	}//end __construct()

	/**
	 * The 500 response for a delivery that failed, with the error the webhook's newest log entry recorded.
	 *
	 * @param int    $webhookId The webhook that was delivered.
	 * @param string $message   The message when the log entry records none.
	 *
	 * @return JSONResponse The error response.
	 */
	public function response(int $webhookId, string $message): JSONResponse {
		$latestLogs = $this->webhookLogMapper->findByWebhook(webhookId: $webhookId, page: new ListQuery(limit: 1, offset: 0));
		$responseData = [
			'success' => false,
			'message' => $message,
		];

		if (empty($latestLogs) === false) {
			$responseData = self::withLatestLog(responseData: $responseData, latestLog: $latestLogs[0]);
		}

		return new JSONResponse(
			data: $responseData,
			statusCode: 500
		);
	}//end response()

	/**
	 * The failure answer, told what the latest delivery log says went wrong.
	 *
	 * @param array<string, mixed> $responseData The answer so far.
	 * @param WebhookLog           $latestLog    The webhook's latest delivery log.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private static function withLatestLog(array $responseData, WebhookLog $latestLog): array {
		if ($latestLog->getErrorMessage() !== null) {
			$responseData['message'] = $latestLog->getErrorMessage();
		}

		if ($latestLog->getStatusCode() !== null) {
			$responseData['error_details'] = [
				'status_code' => $latestLog->getStatusCode(),
				'response_body' => $latestLog->getResponseBody(),
			];
		}

		return $responseData;
	}//end withLatestLog()
}//end class
