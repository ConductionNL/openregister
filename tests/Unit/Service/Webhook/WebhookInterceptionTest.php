<?php

/**
 * Unit tests for WebhookInterception.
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
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCA\OpenRegister\Service\Webhook\WebhookInterception;
use OCA\OpenRegister\Service\Webhook\WebhookInterceptionMatcher;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The interception finds its webhooks, delivers the request to each with the hard timeout cap,
 * and keeps going past a failing one.
 */
#[CoversClass(WebhookInterception::class)]
#[UsesClass(WebhookDelivery::class)]
#[UsesClass(WebhookEvent::class)]
#[UsesClass(WebhookInterceptionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookInterceptionTest extends TestCase {

	/**
	 * The webhook store.
	 *
	 * @var WebhookMapperInterface&MockObject
	 */
	private WebhookMapperInterface&MockObject $webhooks;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Deliveries the interception asked for.
	 *
	 * @var list<WebhookDelivery>
	 */
	private array $delivered = [];

	/**
	 * Fresh doubles and an empty delivery record.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->webhooks  = $this->createMock(WebhookMapperInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->delivered = [];
	}

	/**
	 * The interception under test, delivering through a recorder.
	 *
	 * @param bool                                   $succeeds Whether a delivery succeeds; false throws instead.
	 * @param WebhookInterceptionCacheInterface|null $cache    The cache, if any.
	 *
	 * @return WebhookInterception
	 */
	private function interception(bool $succeeds = true, ?WebhookInterceptionCacheInterface $cache = null): WebhookInterception {
		return new WebhookInterception(
			matcher: new WebhookInterceptionMatcher(webhookMapper: $this->webhooks, interceptionCache: $cache),
			deliver: function (WebhookDelivery $delivery) use ($succeeds): bool {
				$this->delivered[] = $delivery;
				if ($succeeds === false) {
					throw new RuntimeException('receiver down');
				}

				return true;
			},
			logger: $this->logger
		);
	}

	/**
	 * A POST request with one parameter.
	 *
	 * @return IRequest&MockObject
	 */
	private function request(): IRequest&MockObject {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'x']);
		$request->method('getMethod')->willReturn('POST');
		$request->method('getPathInfo')->willReturn('/api/objects/1/2');

		return $request;
	}

	/**
	 * An enabled webhook.
	 *
	 * @param int         $id     The id.
	 * @param array       $config The configuration.
	 * @param string|null $owner  The owner, for an owned webhook.
	 *
	 * @return Webhook
	 */
	private static function webhook(int $id, array $config = ['interceptRequests' => true], ?string $owner = null): Webhook {
		$webhook = new Webhook();
		$webhook->setId($id);
		$webhook->setName('hook '.$id);
		$webhook->setUrl('https://example.com/hook');
		$webhook->setEnabled(true);
		$webhook->setConfiguration(json_encode($config));
		if ($owner !== null) {
			$webhook->setOwner($owner);
		}

		return $webhook;
	}

	/**
	 * A cached "no interception webhooks" answer returns the request without a lookup.
	 *
	 * @return void
	 */
	public function testACachedNoSkipsTheLookupAndDeliversNothing(): void {
		$cache = $this->createMock(WebhookInterceptionCacheInterface::class);
		$cache->method('get')->willReturn(false);
		$this->webhooks->expects($this->never())->method('findEnabled');

		$result = $this->interception(cache: $cache)->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame(['title' => 'x'], $result);
		$this->assertSame([], $this->delivered);
	}

	/**
	 * Only the intercepting webhook is delivered, as a request CloudEvent with the 2-second cap.
	 *
	 * @return void
	 */
	public function testAnInterceptingWebhookGetsTheRequestWithTheTwoSecondCap(): void {
		$hook = self::webhook(id: 1);
		$this->webhooks->method('findEnabledForInterceptionScan')->willReturn([$hook]);
		$this->webhooks->method('findEnabled')->willReturn([$hook, self::webhook(id: 2, config: [])]);

		$result = $this->interception()->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame(['title' => 'x'], $result);
		$this->assertCount(1, $this->delivered);
		$delivery = $this->delivered[0];
		$this->assertSame($hook, $delivery->webhook);
		$this->assertSame(2, $delivery->timeoutCapSeconds);
		$this->assertSame('object.creating', $delivery->event->name);
		$this->assertSame('request', $delivery->event->payload['objectType']);
		$this->assertSame('POST', $delivery->event->payload['cloudEvent']['method']);
		$this->assertSame(['title' => 'x'], $delivery->event->payload['cloudEvent']['body']);
	}

	/**
	 * An owned webhook never intercepts, even when it opts in.
	 *
	 * @return void
	 */
	public function testAnOwnedWebhookNeverIntercepts(): void {
		$owned = self::webhook(id: 3, owner: 'alice');
		$this->webhooks->method('findEnabledForInterceptionScan')->willReturn([$owned]);
		$this->webhooks->expects($this->never())->method('findEnabled');

		$this->interception()->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame([], $this->delivered);
	}

	/**
	 * A failing delivery is logged and the next webhook still runs.
	 *
	 * @return void
	 */
	public function testAFailingDeliveryIsLoggedAndTheNextWebhookStillRuns(): void {
		$hooks = [self::webhook(id: 1), self::webhook(id: 2)];
		$this->webhooks->method('findEnabledForInterceptionScan')->willReturn($hooks);
		$this->webhooks->method('findEnabled')->willReturn($hooks);
		$this->logger->expects($this->exactly(2))->method('error')->with(
			'[WebhookService] Failed to deliver webhook during request interception',
			$this->callback(fn (array $context): bool => $context['error'] === 'receiver down')
		);

		$result = $this->interception(succeeds: false)->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame(['title' => 'x'], $result);
		$this->assertCount(2, $this->delivered);
	}

	/**
	 * On a cache miss, the scan's answer is stored for the event type.
	 *
	 * @return void
	 */
	public function testTheScanAnswerIsCached(): void {
		$cache = $this->createMock(WebhookInterceptionCacheInterface::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())->method('set')->with('object.updating', false);
		$this->webhooks->method('findEnabledForInterceptionScan')->willReturn([self::webhook(id: 4, config: [])]);

		$this->interception(cache: $cache)->interceptRequest(request: $this->request(), eventType: 'object.updating');

		$this->assertSame([], $this->delivered);
	}
}
