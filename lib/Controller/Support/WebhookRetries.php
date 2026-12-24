<?php

/**
 * OpenRegister webhook retries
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
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Re-fires a failed webhook delivery from its log.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookRetries {
	use WebhookRepliesTrait;

	/**
	 * Webhook mapper.
	 *
	 * @var WebhookMapperInterface
	 */
	private readonly WebhookMapperInterface $webhookMapper;

	/**
	 * Webhook log mapper.
	 *
	 * @var WebhookLogMapperInterface
	 */
	private readonly WebhookLogMapperInterface $webhookLogMapper;

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Logs a failure and answers it.
	 *
	 * @var WebhookFailures
	 */
	private readonly WebhookFailures $failures;

	/**
	 * Fires the delivery again.
	 *
	 * @var WebhookRedelivery
	 */
	private readonly WebhookRedelivery $redelivery;

	/**
	 * Constructor.
	 *
	 * @param WebhookAccess              $access   Who is calling.
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(
		private readonly WebhookAccess $access,
		WebhooksControllerServices $services,
	) {
		$this->webhookMapper = $services->mappers->webhookMapper;
		$this->webhookLogMapper = $services->mappers->webhookLogMapper;
		$this->logger = $services->mappers->logger;
		$this->failures = new WebhookFailures(services: $services);
		$this->redelivery = new WebhookRedelivery(services: $services);
	}//end __construct()

	/**
	 * Re-fire a failed delivery: an admin's for any log, an owner's for their own webhook's.
	 *
	 * @param int $logId The delivery log to retry.
	 *
	 * @return JSONResponse The outcome of the redelivery, or the refusal.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function retry(int $logId): JSONResponse {
		$isAdmin = $this->access->isCurrentUserAdmin();
		if ($isAdmin === false && $this->access->callerMayOwn() === false) {
			return self::forbiddenResponse();
		}

		try {
			return $this->retryLog(logId: $logId, isAdmin: $isAdmin);
		} catch (DoesNotExistException $e) {
			return $this->retryLogMissing(logId: $logId, e: $e);
		} catch (\Exception $e) {
			return $this->retryFailed(logId: $logId, e: $e);
		}
	}//end retry()

	/**
	 * Log a failed retry as an error and answer 500.
	 *
	 * @param int        $logId The log id.
	 * @param \Exception $e     What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function retryFailed(int $logId, \Exception $e): JSONResponse {
		$this->failures->logged(
			message: '[WebhooksController] Error retrying webhook: ' . $e->getMessage(),
			context: ['log_id' => $logId, 'trace' => $e->getTraceAsString()]
		);

		return $this->failures->answered(data: ['error' => 'Failed to retry webhook']);
	}//end retryFailed()

	/**
	 * Log a retry of a log that does not exist and answer 404.
	 *
	 * @param int                   $logId The log id.
	 * @param DoesNotExistException $e     The lookup failure.
	 *
	 * @return JSONResponse The 404 response.
	 */
	private function retryLogMissing(int $logId, DoesNotExistException $e): JSONResponse {
		$this->logger->error(
			message: '[WebhooksController] Webhook log not found for retry: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'log_id' => $logId, 'trace' => $e->getTraceAsString()]
		);

		return new JSONResponse(data: ['error' => 'Webhook log not found'], statusCode: 404);
	}//end retryLogMissing()

	/**
	 * Retry the delivery a failed log entry records.
	 *
	 * The log entity's property is named `webhook`, so its id is read with getWebhook().
	 *
	 * @param int  $logId   Log entry ID
	 * @param bool $isAdmin Whether the caller is an administrator.
	 *
	 * @return JSONResponse The retry result, or 400 for a successful delivery
	 *
	 * @throws DoesNotExistException When no log entry has this id; retry() answers 404.
	 * @throws \Exception When reading or redelivering the log fails; retry() answers 500.
	 */
	private function retryLog(int $logId, bool $isAdmin): JSONResponse {
		$log = $this->webhookLogMapper->find($logId);
		if ($isAdmin === false
			&& $this->access->mayManage(webhook: $this->webhookMapper->find($log->getWebhook())) === false
		) {
			// Checked before the log's outcome is told, so another person's logs cannot be probed.
			return new JSONResponse(data: ['error' => 'Webhook log not found'], statusCode: 404);
		}

		if ($log->getSuccess() === true) {
			return new JSONResponse(data: ['error' => 'Cannot retry a successful webhook delivery'], statusCode: 400);
		}

		$webhook = $this->webhookMapper->find($log->getWebhook());
		return $this->redelivery->redeliver(log: $log, webhook: $webhook);
	}//end retryLog()

}//end class
