<?php

/**
 * Unit tests for ExternalIntegrationRouter.
 *
 * Covers:
 *  - rejects non-external providers (LogicException)
 *  - rejects external providers without OpenConnector source
 *  - throws CAUSE_OPENCONNECTOR_DOWN when openconnector app missing
 *  - probe() reports the right descriptor in each failure mode
 *  - finds the declared source through ObjectService, in the connector's
 *    register under either slug, and classifies a miss as source-missing
 *  - reads the connector's call log in both shapes: integriq's ObjectEntity
 *    and the older getResponse() CallLog
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- test method names + arrange/act/assert structure make intent obvious; matches BrpPersoonProviderTest convention.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion + local fixture helpers take positional args by convention; mirroring BrpPersoonProviderTest in this repo.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Support\FindCallShape;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * External provider stub.
 */
class FakeExternalProvider extends AbstractIntegrationProvider {
	public function __construct(
		private string $id = 'xwiki',
		private ?string $source = 'xwiki',
		private string $storage = 'external',
	) {
	}//end __construct()

	public function getId(): string {
		return $this->id;
	}//end getId()

	public function getLabel(): string {
		return 'XWiki';
	}//end getLabel()

	public function getIcon(): string {
		return 'FileDocumentMultiple';
	}//end getIcon()

	public function getRequiredApp(): ?string {
		return null;
	}//end getRequiredApp()

	public function getStorageStrategy(): string {
		return $this->storage;
	}//end getStorageStrategy()

	public function getOpenConnectorSource(): ?string {
		return $this->source;
	}//end getOpenConnectorSource()

	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	public function list(ObjectRef $ref, array $filters = []): array {
		return [];
	}//end list()
}//end class

/**
 * Local provider stub.
 */
class FakeLocalProvider extends AbstractIntegrationProvider {
	public function getId(): string {
		return 'files';
	}//end getId()

	public function getLabel(): string {
		return 'Files';
	}//end getLabel()

	public function getIcon(): string {
		return 'Paperclip';
	}//end getIcon()

	public function getRequiredApp(): ?string {
		return null;
	}//end getRequiredApp()

	public function getStorageStrategy(): string {
		return 'magic-column';
	}//end getStorageStrategy()

	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	public function list(ObjectRef $ref, array $filters = []): array {
		return [];
	}//end list()
}//end class

/**
 * Stand-in for an older connector CallLog exposing getStatusCode() and
 * getResponse(). integriq's own call log is an ObjectEntity, built with
 * {@see ExternalIntegrationRouterTest::integriqCallLog()}.
 */
class FakeCallLog {
	public function __construct(
		private int $status,
		private ?array $response,
	) {
	}//end __construct()

	public function getStatusCode(): int {
		return $this->status;
	}//end getStatusCode()

	public function getResponse(): ?array {
		return $this->response;
	}//end getResponse()
}//end class

/**
 * Stand-in for the connector's CallService: returns a preset call log and
 * remembers the source it was handed.
 */
class FakeCallService {
	/**
	 * The source the router handed to call(), or null before any call.
	 *
	 * @var mixed
	 */
	public mixed $receivedSource = null;

	public function __construct(
		private object $log,
	) {
	}//end __construct()

	public function call($source, string $endpoint = '', string $method = 'GET', array $config = []) {
		$this->receivedSource = $source;
		return $this->log;
	}//end call()
}//end class

/**
 * A CallService that does what integriq's does with the options: hand them,
 * unchanged, to a real Guzzle client as request options
 * (integriq CallService::buildRequestOptions() returns `$config` as-is). The
 * transport is a Guzzle MockHandler, so the request Guzzle would put on the
 * wire is captured and nothing leaves the process.
 */
class GuzzleForwardingCallService {
	/**
	 * The requests Guzzle built, oldest first.
	 *
	 * @var list<\Psr\Http\Message\RequestInterface>
	 */
	public array $sent = [];

	public function __construct(
		private object $log,
	) {
	}//end __construct()

	public function call($source, string $endpoint = '', string $method = 'GET', array $config = []) {
		$history = [];
		$stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([new \GuzzleHttp\Psr7\Response(201)]));
		$stack->push(\GuzzleHttp\Middleware::history($history));
		$client = new \GuzzleHttp\Client(['handler' => $stack]);
		// integriq builds the URL as `location . endpoint`, with no separator
		// (CallService::prepareCall()).
		$client->request($method, (string)($source->getObject()['location'] ?? '') . $endpoint, $config);
		foreach ($history as $entry) {
			$this->sent[] = $entry['request'];
		}

		return $this->log;
	}//end call()
}//end class

/**
 * A CallService that fails loudly if ever called — proves mock mode never
 * touches the real upstream transport.
 */
class ExplodingCallService {
	public function call($source, string $endpoint = '', string $method = 'GET', array $config = []) {
		throw new \RuntimeException('CallService::call must NOT be reached in mock mode');
	}//end call()
}//end class

