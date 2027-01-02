<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\ObjectReadBatch;
use OCA\OpenRegister\Controller\Support\ObjectReadControllers;
use OCA\OpenRegister\Controller\Support\ObjectReadList;
use OCA\OpenRegister\Controller\Support\ObjectReadRateLimit;
use OCA\OpenRegister\Controller\Support\ObjectReadResult;
use OCA\OpenRegister\Controller\Support\ObjectReadRun;
use OCA\OpenRegister\Controller\Support\ObjectReadRequest;
use OCA\OpenRegister\Middleware\Support\MiddlewareReplay;
use OCA\OpenRegister\Middleware\PortalPropertyMiddleware;
use OCA\OpenRegister\Middleware\ProblemDetailsMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\IUser;
use OCP\Security\RateLimiting\ILimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the batch of object list reads: order, identical reads once, the
 * refusals of a malformed batch, reads sent back to their GET, the middleware
 * replay (exception and response, reverse order, transport recorders left
 * out), the problem instance, the rate limit and the middleware list.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */
final class ObjectReadBatchTest extends TestCase {

	/** @var list<string> */
	private array $calls = [];

	/** @var array<class-string, Middleware> */
	private array $middlewares = [];

	/** @var list<array{string, string, array}> */
	private array $answered = [];

	private ?Exception $throw = null;

	private ?Response $response = null;

	/** @var array<string, Response> The answer of a read, by schema, ahead of $response. */
	private array $responseFor = [];

	private ?\Error $error = null;

	private string $portalHeader = '';

	private array $batchRequestParams = [];

	protected function setUp(): void {
		parent::setUp();
		$this->calls       = [];
		$this->middlewares = [];
		$this->answered    = [];
	}

	private function recorder(string $class): Middleware {
		$calls = &$this->calls;
		return new class($class, $calls) extends Middleware {
			public function __construct(private string $name, private array &$calls) {
			}

			public function afterController($controller, $methodName, Response $response): Response {
				$this->calls[] = 'after:' . substr(strrchr($this->name, '\\'), 1) . ':' . $methodName;
				return $response;
			}

			public function afterException($controller, $methodName, Exception $exception): Response {
				$this->calls[] = 'exception:' . substr(strrchr($this->name, '\\'), 1);
				throw $exception;
			}
		};
	}

