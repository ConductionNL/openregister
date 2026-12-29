<?php

/**
 * Unit tests for WebhookRequestInterceptor
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCache;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Webhook\WebhookRequestInterceptor;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookDispatchServices;
use OCA\OpenRegister\Service\WebhookStores;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The interceptor finds the intercepting webhooks of an event type and hands each one delivery.
 */
class WebhookRequestInterceptorTest extends TestCase {

	private WebhookMapper&MockObject $webhookMapper;
	private WebhookInterceptionCache&MockObject $cache;
	private LoggerInterface&MockObject $logger;

	/**
	 * The deliveries the interceptor asked for.
	 *
	 * @var list<WebhookDelivery>
	 */
	private array $delivered = [];

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->webhookMapper = $this->createMock(WebhookMapper::class);
		$this->cache = $this->createMock(WebhookInterceptionCache::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->delivered = [];
	}//end setUp()

	/**
	 * An interceptor whose delivery records the delivery and answers with the given outcome.
	 *
	 * @param bool|RuntimeException $outcome What the delivery returns, or throws.
	 *
	 * @return WebhookRequestInterceptor
	 */
	private function interceptor(bool|RuntimeException $outcome = true): WebhookRequestInterceptor {
		return new WebhookRequestInterceptor(
			stores: new WebhookStores(
				webhookMapper: $this->webhookMapper,
				webhookLogMapper: $this->createMock(WebhookLogMapper::class),
				mappingMapper: $this->createMock(MappingMapper::class),
				mappingService: $this->createMock(MappingService::class)
			),
			dispatch: new WebhookDispatchServices(
				jobList: $this->createMock(IJobList::class),
				cloudEventFormatter: null,
				interceptionCache: $this->cache
			),
			logger: $this->logger,
			deliver: function (WebhookDelivery $delivery) use ($outcome): bool {
				$this->delivered[] = $delivery;
				if ($outcome instanceof RuntimeException) {
					throw $outcome;
				}

				return $outcome;
			}
		);
	}//end interceptor()

	/**
	 * A request with fixed parameters.
	 *
	 * @return IRequest&MockObject
	 */
	private function request(): IRequest&MockObject {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'Hello']);
		$request->method('getMethod')->willReturn('POST');
		$request->method('getPathInfo')->willReturn('/api/objects/1/2');

		return $request;
	}//end request()

	/**
	 * A webhook with the given configuration and owner.
	 *
	 * @param array<string, mixed> $config The configuration.
	 * @param string|null          $owner  The owner, or null for an administrator's webhook.
	 *
	 * @return Webhook
	 */
	private function webhook(array $config, ?string $owner = null): Webhook {
		$webhook = new Webhook();
		$webhook->setId(7);
		$webhook->setName('Intercepting hook');
		$webhook->setUrl('https://example.com/hook');
		$webhook->setEnabled(true);
		$webhook->setConfiguration(json_encode($config));
		$webhook->setOwner($owner);

		return $webhook;
	}//end webhook()

	/**
	 * A cached "no interception webhooks" answer skips the webhook table entirely.
	 *
	 * @return void
	 */
	public function testCachedFalseReturnsTheRequestWithoutLookingUpWebhooks(): void {
		$this->cache->method('get')->willReturn(false);
		$this->webhookMapper->expects($this->never())->method('findEnabled');

		$result = $this->interceptor()->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame(['title' => 'Hello'], $result);
		$this->assertSame([], $this->delivered);
	}//end testCachedFalseReturnsTheRequestWithoutLookingUpWebhooks()

	/**
	 * An intercepting webhook gets one delivery, capped at the interception timeout, carrying the request.
	 *
	 * @return void
	 */
	public function testInterceptingWebhookGetsOneCappedDeliveryOfTheRequest(): void {
		$hook = $this->webhook(config: ['interceptRequests' => true]);
		$this->cache->method('get')->willReturn(true);
		$this->webhookMapper->method('findEnabled')->willReturn([$hook]);

		$result = $this->interceptor()->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame(['title' => 'Hello'], $result);
		$this->assertCount(1, $this->delivered);
		$delivery = $this->delivered[0];
		$this->assertSame($hook, $delivery->webhook);
		$this->assertSame(2, $delivery->timeoutCapSeconds);
		$this->assertSame('object.creating', $delivery->event->name);
		$this->assertSame('request', $delivery->event->payload['objectType']);
		$this->assertSame(['title' => 'Hello'], $delivery->event->payload['cloudEvent']['body']);
	}//end testInterceptingWebhookGetsOneCappedDeliveryOfTheRequest()

	/**
	 * A webhook that does not opt in, and an owned webhook, are never delivered to.
	 *
	 * @return void
	 */
	public function testNonInterceptingAndOwnedWebhooksAreSkipped(): void {
		$this->cache->method('get')->willReturn(true);
		$this->webhookMapper->method('findEnabled')->willReturn([
			$this->webhook(config: []),
			$this->webhook(config: ['interceptRequests' => true], owner: 'alice'),
		]);

		$this->interceptor()->interceptRequest(request: $this->request(), eventType: 'object.creating');

		$this->assertSame([], $this->delivered);
	}//end testNonInterceptingAndOwnedWebhooksAreSkipped()

	/**
	 * A failing delivery is logged and the next webhook still gets its delivery.
	 *
	 * @return void
	 */
	public function testFailingDeliveryIsLoggedAndTheOthersContinue(): void {
		$this->cache->method('get')->willReturn(true);
		$this->webhookMapper->method('findEnabled')->willReturn([
			$this->webhook(config: ['interceptRequests' => true]),
			$this->webhook(config: ['interceptRequests' => true]),
		]);
		$this->logger->expects($this->exactly(2))->method('error');

		$result = $this->interceptor(outcome: new RuntimeException('down'))->interceptRequest(
			request: $this->request(),
			eventType: 'object.creating'
		);

		$this->assertCount(2, $this->delivered);
		$this->assertSame(['title' => 'Hello'], $result);
	}//end testFailingDeliveryIsLoggedAndTheOthersContinue()

	/**
	 * On a cache miss the flag is computed from the tenant-agnostic scan and stored.
	 *
	 * @return void
	 */
	public function testCacheMissComputesAndStoresTheFlag(): void {
		$this->cache->method('get')->willReturn(null);
		$this->webhookMapper->method('findEnabledForInterceptionScan')->willReturn([]);
		$this->cache->expects($this->once())->method('set')->with('object.updating', false);
		$this->webhookMapper->expects($this->never())->method('findEnabled');

		$this->interceptor()->interceptRequest(request: $this->request(), eventType: 'object.updating');

		$this->assertSame([], $this->delivered);
	}//end testCacheMissComputesAndStoresTheFlag()
}//end class