/**
 * Stand-in for integriq's CallService, whose `call` takes `withholdBodies`:
 * remembers the options and the flag it was handed.
 */
class WithholdingCallService {
	/**
	 * The request options the router handed to call().
	 *
	 * @var array<string,mixed>|null
	 */
	public ?array $receivedConfig = null;

	/**
	 * The withholdBodies flag the router handed to call().
	 *
	 * @var bool|null
	 */
	public ?bool $receivedWithholdBodies = null;

	public function __construct(
		private object $log,
	) {
	}//end __construct()

	public function call(
		$source,
		string $endpoint = '',
		string $method = 'GET',
		array $config = [],
		bool $persistLog = true,
		bool $withholdBodies = false,
	) {
		$this->receivedConfig = $config;
		$this->receivedWithholdBodies = $withholdBodies;
		return $this->log;
	}//end call()
}//end class

/**
 * Unit tests for ExternalIntegrationRouter.
 */
class ExternalIntegrationRouterTest extends TestCase {
	/**
	 * Every find() the ObjectService double received, as named arguments.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $finds = [];

	private function buildRouter(bool $openConnectorInstalled): ExternalIntegrationRouter {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')
			->with('openconnector')
			->willReturn($openConnectorInstalled);
		$appManager->method('isEnabledForUser')
			->with('openconnector')
			->willReturn($openConnectorInstalled);

		$container = $this->createMock(ContainerInterface::class);

		return new ExternalIntegrationRouter($appManager, $container, new NullLogger());
	}//end buildRouter()

	/**
	 * A source object the way integriq stores it.
	 *
	 * @param array<string,mixed> $data The source payload.
	 *
	 * @return ObjectEntity
	 */
	private function sourceEntity(array $data): ObjectEntity {
		$source = new ObjectEntity();
		$source->setObject($data);

		return $source;
	}//end sourceEntity()

	/**
	 * A call log the way integriq's CallService returns it: an ObjectEntity
	 * whose object carries `response`, or only a top-level `statusCode` for an
	 * early exit.
	 *
	 * @param array<string,mixed> $data The call log payload.
	 *
	 * @return ObjectEntity
	 */
	private function integriqCallLog(array $data): ObjectEntity {
		$log = new ObjectEntity();
		$log->setObject($data);

		return $log;
	}//end integriqCallLog()

	/**
	 * An ObjectService double whose find() answers from a `register/id` map
	 * and throws DoesNotExistException for anything else, like the real one.
	 *
	 * @param array<string,ObjectEntity> $sources Sources keyed `register/id`.
	 * @param \Throwable|null $failure Thrown by every find() instead, when given.
	 *
	 * @return ObjectService
	 */
	private function objectService(array $sources, ?\Throwable $failure = null): ObjectService {
		$objectService = $this->getMockBuilder(ObjectService::class)
			->disableOriginalConstructor()
			->onlyMethods(['find'])
			->getMock();

		$objectService->method('find')->willReturnCallback(
			function (...$args) use ($sources, $failure): ?ObjectEntity {
				[$id, $_extend, $files, $register, $schema, $_rbac, $_multitenancy, $_render, $_audit] = FindCallShape::find(args: $args);
				$this->finds[] = [
					'id' => $id,
					'register' => $register,
					'schema' => $schema,
					'_rbac' => $_rbac,
					'_multitenancy' => $_multitenancy,
					'_audit' => $_audit,
				];

				if ($failure !== null) {
					throw $failure;
				}

				$key = $register . '/' . $id;
				if (isset($sources[$key]) === false) {
					throw new DoesNotExistException('Object not found');
				}

				return $sources[$key];
			}
		);

		return $objectService;
	}//end objectService()

