<?php

/**
 * ExAppJsonRequester::request() against a fake AppAPI served from the server:
 * the call it makes, a decoded answer, and each way the call can fail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use OCA\OpenRegister\Service\File\ExAppJsonRequester;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * A stand-in for AppAPI's PublicFunctions that records its call.
 */
class FakeExAppRequesterPublicFunctions {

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
		if ($this->answer instanceof Throwable) {
			throw $this->answer;
		}

		return $this->answer;
	}//end exAppRequest()
}//end class

/**
 * @covers \OCA\OpenRegister\Service\File\ExAppJsonRequester
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class ExAppJsonRequesterRequestTest extends TestCase {

	private mixed $originalServer = null;

	public static function setUpBeforeClass(): void {
		if (class_exists(ExAppJsonRequester::PUBLIC_FUNCTIONS) === false) {
			class_alias(FakeExAppRequesterPublicFunctions::class, ExAppJsonRequester::PUBLIC_FUNCTIONS);
		}
	}//end setUpBeforeClass()

	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
	}//end setUp()

	protected function tearDown(): void {
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Serve a fake AppAPI from the server.
	 *
	 * @param mixed $answer What it answers.
	 *
	 * @return FakeExAppRequesterPublicFunctions
	 */
	private function serve(mixed $answer): FakeExAppRequesterPublicFunctions {
		$appApi = new FakeExAppRequesterPublicFunctions($answer);
		\OC::$server = new class ($appApi) extends \OC_FakeServer {
			public function __construct(private FakeExAppRequesterPublicFunctions $appApi) {
			}

			public function get(string $id): mixed {
				return $id === ExAppJsonRequester::PUBLIC_FUNCTIONS ? $this->appApi : null;
			}
		};

		return $appApi;
	}//end serve()

	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		return $response;
	}//end response()

	public function testAJsonAnswerIsDecodedAndTheCallCarriesNoUser(): void {
		$appApi = $this->serve($this->response(200, '{"regions":[1]}'));

		$result = (new ExAppJsonRequester())->request('anonymiq', '/api/v1/image/regions', ['image' => 'abc'], 'PUT');

		$this->assertSame(['regions' => [1]], $result);
		$this->assertSame(['anonymiq', '/api/v1/image/regions', null, 'PUT', ['image' => 'abc']], $appApi->lastCall);
	}//end testAJsonAnswerIsDecodedAndTheCallCarriesNoUser()

	public function testAThrowingAppApiIsWrapped(): void {
		$cause = new RuntimeException('connection refused');
		$this->serve($cause);

		try {
			(new ExAppJsonRequester())->request('anonymiq', '/r', []);
			$this->fail('Expected a RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('anonymiq could not be reached: connection refused', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAThrowingAppApiIsWrapped()

	public function testAnErrorArrayIsRefusedWithItsError(): void {
		$this->serve(['error' => 'ExApp not enabled']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('anonymiq request failed: ExApp not enabled');

		(new ExAppJsonRequester())->request('anonymiq', '/r', []);
	}//end testAnErrorArrayIsRefusedWithItsError()

	public function testAnErrorArrayWithoutAnErrorSaysUnknown(): void {
		$this->serve([]);

		$this->expectExceptionMessage('anonymiq request failed: unknown error');

		(new ExAppJsonRequester())->request('anonymiq', '/r', []);
	}//end testAnErrorArrayWithoutAnErrorSaysUnknown()

	public function testNoResponseIsRefused(): void {
		$this->serve(null);

		$this->expectExceptionMessage('anonymiq gave no response.');

		(new ExAppJsonRequester())->request('anonymiq', '/r', []);
	}//end testNoResponseIsRefused()
}//end class
