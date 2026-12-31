<?php

/**
 * Unit tests for WebhookAttemptRunner.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Resilience\DependencyUnavailableException;
use OCA\OpenRegister\Service\Webhook\WebhookAttemptRunner;
use OCA\OpenRegister\Service\Webhook\WebhookReceiverBreaker;
use OCA\OpenRegister\Service\WebhookDeliveryAttempt;
use OCA\OpenRegister\Service\WebhookDeliveryRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The runner defers while the receiver's breaker is open, otherwise sends, counts and records.
 */
#[CoversClass(WebhookAttemptRunner::class)]
#[UsesClass(WebhookReceiverBreaker::class)]
#[UsesClass(WebhookDeliveryRecorder::class)]
#[UsesClass(WebhookDeliveryAttempt::class)]
#[UsesClass(DependencyUnavailableException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
final class WebhookAttemptRunnerTest extends TestCase {

	/**
	 * The breaker registry.
	 *
	 * @var DependencyBreakerInterface&MockObject
	 */
	private DependencyBreakerInterface&MockObject $breakers;

	/**
	 * The webhook store, which takes the statistics.
	 *
	 * @var WebhookMapperInterface&MockObject
	 */
	private WebhookMapperInterface&MockObject $webhooks;

	/**
	 * The log store, which takes the log entry.
	 *
	 * @var WebhookLogMapperInterface&MockObject
	 */
	private WebhookLogMapperInterface&MockObject $logs;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->breakers = $this->createMock(DependencyBreakerInterface::class);
		$this->breakers->method('webhookKey')->willReturnCallback(static fn (string $host): string => 'webhook:'.$host);
		$this->webhooks = $this->createMock(WebhookMapperInterface::class);
		$this->logs     = $this->createMock(WebhookLogMapperInterface::class);
	}

	/**
	 * The runner under test, counting a failure with a response as its status and without one as 0.
	 *
	 * @return WebhookAttemptRunner
	 */
	private function runner(): WebhookAttemptRunner {
		$logger = new NullLogger();
		return new WebhookAttemptRunner(
			recorder: new WebhookDeliveryRecorder($logger, $this->webhooks, $this->logs, static fn (string $body, string $url): string => $body),
			breaker: new WebhookReceiverBreaker(logs: $this->logs, logger: $logger, breakers: $this->breakers),
			failureStatus: static fn (RequestException|ConnectException $e): int => (int) ($e instanceof RequestException ? $e->getResponse()?->getStatusCode() : 0)
		);
	}

	/**
	 * An attempt at a webhook on `hooks.example.com` with a fresh log entry.
	 *
	 * @return WebhookDeliveryAttempt
	 */
	private static function deliveryAttempt(): WebhookDeliveryAttempt {
		$webhook = new Webhook();
		$webhook->setId(4);
		$webhook->setUrl('https://hooks.example.com/in');
		$webhook->setRetryPolicy('fixed');
		$webhook->setMaxRetries(0);
		$log = new WebhookLog();
		$log->setAttempt(1);

		return new WebhookDeliveryAttempt(webhook: $webhook, log: $log);
	}

	/**
	 * An open breaker defers the attempt and never calls the send callback.
	 *
	 * @return void
	 */
	public function testAnOpenBreakerDefersWithoutSending(): void {
		$this->breakers->method('allow')->willThrowException(new DependencyUnavailableException(key: 'webhook:hooks.example.com', retryAfter: 30));
		$this->logs->expects($this->once())->method('insert');
		$sent = false;

		$result = $this->runner()->run(
			attempt: self::deliveryAttempt(),
			send: static function () use (&$sent): array {
				$sent = true;
				return ['status_code' => 200, 'body' => ''];
			}
		);

		$this->assertFalse($result);
		$this->assertFalse($sent, 'nothing goes out while the receiver is down');
	}

	/**
	 * An accepted response is counted as a success and recorded as delivered.
	 *
	 * @return void
	 */
	public function testAnAcceptedResponseIsCountedAndRecorded(): void {
		$this->breakers->expects($this->once())->method('recordSuccess')->with('webhook:hooks.example.com');
		$this->breakers->expects($this->never())->method('recordFailure');
		$attempt = self::deliveryAttempt();

		$result = $this->runner()->run(attempt: $attempt, send: static fn (): array => ['status_code' => 200, 'body' => 'ok']);

		$this->assertTrue($result);
		$this->assertTrue($attempt->log->getSuccess());
	}

	/**
	 * A failed request counts the status the failure callback names and is recorded as failed.
	 *
	 * @return void
	 */
	public function testAFailedRequestCountsTheCallbacksStatus(): void {
		$this->breakers->expects($this->once())->method('recordFailure')->with('webhook:hooks.example.com');
		$attempt = self::deliveryAttempt();
		$request = new GuzzleRequest('POST', 'https://hooks.example.com/in');

		$result = $this->runner()->run(
			attempt: $attempt,
			send: static fn (): array => throw new RequestException('bad gateway', $request, new GuzzleResponse(502))
		);

		$this->assertFalse($result);
		$this->assertFalse($attempt->log->getSuccess());
	}

	/**
	 * A connection error counts as the receiver's failure too.
	 *
	 * @return void
	 */
	public function testAConnectionErrorCountsAsAFailure(): void {
		$this->breakers->expects($this->once())->method('recordFailure')->with('webhook:hooks.example.com');
		$request = new GuzzleRequest('POST', 'https://hooks.example.com/in');

		$result = $this->runner()->run(
			attempt: self::deliveryAttempt(),
			send: static fn (): array => throw new ConnectException('refused', $request)
		);

		$this->assertFalse($result);
	}

	/**
	 * Any other exception is recorded as failed and is not counted on the breaker.
	 *
	 * @return void
	 */
	public function testAnUnexpectedExceptionIsRecordedWithoutCounting(): void {
		$this->breakers->expects($this->never())->method('recordFailure');
		$this->breakers->expects($this->never())->method('recordSuccess');
		$attempt = self::deliveryAttempt();

		$result = $this->runner()->run(attempt: $attempt, send: static fn (): array => throw new RuntimeException('boom'));

		$this->assertFalse($result);
		$this->assertFalse($attempt->log->getSuccess());
	}
}