	/**
	 * Build a router on an instance where the connector is installed, reading
	 * sources from the given ObjectService and calling through the given
	 * CallService.
	 *
	 * @param ObjectService $objectService Answers the source lookup.
	 * @param object|null $callService The connector CallService stand-in.
	 * @param LoggerInterface|null $logger The logger to assert on; a null logger when none.
	 *
	 * @return ExternalIntegrationRouter
	 */
	private function routerOn(ObjectService $objectService, ?object $callService = null, ?LoggerInterface $logger = null): ExternalIntegrationRouter {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$appManager->method('isEnabledForUser')->willReturn(true);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objectService, $callService) {
				if ($id === \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class) {
					return $objectService;
				}

				if (str_ends_with($id, 'CallService') === true) {
					return $callService;
				}

				return null;
			}
		);

		return new ExternalIntegrationRouter($appManager, $container, ($logger ?? new NullLogger()));
	}//end routerOn()

	/**
	 * Build a router whose source `xwiki` exists and whose CallService returns
	 * the given call log.
	 *
	 * @param object $log The call log the fake CallService returns.
	 *
	 * @return ExternalIntegrationRouter
	 */
	private function buildRouterWithCallLog(object $log): ExternalIntegrationRouter {
		$sources = [
			'integriq/xwiki' => $this->sourceEntity(['slug' => 'xwiki', 'location' => 'https://wiki.example']),
			'integriq/kvk' => $this->sourceEntity(['slug' => 'kvk', 'location' => 'https://kvk.example']),
		];

		return $this->routerOn($this->objectService($sources), new FakeCallService($log));
	}//end buildRouterWithCallLog()

	public function testCallRejectsNonExternalProvider(): void {
		$router = $this->buildRouter(true);
		$provider = new FakeLocalProvider();

		$this->expectException(\LogicException::class);
		$router->call($provider, new UpstreamRequest(method: 'GET', path: '/some/path', options: []));
	}//end testCallRejectsNonExternalProvider()

	public function testCallRejectsExternalProviderWithoutSource(): void {
		$router = $this->buildRouter(true);
		$provider = new FakeExternalProvider(source: null);

		try {
			$router->call($provider, new UpstreamRequest(method: 'GET', path: '/some/path', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(
				ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING,
				$e->getCause()
			);
			$this->assertSame(
				['cause' => ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING],
				$e->getDetails()
			);
		}
	}//end testCallRejectsExternalProviderWithoutSource()

	public function testCallReportsOpenConnectorDownWhenAppMissing(): void {
		$router = $this->buildRouter(false);
		$provider = new FakeExternalProvider();

		try {
			$router->call($provider, new UpstreamRequest(method: 'GET', path: '/some/path', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(
				ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN,
				$e->getCause()
			);
		}
	}//end testCallReportsOpenConnectorDownWhenAppMissing()

	public function testProbeReturnsOkForLocalProvider(): void {
		$router = $this->buildRouter(false);
		$provider = new FakeLocalProvider();

		$report = $router->probe($provider);
		$this->assertSame('ok', $report['status']);
		$this->assertSame('configured', $report['authStatus']);
	}//end testProbeReturnsOkForLocalProvider()

	public function testProbeReportsUnavailableWhenOpenConnectorMissing(): void {
		$router = $this->buildRouter(false);
		$provider = new FakeExternalProvider();

		$report = $router->probe($provider);
		$this->assertSame('unavailable', $report['status']);
		$this->assertSame('missing', $report['authStatus']);
	}//end testProbeReportsUnavailableWhenOpenConnectorMissing()

	public function testProbeFindsASourceDeclaredByUuid(): void {
		// The provider declares the source uuid. The router must read it from
		// the connector's register and schema as a system read.
		$uuid = '6f1d3c2a-8b7e-4d5f-9a0b-1c2d3e4f5a6b';
		$router = $this->routerOn(
			$this->objectService(['integriq/' . $uuid => $this->sourceEntity(['uuid' => $uuid, 'location' => 'https://x.example'])])
		);

		$report = $router->probe(new FakeExternalProvider(source: $uuid));

		$this->assertSame('ok', $report['status']);
		$this->assertSame('configured', $report['authStatus']);
		$this->assertSame(
			[
				'id' => $uuid,
				'register' => 'integriq',
				'schema' => 'source',
				'_rbac' => false,
				'_multitenancy' => false,
				'_audit' => false,
			],
			$this->finds[0]
		);
	}//end testProbeFindsASourceDeclaredByUuid()

	public function testProbeFindsASourceDeclaredBySlug(): void {
		$router = $this->routerOn($this->objectService(['integriq/kvk' => $this->sourceEntity(['slug' => 'kvk'])]));

		$report = $router->probe(new FakeExternalProvider(source: 'kvk'));

		$this->assertSame('ok', $report['status']);
		$this->assertSame('kvk', $this->finds[0]['id']);
	}//end testProbeFindsASourceDeclaredBySlug()

	public function testSourceUnderTheUnmigratedRegisterSlugIsFound(): void {
		// An instance that has not run integriq's MigrateRegisterSlug still keeps
		// its sources in the `openconnector` register.
		$router = $this->routerOn($this->objectService(['openconnector/kvk' => $this->sourceEntity(['slug' => 'kvk'])]));

		$report = $router->probe(new FakeExternalProvider(source: 'kvk'));

		$this->assertSame('ok', $report['status']);
		$this->assertSame(['integriq', 'openconnector'], array_column($this->finds, 'register'));
	}//end testSourceUnderTheUnmigratedRegisterSlugIsFound()

	public function testMissingSourceRaisesSourceMissing(): void {
		$router = $this->routerOn($this->objectService([]), new ExplodingCallService());

		try {
			$router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $e->getCause());
		}

		$report = $router->probe(new FakeExternalProvider(source: 'kvk'));
		$this->assertSame('unavailable', $report['status']);
		$this->assertSame('missing', $report['authStatus']);
	}//end testMissingSourceRaisesSourceMissing()

	public function testABlankSourceIdIsMissingWithoutALookup(): void {
		$router = $this->routerOn($this->objectService(['integriq/' => $this->sourceEntity(['slug' => ''])]), new ExplodingCallService());

		try {
			$router->call(new FakeExternalProvider(source: ''), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $e->getCause());
			$this->assertNull($e->getPrevious());
		}

		$this->assertSame([], $this->finds, 'a blank source id is not looked up');
	}//end testABlankSourceIdIsMissingWithoutALookup()

	public function testUnreadableSourceRaisesSourceMissing(): void {
		$failure = new \RuntimeException('database gone');
		$router = $this->routerOn($this->objectService([], $failure), new ExplodingCallService());

		try {
			$router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $e->getCause());
			$this->assertSame($failure, $e->getPrevious());
		}
	}//end testUnreadableSourceRaisesSourceMissing()

	public function testConnectorAbsentRaisesDownWithoutLookingUpTheSource(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(false);
		$appManager->method('isEnabledForUser')->willReturn(false);

		$objectService = $this->getMockBuilder(ObjectService::class)
			->disableOriginalConstructor()
			->onlyMethods(['find'])
			->getMock();
		$objectService->expects($this->never())->method('find');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$router = new ExternalIntegrationRouter($appManager, $container, new NullLogger());

		try {
			$router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, $e->getCause());
		}
	}//end testConnectorAbsentRaisesDownWithoutLookingUpTheSource()

	public function testCallHandsTheFoundSourceToTheCallService(): void {
		$source = $this->sourceEntity(['slug' => 'kvk', 'location' => 'https://kvk.example']);
		$callService = new FakeCallService(
			$this->integriqCallLog(['statusCode' => 200, 'response' => ['statusCode' => 200, 'body' => '{"resultaten":[]}', 'encoding' => 'UTF-8']])
		);
		$router = $this->routerOn($this->objectService(['integriq/kvk' => $source]), $callService);

		$router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));

		$this->assertSame($source, $callService->receivedSource);
	}//end testCallHandsTheFoundSourceToTheCallService()

	public function testCallUnwrapsTheIntegriqCallLogObject(): void {
		// The integriq CallService returns the call log as an ObjectEntity. The
		// upstream body sits under getObject()['response']['body'].
		$log = $this->integriqCallLog(
			[
				'statusCode' => 200,
				'response' => ['statusCode' => 200, 'headers' => [], 'body' => '{"resultaten":[{"kvkNummer":"69599084"}]}', 'encoding' => 'UTF-8'],
			]
		);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));

		$this->assertSame(['resultaten' => [['kvkNummer' => '69599084']]], $result);
	}//end testCallUnwrapsTheIntegriqCallLogObject()

	public function testCallWithMetaReadsTheIntegriqCallLogObject(): void {
		$log = $this->integriqCallLog(
			[
				'statusCode' => 200,
				'response' => [
					'statusCode' => 200,
					'responseTime' => 88.6,
					'headers' => ['X-Correlation-ID' => ['cid-from-integriq']],
					'body' => '{"personen":[]}',
					'encoding' => 'UTF-8',
				],
			]
		);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->callWithMeta(new FakeExternalProvider(), new UpstreamRequest(method: 'POST', path: 'personen', options: []));

		$this->assertSame(['personen' => []], $result['body']);
		$this->assertSame(200, $result['meta']['status']);
		$this->assertSame(89, $result['meta']['durationMs']);
		$this->assertSame('cid-from-integriq', $result['meta']['correlationId']);
	}//end testCallWithMetaReadsTheIntegriqCallLogObject()

	public function testIntegriqCallLogAuthErrorIsProviderAuth(): void {
		$router = $this->buildRouterWithCallLog(
			$this->integriqCallLog(['statusCode' => 403, 'response' => ['statusCode' => 403, 'body' => 'denied']])
		);

		try {
			$router->call(new FakeExternalProvider(), new UpstreamRequest(method: 'GET', path: '', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_PROVIDER_AUTH, $e->getCause());
		}
	}//end testIntegriqCallLogAuthErrorIsProviderAuth()

	public function testIntegriqEarlyExitCallLogIsUpstreamDown(): void {
		// A disabled source or an exhausted rate limit returns a call log with a
		// top-level statusCode and no response half.
		$router = $this->buildRouterWithCallLog(
			$this->integriqCallLog(['statusCode' => 429, 'statusMessage' => 'Rate limit exceeded'])
		);

		try {
			$router->call(new FakeExternalProvider(), new UpstreamRequest(method: 'GET', path: '', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, $e->getCause());
		}
	}//end testIntegriqEarlyExitCallLogIsUpstreamDown()

	public function testCallUnwrapsTheCallLogBody(): void {
		// CallService returns a CallLog; the upstream JSON payload is the
		// `body` string inside getResponse() — the router must hand the
		// caller the decoded body, not the CallLog wrapper.
		$body = '{"pageSummaries":[{"id":"xwiki:Sandbox.Page","name":"Page"}]}';
		$log = new FakeCallLog(200, ['statusCode' => 200, 'headers' => [], 'body' => $body, 'encoding' => 'UTF-8']);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->call(new FakeExternalProvider(), new UpstreamRequest(method: 'GET', path: '', options: []));

		$this->assertArrayHasKey('pageSummaries', $result);
		$this->assertSame('xwiki:Sandbox.Page', $result['pageSummaries'][0]['id']);
	}//end testCallUnwrapsTheCallLogBody()

	public function testCallDecodesBase64EncodedBody(): void {
		$log = new FakeCallLog(200, ['body' => base64_encode('{"items":[]}'), 'encoding' => 'base64']);
		$router = $this->buildRouterWithCallLog($log);

		$this->assertSame(['items' => []], $router->call(new FakeExternalProvider(), new UpstreamRequest(method: 'GET', path: '', options: [])));
	}//end testCallDecodesBase64EncodedBody()

	public function testCallTreatsAuthErrorAsProviderAuth(): void {
		$router = $this->buildRouterWithCallLog(new FakeCallLog(401, ['body' => 'denied']));

		try {
			$router->call(new FakeExternalProvider(), new UpstreamRequest(method: 'GET', path: '', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_PROVIDER_AUTH, $e->getCause());
		}
	}//end testCallTreatsAuthErrorAsProviderAuth()

	public function testCallTreatsServerErrorAsUpstreamDown(): void {
		$router = $this->buildRouterWithCallLog(new FakeCallLog(500, ['body' => 'oops']));

		try {
			$router->call(new FakeExternalProvider(), new UpstreamRequest(method: 'GET', path: '', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, $e->getCause());
		}
	}//end testCallTreatsServerErrorAsUpstreamDown()

	public function testCallWithMetaSurfacesBodyStatusDurationAndCorrelationId(): void {
		// The CallLog carries the upstream X-Correlation-ID header + the
		// OpenConnector-measured responseTime (ms) + the upstream status; the
		// router must surface them under `meta` alongside the decoded body so
		// a leaf can relay the Wet-BRP audit fields.
		$log = new FakeCallLog(
			200,
			[
				'statusCode' => 200,
				'responseTime' => 137.4,
				'headers' => [
					'Content-Type' => ['application/hal+json'],
					'X-Correlation-ID' => ['abcd-1234-correlation'],
				],
				'body' => '{"personen":[{"burgerservicenummer":"999993653"}]}',
				'encoding' => 'UTF-8',
			]
		);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->callWithMeta(new FakeExternalProvider(), new UpstreamRequest(method: 'POST', path: 'personen', options: []));

		$this->assertArrayHasKey('body', $result);
		$this->assertArrayHasKey('meta', $result);
		$this->assertSame('999993653', $result['body']['personen'][0]['burgerservicenummer']);
		$this->assertSame(200, $result['meta']['status']);
		$this->assertSame(137, $result['meta']['durationMs']);
		$this->assertSame('abcd-1234-correlation', $result['meta']['correlationId']);
		$this->assertSame('application/hal+json', $result['meta']['headers']['Content-Type']);
	}//end testCallWithMetaSurfacesBodyStatusDurationAndCorrelationId()

	public function testCallWithMetaFindsCorrelationIdCaseInsensitively(): void {
		$log = new FakeCallLog(
			200,
			[
				'statusCode' => 200,
				'responseTime' => 12,
				'headers' => ['x-correlation-id' => ['lower-case-id']],
				'body' => '{"personen":[]}',
				'encoding' => 'UTF-8',
			]
		);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->callWithMeta(new FakeExternalProvider(), new UpstreamRequest(method: 'POST', path: 'personen', options: []));
		$this->assertSame('lower-case-id', $result['meta']['correlationId']);
	}//end testCallWithMetaFindsCorrelationIdCaseInsensitively()

	public function testCallWithMetaDefaultsWhenHeadersAndTimingAbsent(): void {
		$log = new FakeCallLog(200, ['statusCode' => 200, 'body' => '{"personen":[]}', 'encoding' => 'UTF-8']);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->callWithMeta(new FakeExternalProvider(), new UpstreamRequest(method: 'POST', path: 'personen', options: []));
		$this->assertNull($result['meta']['correlationId']);
		$this->assertSame(0, $result['meta']['durationMs']);
		$this->assertSame(200, $result['meta']['status']);
		$this->assertSame([], $result['meta']['headers']);
	}//end testCallWithMetaDefaultsWhenHeadersAndTimingAbsent()

	public function testCallWithMetaDegradesOnAuthError(): void {
		$router = $this->buildRouterWithCallLog(new FakeCallLog(401, ['body' => 'denied']));

		try {
			$router->callWithMeta(new FakeExternalProvider(), new UpstreamRequest(method: 'POST', path: 'personen', options: []));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_PROVIDER_AUTH, $e->getCause());
		}
	}//end testCallWithMetaDegradesOnAuthError()

	/**
	 * Build a router whose source is flagged `configuration.mock=true` and
	 * whose CallService explodes if reached — so a passing test proves the
	 * mock short-circuit fired without any real upstream call.
	 *
	 * @param array<string,mixed> $configuration The source `configuration` array.
	 *
	 * @return ExternalIntegrationRouter
	 */
	private function buildMockRouter(array $configuration): ExternalIntegrationRouter {
		$source = $this->sourceEntity(['configuration' => $configuration]);
		$sources = [
			'integriq/kvk' => $source,
			'integriq/brp-haalcentraal' => $source,
		];

		return $this->routerOn($this->objectService($sources), new ExplodingCallService());
	}//end buildMockRouter()

	/**
	 * @spec openspec/specs/integration-registry/spec.md#scenario-a-mock-flagged-source-returns-the-canned-body-without-a-real-call
	 */
	public function testCallReturnsCannedMockBodyWithoutRealCall(): void {
		// A source flagged mock returns its canned mockResponse shaped exactly
		// like the real KvK upstream — and the ExplodingCallService proves no
		// real HTTP call was made.
		$fixture = [
			'resultaten' => [
				['kvkNummer' => '69599084', 'naam' => 'Conduction B.V.'],
				['kvkNummer' => '12345678', 'naam' => 'Acme Holding B.V.'],
			],
		];
		$router = $this->buildMockRouter(['mock' => true, 'mockResponse' => $fixture]);

		$result = $router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));

		$this->assertSame($fixture, $result);
		$this->assertSame('69599084', $result['resultaten'][0]['kvkNummer']);
	}//end testCallReturnsCannedMockBodyWithoutRealCall()

	public function testCallReturnsEmptyBodyWhenMockResponseAbsent(): void {
		// Flagged mock but no fixture → empty body (never a 500); the leaf's
		// own extractor then yields an empty result set.
		$router = $this->buildMockRouter(['mock' => true]);

		$this->assertSame([], $router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: [])));
	}//end testCallReturnsEmptyBodyWhenMockResponseAbsent()

	public function testCallWithMetaReturnsCannedBodyAndSynthesizedMeta(): void {
		// A BRP-style mock returns the canned personen body PLUS a synthesized
		// meta (status 200, non-zero duration, a fresh fake correlationId).
		$fixture = ['personen' => [['burgerservicenummer' => '999990019']]];
		$router = $this->buildMockRouter(['mock' => true, 'mockResponse' => $fixture]);

		$result = $router->callWithMeta(new FakeExternalProvider(source: 'brp-haalcentraal'), new UpstreamRequest(method: 'POST', path: 'personen', options: []));

		$this->assertSame($fixture, $result['body']);
		$this->assertSame('999990019', $result['body']['personen'][0]['burgerservicenummer']);
		$this->assertSame(200, $result['meta']['status']);
		$this->assertGreaterThan(0, $result['meta']['durationMs']);
		$this->assertNotNull($result['meta']['correlationId']);
		$this->assertSame($result['meta']['correlationId'], $result['meta']['headers']['X-Correlation-ID']);
	}//end testCallWithMetaReturnsCannedBodyAndSynthesizedMeta()

	public function testCallWithMetaHonoursMockMetaOverride(): void {
		$router = $this->buildMockRouter(
			[
				'mock' => true,
				'mockResponse' => ['personen' => []],
				'mockMeta' => ['status' => 200, 'durationMs' => 42, 'correlationId' => 'fixed-cid'],
			]
		);

		$result = $router->callWithMeta(new FakeExternalProvider(source: 'brp-haalcentraal'), new UpstreamRequest(method: 'POST', path: 'personen', options: []));

		$this->assertSame(42, $result['meta']['durationMs']);
		$this->assertSame('fixed-cid', $result['meta']['correlationId']);
	}//end testCallWithMetaHonoursMockMetaOverride()

	/**
	 * @spec openspec/specs/integration-registry/spec.md#scenario-a-non-mock-source-still-uses-the-real-call-path-unchanged
	 */
	public function testNonMockSourceStillUsesTheRealCallPath(): void {
		// A source WITHOUT the mock flag must still hit the real CallService
		// path unchanged (here the FakeCallService returns a normal CallLog).
		$log = new FakeCallLog(200, ['statusCode' => 200, 'headers' => [], 'body' => '{"resultaten":[]}', 'encoding' => 'UTF-8']);
		$router = $this->buildRouterWithCallLog($log);

		$result = $router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));

		$this->assertSame(['resultaten' => []], $result);
	}//end testNonMockSourceStillUsesTheRealCallPath()

	/**
	 * Build a router whose source `twilio-sms` exists and whose CallService
	 * forwards the options to a real Guzzle client.
	 *
	 * @param GuzzleForwardingCallService $callService The forwarding CallService.
	 *
	 * @return ExternalIntegrationRouter
	 */
	private function routerForwardingToGuzzle(GuzzleForwardingCallService $callService): ExternalIntegrationRouter {
		$sources = [
			'integriq/twilio-sms' => $this->sourceEntity(['slug' => 'twilio-sms', 'location' => 'https://provider.example']),
		];

		return $this->routerOn($this->objectService($sources), $callService);
	}//end routerForwardingToGuzzle()

	private function sentLog(): ObjectEntity {
		return $this->integriqCallLog(['statusCode' => 201, 'response' => ['statusCode' => 201, 'body' => '{"id":"m1"}', 'encoding' => 'UTF-8']]);
	}//end sentLog()

	public function testAnArrayBodyReachesTheConnectorAsJson(): void {
		// The router documents `body` as "scalar or array". Guzzle refuses an
		// array under `body`, so the router must hand the connector a request
		// option Guzzle can send: `json` unless the caller asked for a form.
		$callService = new GuzzleForwardingCallService($this->sentLog());
		$router = $this->routerForwardingToGuzzle($callService);

		$result = $router->call(new FakeExternalProvider(id: 'message-dispatch', source: 'twilio-sms'), new UpstreamRequest(method: 'POST', path: 'messages', options: ['body' => ['recipients' => ['+31611110001'], 'body' => 'Hallo'], 'headers' => ['Accept' => 'application/json']]));

		$this->assertSame(['id' => 'm1'], $result);
		$this->assertCount(1, $callService->sent);
		$request = $callService->sent[0];
		$this->assertSame('{"recipients":["+31611110001"],"body":"Hallo"}', (string)$request->getBody());
		$this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
		$this->assertSame('https://provider.example/messages', (string)$request->getUri());
	}//end testAnArrayBodyReachesTheConnectorAsJson()

	public function testThePathIsJoinedToTheSourceLocationWithOneSlash(): void {
		// The seeded sources carry a location without a trailing slash
		// (`https://rest.messagebird.com`, `https://gw.cmtelecom.com/v1.0`) and
		// integriq appends the endpoint verbatim, so a relative path must reach
		// it with a leading slash, and exactly one.
		$sources = [
			'integriq/cmcom-sms' => $this->sourceEntity(['slug' => 'cmcom-sms', 'location' => 'https://gw.example/v1.0']),
			'integriq/slashed' => $this->sourceEntity(['slug' => 'slashed', 'location' => 'https://slashed.example/api/']),
		];
		$callService = new GuzzleForwardingCallService($this->sentLog());
		$router = $this->routerOn($this->objectService($sources), $callService);

		$router->call(new FakeExternalProvider(id: 'a', source: 'cmcom-sms'), new UpstreamRequest(method: 'POST', path: 'message', options: ['body' => ['x' => 1]]));
		$router->call(new FakeExternalProvider(id: 'b', source: 'cmcom-sms'), new UpstreamRequest(method: 'GET', path: '/status', options: []));
		$router->call(new FakeExternalProvider(id: 'c', source: 'slashed'), new UpstreamRequest(method: 'GET', path: 'items', options: []));
		$router->call(new FakeExternalProvider(id: 'd', source: 'slashed'), new UpstreamRequest(method: 'GET', path: '/items', options: []));

		$this->assertSame(
			[
				'https://gw.example/v1.0/message',
				'https://gw.example/v1.0/status',
				'https://slashed.example/api/items',
				'https://slashed.example/api/items',
			],
			array_map(static fn ($request): string => (string)$request->getUri(), $callService->sent)
		);
	}//end testThePathIsJoinedToTheSourceLocationWithOneSlash()

	public function testAnArrayBodyWithAFormContentTypeIsFormEncoded(): void {
		$callService = new GuzzleForwardingCallService($this->sentLog());
		$router = $this->routerForwardingToGuzzle($callService);

		$router->call(new FakeExternalProvider(id: 'message-dispatch', source: 'twilio-sms'), new UpstreamRequest(method: 'POST', path: 'Messages.json', options: ['body' => ['To' => '+31611110001', 'Body' => 'Hallo'], 'headers' => ['Content-Type' => 'application/x-www-form-urlencoded']]));

		$this->assertCount(1, $callService->sent);
		$request = $callService->sent[0];
		$this->assertSame('To=%2B31611110001&Body=Hallo', (string)$request->getBody());
		$this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
	}//end testAnArrayBodyWithAFormContentTypeIsFormEncoded()

	public function testAStringBodyIsSentAsIs(): void {
		$callService = new GuzzleForwardingCallService($this->sentLog());
		$router = $this->routerForwardingToGuzzle($callService);

		$router->call(new FakeExternalProvider(id: 'message-dispatch', source: 'twilio-sms'), new UpstreamRequest(method: 'POST', path: 'raw', options: ['body' => '<x/>', 'headers' => ['Content-Type' => 'application/xml']]));

		$this->assertSame('<x/>', (string)$callService->sent[0]->getBody());
	}//end testAStringBodyIsSentAsIs()

	public function testCallWithMetaSendsAnArrayBodyAsJson(): void {
		$callService = new GuzzleForwardingCallService($this->sentLog());
		$router = $this->routerForwardingToGuzzle($callService);

		$envelope = $router->callWithMeta(new FakeExternalProvider(id: 'message-dispatch', source: 'twilio-sms'), new UpstreamRequest(method: 'POST', path: 'personen', options: ['body' => ['type' => 'RaadpleegMetBurgerservicenummer']]));

		$this->assertSame(['id' => 'm1'], $envelope['body']);
		$this->assertSame('{"type":"RaadpleegMetBurgerservicenummer"}', (string)$callService->sent[0]->getBody());
	}//end testCallWithMetaSendsAnArrayBodyAsJson()

	public function testSourceConfigurationAnswersTheSourcesConfiguration(): void {
		$source = $this->sourceEntity(['slug' => 'brp-haalcentraal', 'configuration' => ['residentCount' => true, 'mock' => false]]);
		$router = $this->routerOn($this->objectService(['integriq/brp-haalcentraal' => $source]), new ExplodingCallService());

		$this->assertSame(
			['residentCount' => true, 'mock' => false],
			$router->sourceConfiguration(new FakeExternalProvider(source: 'brp-haalcentraal'))
		);
	}//end testSourceConfigurationAnswersTheSourcesConfiguration()

	public function testSourceConfigurationFailsLikeCallWhenTheSourceIsMissing(): void {
		$router = $this->routerOn($this->objectService([]), new ExplodingCallService());

		try {
			$router->sourceConfiguration(new FakeExternalProvider(source: 'brp-haalcentraal'));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $e->getCause());
		}
	}//end testSourceConfigurationFailsLikeCallWhenTheSourceIsMissing()

	public function testWithheldBodiesReachTheConnectorAndNotTheRequestOptions(): void {
		$source = $this->sourceEntity(['slug' => 'brp-haalcentraal', 'location' => 'https://brp.example']);
		$callService = new WithholdingCallService(
			$this->integriqCallLog(['statusCode' => 200, 'response' => ['statusCode' => 200, 'body' => '{"personen":[{},{}]}', 'encoding' => 'UTF-8']])
		);
		$router = $this->routerOn($this->objectService(['integriq/brp-haalcentraal' => $source]), $callService);

		$envelope = $router->callWithMeta(new FakeExternalProvider(source: 'brp-haalcentraal'), new UpstreamRequest(method: 'POST', path: 'personen', options: ['body' => ['type' => 'ZoekMetAdresseerbaarObjectIdentificatie'], 'withholdBodies' => true]));

		$this->assertTrue($callService->receivedWithholdBodies);
		$this->assertArrayNotHasKey('withholdBodies', $callService->receivedConfig);
		$this->assertSame(['type' => 'ZoekMetAdresseerbaarObjectIdentificatie'], $callService->receivedConfig['json']);
		$this->assertCount(2, $envelope['body']['personen']);
	}//end testWithheldBodiesReachTheConnectorAndNotTheRequestOptions()

	public function testWithoutTheOptionTheConnectorRecordsBodiesAsBefore(): void {
		$source = $this->sourceEntity(['slug' => 'kvk', 'location' => 'https://kvk.example']);
		$callService = new WithholdingCallService(
			$this->integriqCallLog(['statusCode' => 200, 'response' => ['statusCode' => 200, 'body' => '{}', 'encoding' => 'UTF-8']])
		);
		$router = $this->routerOn($this->objectService(['integriq/kvk' => $source]), $callService);

		$router->call(new FakeExternalProvider(source: 'kvk'), new UpstreamRequest(method: 'GET', path: 'zoeken', options: []));

		$this->assertFalse($callService->receivedWithholdBodies);
	}//end testWithoutTheOptionTheConnectorRecordsBodiesAsBefore()

	public function testAConnectorThatCannotWithholdBodiesIsNotCalled(): void {
		$source = $this->sourceEntity(['slug' => 'brp-haalcentraal', 'location' => 'https://brp.example']);
		$callService = new FakeCallService(
			$this->integriqCallLog(['statusCode' => 200, 'response' => ['statusCode' => 200, 'body' => '{}', 'encoding' => 'UTF-8']])
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$router = $this->routerOn($this->objectService(['integriq/brp-haalcentraal' => $source]), $callService, $logger);

		try {
			$router->callWithMeta(new FakeExternalProvider(source: 'brp-haalcentraal'), new UpstreamRequest(method: 'POST', path: 'personen', options: ['withholdBodies' => true]));
			$this->fail('Expected ProviderUnavailableException');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_CONNECTOR_CANNOT_WITHHOLD_BODIES, $e->getCause());
		}

		$this->assertNull($callService->receivedSource);
	}//end testAConnectorThatCannotWithholdBodiesIsNotCalled()
}//end class
