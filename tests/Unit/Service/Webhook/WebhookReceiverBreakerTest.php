<?php

/**
 * Unit tests for WebhookReceiverBreaker.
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

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Resilience\DependencyUnavailableException;
use OCA\OpenRegister\Service\Webhook\WebhookReceiverBreaker;
use OCA\OpenRegister\Service\WebhookDeliveryAttempt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The receiver breaker keys deliveries by host, refuses while open, counts outcomes and defers.
 */
#[CoversClass(WebhookReceiverBreaker::class)]
#[UsesClass(DependencyUnavailableException::class)]
#[UsesClass(WebhookDeliveryAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
final class WebhookReceiverBreakerTest extends TestCase {

	/**
	 * The breaker registry.
	 *
	 * @var DependencyBreakerInterface&MockObject
	 */
	private DependencyBreakerInterface&MockObject $breakers;

	/**
	 * The webhook log store.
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
		$this->logs = $this->createMock(WebhookLogMapperInterface::class);
	}

	/**
	 * The breaker under test.
	 *
	 * @param bool $withRegistry Whether a breaker registry is wired.
	 *
	 * @return WebhookReceiverBreaker
	 */
	private function breaker(bool $withRegistry = true): WebhookReceiverBreaker {
		$breakers = null;
		if ($withRegistry === true) {
			$breakers = $this->breakers;
		}

		return new WebhookReceiverBreaker(logs: $this->logs, logger: $this->createMock(LoggerInterface::class), breakers: $breakers);
	}

	/**
	 * A webhook pointing at a URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return Webhook
	 */
	private static function webhook(string $url): Webhook {
		$webhook = new Webhook();
		$webhook->setId(9);
		$webhook->setUrl($url);

		return $webhook;
	}

	/**
	 * The key is the receiver's host; no registry or no host means no key.
	 *
	 * @return void
	 */
	public function testTheKeyIsTheReceiversHost(): void {
		$this->assertSame('webhook:hooks.example.com', $this->breaker()->key(webhook: self::webhook('https://hooks.example.com/in')));
		$this->assertNull($this->breaker()->key(webhook: self::webhook('/relative')));
		$this->assertNull($this->breaker(withRegistry: false)->key(webhook: self::webhook('https://hooks.example.com/in')));
	}

	/**
	 * An open breaker's refusal is returned; a closed one, or no key, lets the delivery go.
	 *
	 * @return void
	 */
	public function testAnOpenBreakerRefuses(): void {
		$open = new DependencyUnavailableException(key: 'webhook:down.example.com', retryAfter: 30);
		$this->breakers->method('allow')->willReturnCallback(
			static function (string $key) use ($open): void {
				if ($key === 'webhook:down.example.com') {
					throw $open;
				}
			}
		);

		$this->assertSame($open, $this->breaker()->refusal(key: 'webhook:down.example.com'));
		$this->assertNull($this->breaker()->refusal(key: 'webhook:up.example.com'));
		$this->assertNull($this->breaker()->refusal(key: null));
	}

	/**
	 * A 5xx, a 429 or no status counts as a failure; anything else as a success.
	 *
	 * @return void
	 */
	public function testOutcomesAreCountedOnTheReceiversBreaker(): void {
		$this->breakers->expects($this->exactly(2))->method('recordFailure')->with('webhook:a');
		$this->breakers->expects($this->once())->method('recordSuccess')->with('webhook:a');

		$breaker = $this->breaker();
		$breaker->count(key: 'webhook:a', statusCode: 503);
		$breaker->count(key: 'webhook:a', statusCode: 0);
		$breaker->count(key: 'webhook:a', statusCode: 404);
		$breaker->count(key: null, statusCode: 500);

		$this->assertTrue(WebhookReceiverBreaker::isFailure(statusCode: 429));
		$this->assertFalse(WebhookReceiverBreaker::isFailure(statusCode: 428));
	}

	/**
	 * A deferred delivery is stored as not sent, one attempt back, with its next retry after the cool-down.
	 *
	 * @return void
	 */
	public function testADeferredDeliveryIsStoredForTheRetryJob(): void {
		$log = new WebhookLog();
		$log->setAttempt(3);
		$this->logs->expects($this->once())->method('insert')->with($this->identicalTo($log));

		$before   = time();
		$deferred = $this->breaker()->defer(
			delivery: new WebhookDeliveryAttempt(webhook: self::webhook('https://down.example.com/in'), log: $log),
			refusal: new DependencyUnavailableException(key: 'webhook:down.example.com', retryAfter: 60)
		);

		$this->assertFalse($deferred);
		$this->assertFalse($log->getSuccess());
		$this->assertSame(2, $log->getAttempt());
		$this->assertSame('Receiver not answering; delivery deferred for 60 seconds', $log->getErrorMessage());
		$this->assertGreaterThanOrEqual($before + 60, $log->getNextRetryAt()->getTimestamp());
	}
}
