<?php

/**
 * OpenRegister webhook failures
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

use OCA\OpenRegister\Db\Webhook;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Logs a failed webhook route and answers it with a 500.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookFailures {

	/**
	 * Per action on one webhook: the error line it logs and the error it answers with when it fails.
	 *
	 * @var array<string, array{string, string}>
	 */
	private const FAILURES = [
		'show' => ['Error retrieving webhook', 'Failed to retrieve webhook'],
		'destroy' => ['Error deleting webhook', 'Failed to delete webhook'],
		'logs' => ['Error retrieving webhook logs', 'Failed to retrieve webhook logs'],
		'logStats' => ['Error retrieving webhook log statistics', 'Failed to retrieve webhook log statistics'],
		'index' => ['Error listing webhooks', 'Failed to list webhooks'],
		'ownedIndex' => ['Error listing owned webhooks', 'Failed to list webhooks'],
	];

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(WebhooksControllerServices $services) {
		$this->logger = $services->mappers->logger;
	}//end __construct()

	/**
	 * Log an error line with the file and line it came from.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context What to log with it.
	 *
	 * @return void
	 */
	public function logged(string $message, array $context): void {
		$this->logger->error(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end logged()

	/**
	 * The 500 answer of a failed route.
	 *
	 * @param array<string, mixed> $data The response body.
	 *
	 * @return JSONResponse
	 */
	public function answered(array $data): JSONResponse {
		return new JSONResponse(data: $data, statusCode: 500);
	}//end answered()

	/**
	 * Log a failed action on one webhook and answer it.
	 *
	 * @param WebhookActionRef $ref The route and the webhook.
	 * @param \Exception       $e   What went wrong.
	 *
	 * @return JSONResponse A 500 naming the action that failed.
	 */
	public function failedOn(WebhookActionRef $ref, \Exception $e): JSONResponse {
		[$logLine, $error] = self::FAILURES[$ref->action];
		$this->logged(
			message: '[WebhooksController] ' . $logLine . ': ' . $e->getMessage(),
			context: ['id' => $ref->id, 'trace' => $e->getTraceAsString()]
		);

		return $this->answered(data: ['error' => $error]);
	}//end failedOn()

	/**
	 * Log a failed listing as an error and answer 500, worded per action.
	 *
	 * @param string     $action The action, a key of FAILURES.
	 * @param \Exception $e      What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	public function listingFailed(string $action, \Exception $e): JSONResponse {
		[$logLine, $error] = self::FAILURES[$action];

		$this->logged(message: '[WebhooksController] ' . $logLine . ': ' . $e->getMessage(), context: ['trace' => $e->getTraceAsString()]);

		return $this->answered(data: ['error' => $error]);
	}//end listingFailed()

	/**
	 * Log that a webhook was changed, naming it.
	 *
	 * @param string  $message The log line.
	 * @param Webhook $webhook The webhook.
	 *
	 * @return void
	 */
	public function logChanged(string $message, Webhook $webhook): void {
		$this->logger->info(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'id' => $webhook->getId(),
				'name' => $webhook->getName(),
			]
		);
	}//end logChanged()
}//end class