	private function batch(?ILimiter $limiter = null, ?IUser $user = null, ?LoggerInterface $logger = null): ObjectReadBatch {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $class) => $this->middlewares[$class] ?? ($this->middlewares[$class] = $this->recorder($class)));

		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn('/apps/openregister/api/v1/objects/reads');
		$request->method('getRequestUri')->willReturn('/index.php/apps/openregister/api/v1/objects/reads');
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => $name === PortalPropertyMiddleware::HEADER ? $this->portalHeader : '');
		$request->method('getParams')->willReturnCallback(fn (): array => $this->batchRequestParams);

		return new ObjectReadBatch(
			request: $request,
			rateLimit: new ObjectReadRateLimit(limiter: $limiter ?? $this->createMock(ILimiter::class), user: $user),
			runner: new ObjectReadRun(
				controllers: new ObjectReadControllers(
					container: $container,
					controllerFor: fn (ObjectReadRequest $read): Controller => new class('openregister', $read) extends Controller {
						public function readParams(): array {
							return $this->request->getParams();
						}
					},
					index: function (Controller $controller, string $register, string $schema): Response {
						$this->answered[] = [$register, $schema, $controller->readParams()];
						if ($this->throw !== null) {
							throw $this->throw;
						}
						if ($this->error !== null) {
							throw $this->error;
						}
						if (isset($this->responseFor[$schema]) === true) {
							return $this->responseFor[$schema];
						}
						return $this->response ?? new JSONResponse(['results' => [$register . '/' . $schema], 'query' => $this->answered[array_key_last($this->answered)][2]]);
					}
				),
				replay: new MiddlewareReplay(container: $container),
				results: new ObjectReadResult(logger: $logger ?? $this->createMock(LoggerInterface::class))
			)
		);

	}

	private function results(JSONResponse $response): array {
		$this->assertSame(200, $response->getStatus());
		return $response->getData()['results'];
	}

	public function testReadsAreAnsweredInOrderEachWithItsOwnQuery(): void {
		$results = $this->results($this->batch()->respond(reads: [
			['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=3'],
			['register' => 'crm', 'schema' => 'deal', 'query' => 'stage=won'],
		]));

		$this->assertSame([['crm/lead'], ['crm/deal']], array_column(array_column($results, 'data'), 'results'));
		$this->assertSame([200, 200], array_column($results, 'status'));
		$this->assertSame('3', $this->answered[0][2]['_limit']);
		$this->assertSame('won', $this->answered[1][2]['stage']);
		$this->assertArrayNotHasKey('stage', $this->answered[0][2]);
	}

	/**
	 * A read of a schema that does not exist answers the 404 its GET answers,
	 * and the read beside it still answers its list.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#scenario-a-read-of-an-unknown-schema
	 */
	public function testAReadOfAnUnknownSchemaIsItsGetsNotFoundBesideAList(): void {
		$problem = ['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404, 'detail' => 'Schema nosuchschema not found'];
		$this->responseFor['nosuchschema'] = new JSONResponse($problem, 404);

		$results = $this->results($this->batch()->respond(reads: [
			['register' => 'crm', 'schema' => 'nosuchschema'],
			['register' => 'crm', 'schema' => 'lead'],
		]));

		$this->assertSame([404, 200], array_column($results, 'status'));
		$this->assertSame($problem, $results[0]['data']);
		$this->assertSame(['crm/lead'], $results[1]['data']['results']);
	}

	public function testIdenticalReadsRunOnce(): void {
		$read    = ['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=1'];
		$results = $this->results($this->batch()->respond(reads: [$read, $read, ['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=2']]));

		$this->assertCount(3, $results);
		$this->assertCount(2, $this->answered);
		$this->assertSame($results[0], $results[1]);
	}

	public function testAnEmptyOrMissingListAnswersNothing(): void {
		$this->assertSame(['results' => []], $this->batch()->respond(reads: null)->getData());
		$this->assertSame(['results' => []], $this->batch()->respond(reads: [])->getData());
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function malformedBatches(): array {
		return [
			'not a list' => [['a' => ['register' => 'r', 'schema' => 's']]],
			'a string' => ['reads'],
			'no schema' => [[['register' => 'r']]],
			'empty register' => [[['register' => '', 'schema' => 's']]],
			'array schema' => [[['register' => 'r', 'schema' => ['s']]]],
			'query not a string' => [[['register' => 'r', 'schema' => 's', 'query' => ['_limit' => 1]]]],
			'too many' => [array_fill(0, ObjectReadList::MAX_READS + 1, ['register' => 'r', 'schema' => 's'])],
		];
	}

	/**
	 * @spec openspec/specs/objects-crud/spec.md#scenario-a-malformed-batch-runs-nothing
	 */
	#[DataProvider('malformedBatches')]
	public function testAMalformedBatchRunsNothing(mixed $reads): void {
		$response = $this->batch()->respond(reads: $reads);

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
		$this->assertSame([], $this->answered);
	}

	public function testIntegerIdsAreWellFormed(): void {
		$this->assertTrue((new ObjectReadList())->isWellFormed(read: ['register' => 5, 'schema' => 7]));
	}

	public function testAReadWithARequestReadParameterIsSentAsItsGet(): void {
		$results = $this->results($this->batch()->respond(reads: [
			['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=2&_translations=all'],
			['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=2'],
		]));

		$this->assertSame([422, 200], array_column($results, 'status'));
		$this->assertFalse($results[0]['data']['batchable']);
		$this->assertCount(1, $this->answered);
	}

	public function testEveryUnbatchableParameterIsRecognised(): void {
		foreach (ObjectReadList::UNBATCHABLE_PARAMS as $name) {
			$this->assertSame($name, (new ObjectReadList())->unbatchableParam(query: '_limit=1&' . $name . '=x'), $name);
		}

		$this->assertNull((new ObjectReadList())->unbatchableParam(query: '_limit=1&_extend[]=caseType&_order[deadline]=asc'));
	}

	public function testARequestReadParameterTheBatchCarriesWithTheSameValueIsBatched(): void {
		$this->batchRequestParams = ['reads' => [], '_lang' => 'nl'];
		$results = $this->results($this->batch()->respond(reads: [
			['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=2&_lang=nl'],
			['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=3&_lang=en'],
			['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=4'],
		]));

		$this->assertSame([200, 422, 422], array_column($results, 'status'));
		$this->assertCount(1, $this->answered);
		$this->assertSame('nl', $this->answered[0][2]['_lang']);
	}

	public function testEqualValueRuleOfTheRequestReadParameters(): void {
		$list = new ObjectReadList();
		$this->assertNull($list->unbatchableParam(query: '_lang=nl&_limit=1', batchParams: ['_lang' => 'nl']));
		$this->assertSame('_lang', $list->unbatchableParam(query: '_lang=de', batchParams: ['_lang' => 'nl']));
		$this->assertSame('_lang', $list->unbatchableParam(query: '_limit=1', batchParams: ['_lang' => 'nl']));
		$this->assertSame('_lang', $list->unbatchableParam(query: '_lang=nl', batchParams: []));
		$this->assertSame('_lang', $list->unbatchableParam(query: '_lang[]=nl', batchParams: ['_lang' => 'nl']));
		$this->assertSame('_lang', $list->unbatchableParam(query: '_lang=nl', batchParams: ['_lang' => null]));
		$this->assertSame('schema', $list->unbatchableParam(query: 'schema=x', batchParams: ['schema' => 'x']));
	}

	public function testBatchParamsKeepsTheRequestReadParametersOnly(): void {
		$this->assertSame(
			['_lang' => 'nl', '_purpose' => null],
			(new ObjectReadList())->batchParams(requestParams: ['reads' => [], '_lang' => 'nl', '_purpose' => ['x'], 'register' => 'r', '_limit' => '5'])
		);
	}

	public function testABatchWithThePortalHeaderIsSentAsGets(): void {
		$this->portalHeader = 'subject-1';

		$results = $this->results($this->batch()->respond(reads: [['register' => 'crm', 'schema' => 'lead']]));

		$this->assertSame(422, $results[0]['status']);
		$this->assertSame([], $this->answered);
	}

	public function testTheResponseIsHandedThroughTheMiddlewaresInReverseOrderWithoutTheRecorders(): void {
		$this->batch()->respond(reads: [['register' => 'crm', 'schema' => 'lead']]);

		$expected = array_map(
			static fn (string $class): string => 'after:' . substr(strrchr($class, '\\'), 1) . ':index',
			array_reverse(MiddlewareReplay::replayed())
		);
		$this->assertSame($expected, $this->calls);
		foreach (MiddlewareReplay::TRANSPORT_RECORDERS as $recorder) {
			$this->assertNotContains($recorder, MiddlewareReplay::replayed());
		}
		$this->assertNotContains('after:RequestMetricsMiddleware:index', $this->calls);
	}

	public function testAnExceptionIsAnsweredByTheFirstMiddlewareThatAnswersIt(): void {
		$this->throw = new RuntimeException('encrypted field in filter');
		$this->middlewares[ProblemDetailsMiddleware::class] = new class extends Middleware {
			public function afterException($controller, $methodName, Exception $exception): Response {
				return new JSONResponse(['type' => 'about:blank', 'status' => 400, 'detail' => $exception->getMessage(), 'instance' => '/index.php/apps/openregister/api/v1/objects/reads'], 400);
			}
		};

		$results = $this->results($this->batch()->respond(reads: [['register' => 'crm', 'schema' => 'lead', 'query' => '_limit=1']]));

		$this->assertSame(400, $results[0]['status']);
		$this->assertSame('encrypted field in filter', $results[0]['data']['detail']);
		$this->assertSame('/index.php/apps/openregister/api/v1/objects/crm/lead', $results[0]['data']['instance']);
		// Every replayed middleware later in the order saw the exception first, then the response went through afterController.
		$exceptionCalls = array_values(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'exception:')));
		$this->assertCount(count(MiddlewareReplay::replayed()) - 1, $exceptionCalls);
		$this->assertContains('after:LanguageMiddleware:index', $this->calls);
	}

	public function testAnUnansweredExceptionIsALogged500WithoutItsMessage(): void {
		$this->throw = new RuntimeException('secret table name');
		$logger      = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$results = $this->results($this->batch(logger: $logger)->respond(reads: [
			['register' => 'crm', 'schema' => 'lead'],
		]));

		$this->assertSame(500, $results[0]['status']);
		$this->assertStringNotContainsString('secret', (string)json_encode($results[0]['data']));
	}

	public function testOnlyTheReadsOwnHeadersArePassedOn(): void {
		$response = new JSONResponse(['results' => []]);
		$response->addHeader('X-OR-Cache', 'hit');
		$response->addHeader('Link', '<next>; rel="next"');
		$response->addHeader('API-Version', '1');
		$response->addHeader('Content-Security-Policy', "default-src 'none'");
		$this->response = $response;

		$results = $this->results($this->batch()->respond(reads: [['register' => 'crm', 'schema' => 'lead']]));

		$this->assertSame(['X-OR-Cache' => 'hit', 'Link' => '<next>; rel="next"', 'API-Version' => '1'], array_diff_key($results[0]['headers'], ['Content-Type' => 1]));
	}

	public function testEachReadIsCountedWithTheListRoutesUserRateLimit(): void {
		$limiter = $this->createMock(originalClassName: ILimiter::class);
		$limiter->expects($this->exactly(2))->method(constraint: 'registerUserRequest');

		$results = $this->results($this->batch(limiter: $limiter, user: $this->createMock(originalClassName: IUser::class))->respond(reads: [
			['register' => 'crm', 'schema' => 'lead', 'query' => 'a=1'],
			['register' => 'crm', 'schema' => 'lead', 'query' => 'a=2'],
		]));

		$this->assertCount(expectedCount: 2, haystack: $results);
	}

	public function testAnErrorInTheReadIsALogged500WithoutItsMessage(): void {
		$this->error = new \TypeError('secret argument type');
		$logger      = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$results = $this->results($this->batch(logger: $logger)->respond(reads: [['register' => 'crm', 'schema' => 'lead']]));

		$this->assertSame(500, $results[0]['status']);
		$this->assertStringNotContainsString('secret', (string)json_encode($results[0]['data']));
		// An Error is not an exception a middleware answers: none is asked, the 500 is still shaped.
		$this->assertSame([], array_values(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'exception:'))));
		$this->assertContains('after:LanguageMiddleware:index', $this->calls);
	}

	public function testAMiddlewareFailingOnTheExceptionIsA500(): void {
		$this->throw = new RuntimeException('encrypted field in filter');
		$this->middlewares[ProblemDetailsMiddleware::class] = new class extends Middleware {
			public function afterException($controller, $methodName, Exception $exception): Response {
				throw new \Error('middleware broke');
			}
		};

		$results = $this->results($this->batch()->respond(reads: [['register' => 'crm', 'schema' => 'lead']]));

		$this->assertSame(500, $results[0]['status']);
		$this->assertStringNotContainsString('broke', (string)json_encode($results[0]['data']));
	}

	public function testAMiddlewareFailingOnTheResponseIsA500ForThatReadOnly(): void {
		$first = MiddlewareReplay::replayed()[0];
		$this->middlewares[$first] = new class extends Middleware {
			public function afterController($controller, $methodName, Response $response): Response {
				if (str_contains((string)json_encode($response->getData()), 'deal') === true) {
					throw new RuntimeException('cannot shape this one');
				}

				return $response;
			}
		};

		$results = $this->results($this->batch()->respond(reads: [
			['register' => 'crm', 'schema' => 'lead'],
			['register' => 'crm', 'schema' => 'deal'],
		]));

		$this->assertSame(200, $results[0]['status']);
		$this->assertSame(500, $results[1]['status']);
	}
}
