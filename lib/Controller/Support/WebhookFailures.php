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
 * @spec openspec/specs/webhook-management/spec.md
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
	 * Log a failed webhook action as an error and answer 500.
	 *
	 * @param string               $logMessage The error line to log.
	 * @param array<string, mixed> $context    The log context after the file and line.
	 * @param array<string, mixed> $data       The 500 response body.
	 *
	 * @return JSONResponse The 500 response.
	 */
	public function loggedFailure(string $logMessage, array $context, array $data): JSONResponse {
		$this->logger->error(message: $logMessage, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));

		return new JSONResponse(data: $data, statusCode: 500);
	}//end loggedFailure()

	/**
	 * Log a failed action on one webhook as an error and answer 500, worded per action.
	 *
	 * @param string     $action The action, a key of FAILURES.
	 * @param int        $id     The webhook id.
	 * @param \Exception $e      What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	public function failedOn(string $action, int $id, \Exception $e): JSONResponse {
		[$logLine, $error] = self::FAILURES[$action];

		return $this->loggedFailure(
			logMessage: '[WebhooksController] ' . $logLine . ': ' . $e->getMessage(),
			context: ['id' => $id, 'trace' => $e->getTraceAsString()],
			data: ['error' => $error]
		);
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

		return $this->loggedFailure(
			logMessage: '[WebhooksController] ' . $logLine . ': ' . $e->getMessage(),
			context: ['trace' => $e->getTraceAsString()],
			data: ['error' => $error]
		);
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
