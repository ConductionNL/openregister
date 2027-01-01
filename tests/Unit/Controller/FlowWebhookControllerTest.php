<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowWebhookController;
use OCA\OpenRegister\Controller\Support\RawRequestBody;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancerInterface;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCA\OpenRegister\Service\Flow\IncomingRequestParts;
use OCA\OpenRegister\Service\Flow\WebhookCall;
use OCA\OpenRegister\Service\Flow\WebhookProfileVerifier;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http;
use OCP\ICache;
use OCA\OpenRegister\Kernel\Contracts\IdempotentAnswerStoreInterface;
use OCP\ICacheFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The public address of an incoming-webhook trigger: a signed call queues one
 * run; every refusal answers the same 404 and queues nothing.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
 */
#[CoversClass(\OCA\OpenRegister\Controller\FlowWebhookController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowWebhookAdmission::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowWebhookQueueing::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowWebhookAnswers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookCallReaders::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookDeliveryStores::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookRunning::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookTargets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowWebhookCall::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookDelivery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FlowWebhookLiveTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowCredentialIdentity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionContributions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionOperators::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookChallenge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\RegisterFlowExpressionOperatorsEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\WebhookCall::class)]
class FlowWebhookControllerTest extends TestCase {

	private const TOKEN = 'abababababababababababababababab';

	private const SECRET = 'the-trigger-secret';

	private const BODY = '{"order": "A-1042", "status": "paid"}';

	/**
	 * Request headers.
	 *
	 * @var array<string, string>
	 */
	private array $headers = [];

	/**
	 * In-memory distributed cache.
	 *
	 * @var array<string, mixed>
	 */
	private array $cache = [];

	/**
	 * @var FlowRunServiceInterface&MockObject
	 */
	private FlowRunServiceInterface&MockObject $runs;

	/**
	 * Whether the flow is enabled.
	 *
	 * @var boolean
	 */
	private bool $enabled = true;

	/**
	 * Extra config on the trigger node (its authentication declaration).
	 *
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * The trigger's stored secret.
	 *
	 * @var string
	 */
	private string $secret = self::SECRET;

	/**
	 * Whether the trigger's flow has been deleted since the address was issued.
	 *
	 * @var bool
	 */
	private bool $flowGone = false;

	/**
	 * The token the flow's trigger node now carries; null for the issued one.
	 *
	 * @var string|null
	 */
	private ?string $nodeToken = null;

	/**
	 * The flow's nodes when a test replaces them; null for the one trigger node.
	 *
	 * @var array<int, mixed>|null
	 */
	private ?array $nodes = null;

	/**
	 * @var FlowRunAdvancerInterface&MockObject
	 */
	private FlowRunAdvancerInterface&MockObject $advancer;

	/**
	 * The durable delivery store, or null to use only the cache.
	 *
	 * @var IdempotentAnswerStoreInterface|null
	 */
	private ?IdempotentAnswerStoreInterface $deliveries = null;

	/**
	 * Whether a distributed cache is configured.
	 *
	 * @var bool
	 */
	private bool $distributed = false;

	/**
	 * The profile verifier, or null when none is wired.
	 *
	 * @var WebhookProfileVerifier|null
	 */
	private ?WebhookProfileVerifier $verifier = null;

