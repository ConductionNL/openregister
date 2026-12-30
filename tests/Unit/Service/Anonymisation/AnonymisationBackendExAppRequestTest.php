<?php

/**
 * What a request to the OpenAnonymiser ExApp answers, for every shape AppAPI hands back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendCollaborators;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendPlatform;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\Connection\ConnectionReporter;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionProperty;
use RuntimeException;

/**
 * A stand-in for AppAPI's PublicFunctions that records the call and answers what it is told.
 */
class FakeAnonymiserPublicFunctions {

	/**
	 * The arguments of the last exAppRequest call.
	 *
	 * @var list<mixed>
	 */
	public array $lastCall = [];

	/**
	 * Constructor.
	 *
	 * @param mixed $answer What exAppRequest returns, or the Throwable it throws.
	 */
	public function __construct(private readonly mixed $answer) {
	}//end __construct()

	/**
	 * AppAPI's signed ExApp request.
	 *
	 * @param string      $appId  The ExApp.
	 * @param string      $route  The route.
	 * @param string|null $userId The user.
	 * @param string      $method The HTTP method.
	 * @param array       $params The body parameters.
	 *
	 * @return mixed
	 */
	public function exAppRequest(string $appId, string $route, ?string $userId, string $method, array $params): mixed {
		$this->lastCall = [$appId, $route, $userId, $method, $params];
		if ($this->answer instanceof \Throwable) {
			throw $this->answer;
		}

		return $this->answer;
	}//end exAppRequest()
}//end class

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AnalyzeRequestRejectedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymiserCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersionHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersionReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResultCache::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion::class)]
class AnonymisationBackendExAppRequestTest extends TestCase {

	/**
	 * The server the test replaced.
	 *
	 * @var mixed
	 */
	private mixed $originalServer = null;

	/**
	 * The log lines, as "level message".
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	public static function setUpBeforeClass(): void {
		if (class_exists('OCA\\AppAPI\\PublicFunctions') === false) {
			class_alias(FakeAnonymiserPublicFunctions::class, 'OCA\\AppAPI\\PublicFunctions');
		}
	}//end setUpBeforeClass()

	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
		$this->logged         = [];
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A 2xx JSON answer comes back decoded; the call carries the active ExApp, the route, no user, the method and the body.
	 *
	 * @return void
	 */
	public function testAJsonAnswerIsDecoded(): void {
		$appApi = $this->serve(answer: $this->response(status: 200, body: '{"entities":[{"type":"PERSON"}]}'));

		$result = $this->service(full: false, light: true)->requestOpenAnonymiser(self::call());

		$this->assertSame(['entities' => [['type' => 'PERSON']]], $result);
		$this->assertSame(['openanonymiser_light', '/api/v1/analyze', null, 'POST', ['text' => 'Jan']], $appApi->lastCall);
		$this->assertSame([], $this->logged);
	}//end testAJsonAnswerIsDecoded()

