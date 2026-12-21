<?php

/**
 * OpenRegister Webhook Receiver Breaker
 *
 * The circuit breaker of a webhook receiver host: refuse, count and defer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyRefusalInterface;
use Psr\Log\LoggerInterface;

/**
 * Guards webhook deliveries with the receiver host's breaker (split out of WebhookService; design D-2, D-6).
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
final class WebhookReceiverBreaker {

	/**
	 * Constructor
	 *
	 * @param DependencyBreakerInterface|null $breakers  The receiver breakers; null sends every delivery unguarded
	 * @param WebhookLogMapperInterface       $logMapper Stores the log row of a deferred delivery
	 * @param LoggerInterface                 $logger    Logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?DependencyBreakerInterface $breakers,
		private readonly WebhookLogMapperInterface $logMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The breaker key of a webhook's receiver host, or null when there is no breaker or no host.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return string|null The `webhook:{host}` key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function receiverBreakerKey(Webhook $webhook): ?string {
		if ($this->breakers === null) {
			return null;
		}

		$host = parse_url((string) $webhook->getUrl(), PHP_URL_HOST);
		if (is_string($host) === false || $host === '') {
			return null;
		}

		return $this->breakers->webhookKey(host: $host);
	}//end receiverBreakerKey()

	/**
	 * The open receiver breaker's refusal, or null when the request may go out.
	 *
	 * @param string|null $key The receiver's breaker key; null when the webhook has no breaker.
	 *
	 * @return DependencyRefusalInterface|null The refusal, or null.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function breakerRefusal(?string $key): ?DependencyRefusalInterface {
		if ($key === null) {
			return null;
		}

		try {
			$this->breakers->allow(key: $key);
		} catch (DependencyRefusalInterface $open) {
			return $open;
		}

		return null;
	}//end breakerRefusal()

	/**
	 * Count one delivery outcome on the receiver's breaker (design D-2).
	 *
	 * A connection error or timeout (no status), a 5xx and a 429 are the
	 * receiver's failure; any other answer, a 4xx included, is a success.
	 *
	 * @param string|null $key        The breaker key; null counts nothing.
	 * @param int         $statusCode The response status, 0 when there was none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function countReceiverOutcome(?string $key, int $statusCode): void {
		$breaker = $this->breakers;
		if ($key === null || $breaker === null) {
			return;
		}

		if (self::isReceiverFailure(statusCode: $statusCode) === true) {
			$breaker->recordFailure(key: $key);
			return;
		}

		$breaker->recordSuccess(key: $key);
	}//end countReceiverOutcome()

	/**
	 * Count a failed request (no answer, or an error answer) on the receiver's breaker.
	 *
	 * A ConnectException is not a RequestException in Guzzle 7, but a failed delivery all the
	 * same: counted as the receiver's failure.
	 *
	 * @param string|null                        $key       The breaker key; null counts nothing.
	 * @param RequestException|ConnectException $exception The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function countReceiverFailure(?string $key, RequestException|ConnectException $exception): void {
		$this->countReceiverOutcome(key: $key, statusCode: self::failureStatus(exception: $exception));
	}//end countReceiverFailure()

	/**
	 * The status a failed request answered with: 0 for a connection error or no response.
	 *
	 * @param RequestException|ConnectException $exception The failure.
	 *
	 * @return int The response status, or 0.
	 */
	private static function failureStatus(RequestException|ConnectException $exception): int {
		if ($exception instanceof ConnectException) {
			return 0;
		}

		return (int) $exception->getResponse()?->getStatusCode();
	}//end failureStatus()

	/**
	 * Whether a status counts as the receiver's failure: no status, a 5xx or a 429.
	 *
	 * @param int $statusCode The response status, 0 when there was none.
	 *
	 * @return bool True when the receiver failed.
	 */
	private static function isReceiverFailure(int $statusCode): bool {
		return $statusCode === 0 || $statusCode >= 500 || $statusCode === 429;
	}//end isReceiverFailure()

	/**
	 * Hold a delivery back while its receiver's breaker is open (design D-6).
	 *
	 * Nothing is sent and no attempt is counted: the log row carries the
	 * attempt before this one, so the retry job, which sends attempt + 1,
	 * sends this same attempt once the cool-down has passed. The webhook's
	 * statistics are not touched.
	 *
	 * @param WebhookDeliveryAttempt         $delivery The delivery and its log row.
	 * @param DependencyRefusalInterface $refusal  The open breaker's refusal.
	 *
	 * @return bool Always false: the delivery has not happened.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function deferDelivery(WebhookDeliveryAttempt $delivery, DependencyRefusalInterface $refusal): bool {
		$log = $delivery->log;
		$log->setSuccess(false);
		$log->setAttempt(($log->getAttempt() - 1));
		$log->setErrorMessage(sprintf('Receiver not answering; delivery deferred for %d seconds', $refusal->retryAfter()));
		$log->setNextRetryAt((new DateTime())->modify('+' . $refusal->retryAfter() . ' seconds'));
		$this->logMapper->insert($log);
		$this->logDeferred(delivery: $delivery, refusal: $refusal);

		return false;
	}//end deferDelivery()

	/**
	 * Log a delivery the open receiver breaker deferred.
	 *
	 * @param WebhookDeliveryAttempt     $delivery The delivery and its log row.
	 * @param DependencyRefusalInterface $refusal  The open breaker's refusal.
	 *
	 * @return void
	 */
	private function logDeferred(WebhookDeliveryAttempt $delivery, DependencyRefusalInterface $refusal): void {
		$this->logger->warning(
			message: '[WebhookService] Webhook receiver breaker open, delivery deferred',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'webhook_id' => $delivery->webhook->getId(),
				'event' => $delivery->log->getEventClass(),
				'retry_after' => $refusal->retryAfter(),
			]
		);
	}//end logDeferred()
}//end class