	/**
	 * The call's query parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $query = ['expand' => 'owner'];

	protected function setUp(): void {
		parent::setUp();
		$this->headers = [];
		$this->cache = [];
		$this->enabled = true;
		$this->config = [];
		$this->secret = self::SECRET;
		$this->runs = $this->createMock(FlowRunServiceInterface::class);
		$this->advancer = $this->createMock(FlowRunAdvancerInterface::class);
		$this->deliveries = null;
		$this->distributed = false;
		$this->nodes = null;
		$this->verifier = null;
		$this->query = ['expand' => 'owner'];
	}//end setUp()

	/**
	 * The controller over one trigger on flow-1, receiving a body.
	 *
	 * @param string $body The raw body.
	 *
	 * @return FlowWebhookController
	 */
	private function controller(string $body=self::BODY): FlowWebhookController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($this->headers[$name] ?? ''));
		$raw = $this->createMock(RawRequestBody::class);
		$raw->method('read')->willReturnCallback(static fn (int $max): string => substr($body, 0, $max));
		$secrets = $this->createMock(FlowWebhookSecrets::class);
		$secrets->method('find')->willReturnCallback(
			fn (string $token): ?array => ($token === self::TOKEN ? ['flow' => 'flow-1', 'node' => 'hook', 'secret' => $this->secret] : null)
		);
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findByUuid')->willReturnCallback(
			function (string $uuid): Flow {
				if ($this->flowGone === true) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('deleted');
				}

				$flow = new Flow();
				$flow->setUuid($uuid);
				$flow->setEnabled($this->enabled);
				$flow->setOwner('admin');
				$flow->setApp('integriq');
				$flow->setNodes($this->nodes ?? [['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => (['runAs' => 'betalingen', 'token' => ($this->nodeToken ?? self::TOKEN)] + $this->config)]]);
				return $flow;
			}
		);
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->cache[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl=0): bool {
				$this->cache[$key] = $value;
				return true;
			}
		);
		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($cache);
		$caches->method('isAvailable')->willReturnCallback(fn (): bool => $this->distributed);

		$parts = $this->createMock(IncomingRequestParts::class);
		$parts->method('httpMethod')->willReturn('POST');
		$parts->method('query')->willReturnCallback(fn (): array => $this->query);
		$parts->method('headers')->willReturnCallback(
			fn (): array => (array_change_key_case($this->headers, CASE_LOWER) + ['content-type' => 'application/json'])
		);

		return new FlowWebhookController(
			'openregister',
			$request,
			new \OCA\OpenRegister\Controller\Support\FlowWebhookControllerServices(
				call: new \OCA\OpenRegister\Controller\Support\FlowWebhookCallReaders(body: $raw, parts: $parts),
				deliveries: new \OCA\OpenRegister\Controller\Support\FlowWebhookDeliveryStores(caches: $caches, durable: $this->deliveries),
				targets: new \OCA\OpenRegister\Controller\Support\FlowWebhookTargets(secrets: $secrets, flows: $flows, verifier: $this->verifier),
				running: new \OCA\OpenRegister\Controller\Support\FlowWebhookRunning(runs: $this->runs, logger: new NullLogger(), advancer: $this->advancer)
			)
		);
	}//end controller()

	/**
	 * Sign a body as the caller does.
	 *
	 * @param string $body   The body.
	 * @param string $secret The secret.
	 *
	 * @return void
	 */
	private function sign(string $body=self::BODY, string $secret=self::SECRET): void {
		$this->headers['X-OpenRegister-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
	}//end sign()

	/**
	 * A queued run.
	 *
	 * @param string $uuid Its id.
	 *
	 * @return FlowRun
	 */
	private static function queued(string $uuid): FlowRun {
		$run = new FlowRun();
		$run->setUuid($uuid);

		return $run;
	}//end queued()

	public function testASignedCallQueuesOneRunWithTheBodyAsInput(): void {
		$this->sign();
		$this->runs->expects($this->once())->method('queueRun')->with(
			'flow-1',
			$this->callback(static fn (FlowRunQueueOptions $o): bool => $o->trigger === 'webhook' && $o->context['payload'] === ['order' => 'A-1042', 'status' => 'paid'])
		)->willReturn(self::queued(uuid: 'R1'));

		$response = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertSame(['runId' => 'R1'], $response->getData());
	}//end testASignedCallQueuesOneRunWithTheBodyAsInput()

	public function testAWrongSignatureIsTheSameNotFoundAsAnUnknownAddress(): void {
		$this->sign(secret: 'another-secret');
		$this->runs->expects($this->never())->method('queueRun');

		$wrong = $this->controller()->receive(token: self::TOKEN);
		$unknown = $this->controller()->receive(token: str_repeat('cd', 16));

		$this->assertSame(Http::STATUS_NOT_FOUND, $wrong->getStatus());
		$this->assertSame([$wrong->getStatus(), $wrong->getData()], [$unknown->getStatus(), $unknown->getData()]);
	}//end testAWrongSignatureIsTheSameNotFoundAsAnUnknownAddress()

	public function testAMissingSignatureIsRefused(): void {
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAMissingSignatureIsRefused()

	public function testADisabledFlowRefusesACorrectlySignedCall(): void {
		$this->enabled = false;
		$this->sign();
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testADisabledFlowRefusesACorrectlySignedCall()

	public function testAFlowDeletedSinceTheAddressWasIssuedIsNotFound(): void {
		$this->flowGone = true;
		$this->sign();
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAFlowDeletedSinceTheAddressWasIssuedIsNotFound()

	public function testATriggerWhoseTokenChangedNoLongerAnswersTheOldAddress(): void {
		$this->nodeToken = str_repeat('ef', 16);
		$this->sign();
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testATriggerWhoseTokenChangedNoLongerAnswersTheOldAddress()

	public function testARepeatedDeliveryReturnsTheFirstRun(): void {
		$this->sign();
		$this->headers['X-Delivery-Id'] = '7f3a';
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));

		$first = $this->controller()->receive(token: self::TOKEN);
		$retry = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(['runId' => 'R1'], $first->getData());
		$this->assertSame(Http::STATUS_ACCEPTED, $retry->getStatus());
		$this->assertSame(['runId' => 'R1'], $retry->getData());
	}//end testARepeatedDeliveryReturnsTheFirstRun()

	public function testARepeatedDeliveryIsRememberedWithoutADistributedCache(): void {
		// A plain install has no distributed cache: the null cache forgets every id, so the
		// durable store must answer the repeat, or each retry silently queues a new run.
		$this->deliveries = new class implements IdempotentAnswerStoreInterface {
			/** @var array<string, array{binding: string, answer: array<mixed>}> */
			public array $kept = [];

			public function bindingFor(string $subject, array $payload): string {
				return $subject;
			}

			public function tryReserve(string $scope, string $key): bool {
				return true;
			}

			public function release(string $scope, string $key): void {
			}

			public function remembered(string $scope, string $key, string $binding): array {
				$entry = ($this->kept[$scope . '/' . $key] ?? null);
				if ($entry === null) {
					return ['state' => self::NONE, 'answer' => null];
				}

				return ['state' => self::REMEMBERED, 'answer' => $entry['answer']];
			}

			public function remember(string $scope, string $key, string $binding, array $answer): void {
				$this->kept[$scope . '/' . $key] = ['binding' => $binding, 'answer' => $answer];
			}
		};
		$this->sign();
		$this->headers['X-Delivery-Id'] = '7f3a';
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));

		$first = $this->controller()->receive(token: self::TOKEN);
		$retry = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(['runId' => 'R1'], $first->getData());
		$this->assertSame(['runId' => 'R1'], $retry->getData());
		$this->assertSame([], $this->cache, 'the null cache is not where the id lives');
		$this->assertCount(1, $this->deliveries->kept);
	}//end testARepeatedDeliveryIsRememberedWithoutADistributedCache()

	public function testADurableStoreThatFailsToRememberStillAnswersTheRun(): void {
		// Remembering the delivery id is bookkeeping: when the durable store fails, the call that
		// queued the run still answers it, and a repeat starts a new run instead of failing.
		$this->deliveries = new class implements IdempotentAnswerStoreInterface {
			public int $attempts = 0;

			public function bindingFor(string $subject, array $payload): string {
				return $subject;
			}

			public function tryReserve(string $scope, string $key): bool {
				return true;
			}

			public function release(string $scope, string $key): void {
			}

			public function remembered(string $scope, string $key, string $binding): array {
				return ['state' => self::NONE, 'answer' => null];
			}

			public function remember(string $scope, string $key, string $binding, array $answer): void {
				$this->attempts++;
				throw new \RuntimeException('database gone');
			}
		};
		$this->sign();
		$this->headers['X-Delivery-Id'] = '7f3a';
		$this->runs->expects($this->exactly(2))->method('queueRun')->willReturnOnConsecutiveCalls(self::queued(uuid: 'R1'), self::queued(uuid: 'R2'));

		$first = $this->controller()->receive(token: self::TOKEN);
		$retry = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(Http::STATUS_ACCEPTED, $first->getStatus());
		$this->assertSame(['runId' => 'R1'], $first->getData());
		$this->assertSame(['runId' => 'R2'], $retry->getData());
		$this->assertSame(2, $this->deliveries->attempts);
		$this->assertSame([], $this->cache, 'a failed durable write does not fall back to the null cache');
	}//end testADurableStoreThatFailsToRememberStillAnswersTheRun()

	public function testABodyOverOneMegabyteIsRefused(): void {
		$body = '"' . str_repeat('x', FlowWebhookController::MAX_BODY) . '"';
		$this->sign(body: $body);
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, $this->controller(body: $body)->receive(token: self::TOKEN)->getStatus());
	}//end testABodyOverOneMegabyteIsRefused()

	public function testASignedBodyThatIsNotJsonIsRefused(): void {
		$this->sign(body: 'not json');
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller(body: 'not json')->receive(token: self::TOKEN)->getStatus());
	}//end testASignedBodyThatIsNotJsonIsRefused()

	public function testARefusedRunAnswersNotFound(): void {
		$this->sign();
		$this->runs->method('queueRun')->willThrowException(new RuntimeException('no acting identity'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testARefusedRunAnswersNotFound()
	public function testTheCallIsBoundUnderRequestWithPathQueryHeadersAndDecodedBody(): void {
		$this->sign();
		$this->headers['X-Delivery-Id'] = 'd-1';
		$seen = null;
		$this->runs->expects($this->once())->method('queueRun')->willReturnCallback(
			static function (string $flow, FlowRunQueueOptions $o) use (&$seen): FlowRun {
				$seen = $o->context;
				return self::queued(uuid: 'R1');
			}
		);

		$this->controller()->receive(token: self::TOKEN, path: 'orders/A-1042/');

		$this->assertSame(
			[
				'method' => 'POST',
				'path' => 'orders/A-1042',
				'segments' => ['orders', 'A-1042'],
				'query' => ['expand' => 'owner'],
				'headers' => ['content-type' => 'application/json', 'x-delivery-id' => 'd-1'],
				'body' => ['order' => 'A-1042', 'status' => 'paid'],
			],
			$seen['request']
		);
		$this->assertArrayNotHasKey('x-openregister-signature', $seen['request']['headers'], 'The signature is a credential and stays out of the stored run.');
	}//end testTheCallIsBoundUnderRequestWithPathQueryHeadersAndDecodedBody()

	/**
	 * A call without the declared shared secret answers 401 and queues no run.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-an-unauthenticated-call-is-rejected-before-a-run-exists
	 */
	public function testASharedSecretTriggerRefusesACallWithoutItWith401AndQueuesNothing(): void {
		$this->config = ['authentication' => 'secret'];
		$this->sign();
		$this->runs->expects($this->never())->method('queueRun');

		$response = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testASharedSecretTriggerRefusesACallWithoutItWith401AndQueuesNothing()

	public function testASharedSecretTriggerRefusesAWrongSecret(): void {
		$this->config = ['authentication' => 'secret'];
		$this->headers['X-OpenRegister-Secret'] = 'guessed';
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testASharedSecretTriggerRefusesAWrongSecret()

	public function testASharedSecretTriggerAcceptsTheSecret(): void {
		$this->config = ['authentication' => 'secret'];
		$this->headers['X-OpenRegister-Secret'] = self::SECRET;
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testASharedSecretTriggerAcceptsTheSecret()

	public function testASharedSecretTriggerWithoutAStoredSecretRejectsRatherThanOpens(): void {
		$this->config = ['authentication' => 'secret'];
		$this->secret = '';
		$this->headers['X-OpenRegister-Secret'] = '';
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testASharedSecretTriggerWithoutAStoredSecretRejectsRatherThanOpens()

	public function testAnUnknownMethodRejectsEvenASignedCall(): void {
		$this->config = ['authentication' => 'basic'];
		$this->sign();
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAnUnknownMethodRejectsEvenASignedCall()

	/**
	 * Only a deliberate none accepts an unsigned call.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-open-access-is-explicit
	 */
	public function testNoneDeclaredAcceptsAnUnsignedCall(): void {
		$this->config = ['authentication' => 'none'];
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testNoneDeclaredAcceptsAnUnsignedCall()

	/**
	 * A trigger saved without an authentication method is held to the signature, not opened as none.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-open-access-is-explicit
	 */
	public function testAnEmptyDeclarationIsTheSignatureNotNone(): void {
		$this->config = ['authentication' => ''];
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAnEmptyDeclarationIsTheSignatureNotNone()

	/**
	 * The run as the inline advance leaves it.
	 *
	 * @param string                    $status Its status.
	 * @param list<array<string, mixed>> $jsons  The items' json.
	 *
	 * @return FlowRun
	 */
	private static function ended(string $status, array $jsons=[]): FlowRun {
		$run = self::queued(uuid: 'R1');
		$run->setStatus($status);
		$run->setItems(array_map(static fn (array $json): array => ['json' => $json], $jsons));
		$run->setContext([]);

		return $run;
	}//end ended()

	/**
	 * The declared response carries the looked-up object, status and headers.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-a-caller-receives-the-looked-up-object
	 */
	public function testADeclaredResponseAnswersWithTheLookedUpObject(): void {
		$this->config = ['response' => ['status' => 200, 'headers' => ['X-Order' => 'A-1042'], 'body' => ['var' => 'json']]];
		$this->sign();
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->expects($this->once())->method('advance')->willReturn(
			self::ended(status: FlowRun::STATUS_COMPLETED, jsons: [['order' => 'A-1042', 'amount' => 125]])
		);

		$response = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['order' => 'A-1042', 'amount' => 125], $response->getData());
		$this->assertSame('A-1042', $response->getHeaders()['X-Order']);
	}//end testADeclaredResponseAnswersWithTheLookedUpObject()

	public function testWithoutABodyExpressionTheFirstItemIsTheBody(): void {
		$this->config = ['response' => ['status' => 201]];
		$this->sign();
		$this->runs->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->method('advance')->willReturn(self::ended(status: FlowRun::STATUS_COMPLETED, jsons: [['id' => 7], ['id' => 8]]));

		$response = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['id' => 7], $response->getData());
	}//end testWithoutABodyExpressionTheFirstItemIsTheBody()

	/**
	 * A run that fails answers 500 with its run id and an error, not an empty success.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-a-failing-flow-answers-honestly
	 */
	public function testAFailedRunAnswersAnErrorStatusNotAnEmptySuccess(): void {
		$this->config = ['response' => ['status' => 200]];
		$this->sign();
		$this->runs->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->method('advance')->willReturn(self::ended(status: FlowRun::STATUS_FAILED));

		$response = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame('R1', $response->getData()['runId']);
		$this->assertNotEmpty($response->getData()['error']);
	}//end testAFailedRunAnswersAnErrorStatusNotAnEmptySuccess()

	/**
	 * A run that throws mid-walk answers 500.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-a-failing-flow-answers-honestly
	 */
	public function testARunThatThrowsAnswersAnErrorStatus(): void {
		$this->config = ['response' => ['status' => 200]];
		$this->sign();
		$this->runs->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->method('advance')->willThrowException(new RuntimeException('node failed'));

		$this->assertSame(500, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testARunThatThrowsAnswersAnErrorStatus()

	public function testWithoutADeclaredResponseTheCallIsOnlyQueued(): void {
		$this->sign();
		$this->runs->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->expects($this->never())->method('advance');

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testWithoutADeclaredResponseTheCallIsOnlyQueued()

	public function testARunThatReachesItsEndNodeAnswersTheDeclaredResponse(): void {
		$this->config = ['response' => ['status' => 201]];
		$this->sign();
		$this->runs->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->method('advance')->willReturn(self::ended(status: FlowRun::STATUS_STOPPED, jsons: [['id' => 7]]));

		$response = $this->controller()->receive(token: self::TOKEN);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['id' => 7], $response->getData());
	}//end testARunThatReachesItsEndNodeAnswersTheDeclaredResponse()

	public function testASuspendedRunAnswersAnErrorStatus(): void {
		$this->config = ['response' => ['status' => 200]];
		$this->sign();
		$this->runs->method('queueRun')->willReturn(self::queued(uuid: 'R1'));
		$this->advancer->method('advance')->willReturn(self::ended(status: FlowRun::STATUS_SUSPENDED));

		$this->assertSame(500, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testASuspendedRunAnswersAnErrorStatus()

	public function testOnlyTheWebhookTriggerNodeWithTheAddressIdAndTokenIsLive(): void {
		$config = ['runAs' => 'betalingen', 'token' => self::TOKEN];
		$this->sign();
		$this->runs->expects($this->never())->method('queueRun');

		$this->nodes = [['id' => 'hook', 'type' => 'openregister.action', 'config' => $config]];
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus(), 'another node type');
		$this->nodes = [['id' => 'other', 'type' => 'openregister.trigger-webhook', 'config' => $config]];
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus(), 'another node id');
	}//end testOnlyTheWebhookTriggerNodeWithTheAddressIdAndTokenIsLive()

	public function testANodeThatIsNotAnArrayIsSkipped(): void {
		$this->nodes = ['broken', ['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => ['runAs' => 'betalingen', 'token' => self::TOKEN]]];
		$this->sign();
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testANodeThatIsNotAnArrayIsSkipped()

	public function testASignatureTriggerWithoutAStoredSecretRejectsEvenAMatchingSignature(): void {
		$this->secret = '';
		$this->sign(secret: '');
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testASignatureTriggerWithoutAStoredSecretRejectsEvenAMatchingSignature()

	public function testAProfileTriggerAdmitsWhatTheVerifierAdmitsAsTheRunAsIdentity(): void {
		$this->config = ['authentication' => 'profile', 'verification' => ['credentialRef' => 'cred-1', 'header' => 'X-Sig']];
		$this->headers = ['X-Sig' => 'abc'];
		$verifier = $this->createMock(WebhookProfileVerifier::class);
		$verifier->expects($this->once())->method('admits')->with(
			$this->callback(static fn (array $c): bool => ($c['verification']['credentialRef'] ?? null) === 'cred-1'),
			$this->callback(
				static fn (WebhookCall $call): bool => $call->raw === self::BODY && ($call->headers['x-sig'] ?? null) === 'abc' && $call->actingUserId === 'betalingen'
					&& $call->appId === 'integriq'
			)
		)->willReturn(true);
		$this->verifier = $verifier;
		$this->runs->expects($this->once())->method('queueRun')->willReturn(self::queued(uuid: 'R1'));

		$this->assertSame(Http::STATUS_ACCEPTED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAProfileTriggerAdmitsWhatTheVerifierAdmitsAsTheRunAsIdentity()

	public function testAProfileTriggerRefusesWhatTheVerifierRefuses(): void {
		$this->config = ['authentication' => 'profile', 'verification' => ['credentialRef' => 'cred-1', 'header' => 'X-Sig']];
		$this->sign();
		$verifier = $this->createMock(WebhookProfileVerifier::class);
		$verifier->method('admits')->willReturn(false);
		$this->verifier = $verifier;
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAProfileTriggerRefusesWhatTheVerifierRefuses()

	public function testAProfileTriggerWithoutAVerifierRefuses(): void {
		$this->config = ['authentication' => 'profile', 'verification' => ['credentialRef' => 'cred-1', 'header' => 'X-Sig']];
		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->receive(token: self::TOKEN)->getStatus());
	}//end testAProfileTriggerWithoutAVerifierRefuses()

	public function testADeliveryIdFromTheBodyDropsARepeat(): void {
		$body = '{"event": {"id": "E-77"}}';
		$this->config = ['authentication' => 'none', 'deliveryId' => ['bodyPath' => 'event.id']];
		$this->runs->expects($this->once())->method('queueRun')->with(
			'flow-1',
			$this->callback(static fn (FlowRunQueueOptions $o): bool => $o->context['webhook']['deliveryId'] === 'E-77')
		)->willReturn(self::queued(uuid: 'R1'));

		$first  = $this->controller(body: $body)->receive(token: self::TOKEN);
		$second = $this->controller(body: $body)->receive(token: self::TOKEN);

		$this->assertSame(['runId' => 'R1'], $first->getData());
		$this->assertSame(['runId' => 'R1'], $second->getData());
	}//end testADeliveryIdFromTheBodyDropsARepeat()

	public function testADeliveryIdFromADeclaredHeader(): void {
		$this->config = ['authentication' => 'none', 'deliveryId' => ['header' => 'X-Request-Id']];
		$this->headers = ['X-Request-Id' => 'H-1', 'X-Delivery-Id' => 'ignored'];
		$this->runs->expects($this->once())->method('queueRun')->with(
			'flow-1',
			$this->callback(static fn (FlowRunQueueOptions $o): bool => $o->context['webhook']['deliveryId'] === 'H-1')
		)->willReturn(self::queued(uuid: 'R1'));

		$this->controller()->receive(token: self::TOKEN);
	}//end testADeliveryIdFromADeclaredHeader()

	public function testADeclaredChallengeIsEchoedWithoutARun(): void {
		$this->config = ['challenge' => ['queryParam' => 'randomString']];
		$this->query = ['randomString' => 'abc123'];
		$this->runs->expects($this->never())->method('queueRun');

		$response = $this->controller()->challenge(token: self::TOKEN);

		$this->assertInstanceOf(DataDisplayResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('abc123', $response->getData());
		$this->assertStringStartsWith('text/plain', $response->getHeaders()['Content-Type']);
	}//end testADeclaredChallengeIsEchoedWithoutARun()

	public function testAGetWithoutAMatchingChallengeIsNotFound(): void {
		$this->query = ['randomString' => 'abc123'];
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->challenge(token: self::TOKEN)->getStatus(), 'no challenge declared');

		$this->config = ['challenge' => ['queryParam' => 'randomString']];
		$this->query = ['randomString' => '<b>'];
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->challenge(token: self::TOKEN)->getStatus(), 'outside the pattern');

		$this->query = ['randomString' => 'abc123'];
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->challenge(token: str_repeat('cd', 16))->getStatus(), 'unknown address');

		$this->enabled = false;
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->challenge(token: self::TOKEN)->getStatus(), 'disabled flow');
	}//end testAGetWithoutAMatchingChallengeIsNotFound()
}