	/**
	 * Without AppAPI's PublicFunctions the ExApp cannot be reached: no result, a
	 * warning, and no request goes out.
	 *
	 * @return void
	 */
	public function testWithoutAppApiPublicFunctionsTheExAppIsNotCalled(): void {
		$appApi = $this->serve(answer: $this->response(status: 200, body: '{"entities":[]}'));
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): mixed => $args[0] === 'OCA\\AppAPI\\PublicFunctions' ? false : $real(...$args)
		);

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame([], $appApi->lastCall);
		$this->assertSame(['warning [AnonymisationBackendService] AppAPI PublicFunctions unavailable; cannot reach ExApp'], $this->logged);
	}//end testWithoutAppApiPublicFunctionsTheExAppIsNotCalled()

	/**
	 * A 2xx answer that is not a JSON object is no result, and is not logged as an error.
	 *
	 * @return void
	 */
	public function testANonJsonAnswerIsNull(): void {
		$this->serve(answer: $this->response(status: 200, body: 'ok'));

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame([], $this->logged);
	}//end testANonJsonAnswerIsNull()

	/**
	 * A 5xx answer is no result and is logged with the ExApp and the status.
	 *
	 * @return void
	 */
	public function testAServerErrorIsNullAndLogged(): void {
		$this->serve(answer: $this->response(status: 503, body: '{"entities":[]}'));

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame(['error [AnonymisationBackendService] ExApp openanonymiser returned HTTP 503'], $this->logged);
	}//end testAServerErrorIsNullAndLogged()

	/**
	 * A 3xx answer, 300 included, is outside 2xx too: no result.
	 *
	 * @return void
	 */
	public function testARedirectIsNull(): void {
		foreach ([300, 302] as $status) {
			$this->logged = [];
			$this->serve(answer: $this->response(status: $status, body: '{"entities":[]}'));

			$this->assertNull($this->service()->requestOpenAnonymiser(self::call()), (string)$status);
			$this->assertSame(['error [AnonymisationBackendService] ExApp openanonymiser returned HTTP '.$status], $this->logged);
		}
	}//end testARedirectIsNull()

	/**
	 * A 4xx answer is a refusal: it is thrown with the status and the body as detail, never swallowed.
	 *
	 * @return void
	 */
	public function testARequestErrorIsThrownWithItsDetail(): void {
		$this->serve(answer: $this->response(status: 422, body: 'text too long'));

		try {
			$this->service()->requestOpenAnonymiser(self::call());
			$this->fail('A 4xx answer must throw.');
		} catch (AnalyzeRequestRejectedException $e) {
			$this->assertSame(422, $e->getStatus());
			$this->assertSame('OpenAnonymiser', $e->getService());
			$this->assertSame('OpenAnonymiser rejected the analyze request with HTTP 422: text too long', $e->getMessage());
		}

		$this->assertSame([], $this->logged);
	}//end testARequestErrorIsThrownWithItsDetail()

	/**
	 * A 4xx answer whose body is not a string is thrown without detail.
	 *
	 * @return void
	 */
	public function testARequestErrorWithoutAStringBodyHasNoDetail(): void {
		$body = fopen('php://memory', 'r');
		$this->serve(answer: $this->response(status: 400, body: $body));

		try {
			$this->service()->requestOpenAnonymiser(self::call());
			$this->fail('A 4xx answer must throw.');
		} catch (AnalyzeRequestRejectedException $e) {
			$this->assertSame('OpenAnonymiser rejected the analyze request with HTTP 400', $e->getMessage());
		} finally {
			fclose($body);
		}
	}//end testARequestErrorWithoutAStringBodyHasNoDetail()

	/**
	 * AppAPI answers an array only to signal an error: no result, the error logged.
	 *
	 * @return void
	 */
	public function testAnErrorArrayIsNullAndLogged(): void {
		$this->serve(answer: ['error' => 'ExApp not found']);

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame(['error [AnonymisationBackendService] ExApp request error: ExApp not found'], $this->logged);
	}//end testAnErrorArrayIsNullAndLogged()

	/**
	 * An error array without a message is logged as unknown.
	 *
	 * @return void
	 */
	public function testAnErrorArrayWithoutAMessageIsUnknown(): void {
		$this->serve(answer: []);

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame(['error [AnonymisationBackendService] ExApp request error: unknown'], $this->logged);
	}//end testAnErrorArrayWithoutAMessageIsUnknown()

	/**
	 * An answer that is neither an array nor a response is no result, silently.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNoResponseIsNull(): void {
		$this->serve(answer: new \stdClass());

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame([], $this->logged);
	}//end testAnAnswerThatIsNoResponseIsNull()

	/**
	 * A call that throws is no result and is logged with the ExApp.
	 *
	 * @return void
	 */
	public function testAThrowingCallIsNullAndLogged(): void {
		$this->serve(answer: new RuntimeException('connection reset'));

		$this->assertNull($this->service()->requestOpenAnonymiser(self::call()));
		$this->assertSame(['error [AnonymisationBackendService] ExApp request to openanonymiser failed: connection reset'], $this->logged);
	}//end testAThrowingCallIsNullAndLogged()

	/**
	 * Without an enabled ExApp nothing is asked of AppAPI.
	 *
	 * @return void
	 */
	public function testWithoutAnExAppNothingIsAsked(): void {
		$appApi = $this->serve(answer: $this->response(status: 200, body: '{}'));

		$this->assertNull($this->service(full: false)->requestOpenAnonymiser(self::call()));
		$this->assertSame([], $appApi->lastCall);
	}//end testWithoutAnExAppNothingIsAsked()

	/**
	 * Serve a fake AppAPI from the server.
	 *
	 * @param mixed $answer What it answers.
	 *
	 * @return FakeAnonymiserPublicFunctions
	 */
	private function serve(mixed $answer): FakeAnonymiserPublicFunctions {
		$appApi      = new FakeAnonymiserPublicFunctions($answer);
		\OC::$server = new class ($appApi) extends \OC_FakeServer {
			public function __construct(private FakeAnonymiserPublicFunctions $appApi) {
			}

			public function get(string $id): mixed {
				return $id === 'OCA\\AppAPI\\PublicFunctions' ? $this->appApi : null;
			}
		};

		return $appApi;
	}//end serve()

	/**
	 * The service with AppAPI on and the given variants enabled.
	 *
	 * @param bool $full  Whether the full variant is enabled.
	 * @param bool $light Whether the light variant is enabled.
	 *
	 * @return AnonymisationBackendService
	 */
	private function service(bool $full=true, bool $light=false): AnonymisationBackendService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturnCallback(
			static fn (string $appId): bool => match ($appId) {
				'app_api' => true,
				'openanonymiser' => $full,
				'openanonymiser_light' => $light,
				default => false,
			}
		);

		$logged = &$this->logged;
		$logger = new class ($logged) extends AbstractLogger {
			/**
			 * @param list<string> $logged The collected lines.
			 */
			public function __construct(private array &$logged) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->logged[] = $level.' '.$message;
			}
		};

		$fileSettings = $this->getMockBuilder(FileSettingsHandler::class)->disableOriginalConstructor()->onlyMethods(['getFileSettingsOnly'])->getMock();

		return new AnonymisationBackendService(
			new AnonymisationBackendPlatform($appManager, $this->createMock(IAppConfig::class), $this->createMock(ICacheFactory::class), $this->createMock(IClientService::class)),
			new AnonymisationBackendCollaborators(
				$fileSettings,
				$logger,
				$this->createMock(ConnectionReporter::class),
				new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion()
			)
		);
	}//end service()

	/**
	 * A response with the given status and body.
	 *
	 * @param int   $status The HTTP status.
	 * @param mixed $body   The body.
	 *
	 * @return IResponse
	 */
	private function response(int $status, mixed $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		return $response;
	}//end response()

	/**
	 * The analyze call the tests send.
	 *
	 * @return AnonymiserCall
	 */
	private static function call(): AnonymiserCall {
		return new AnonymiserCall(route: '/api/v1/analyze', params: ['text' => 'Jan'], method: 'POST');
	}//end call()
}//end class
