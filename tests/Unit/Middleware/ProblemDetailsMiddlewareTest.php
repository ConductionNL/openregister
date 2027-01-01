<?php

/**
 * ProblemDetailsMiddlewareTest: the API's JSON errors arrive as RFC 9457
 * problem details, and nothing else changes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ProblemDetailsMiddleware;
use OCA\OpenRegister\Service\Oas\ProblemDetailsBuilder;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\ProblemDetailsMiddleware::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\SecretBearingPaths::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\ProblemDetailsBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ProblemDescription::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ProblemStatement::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ProblemDetailsMiddlewareTest extends TestCase {

	/**
	 * Run a response through the middleware for a request on a path.
	 *
	 * @param JSONResponse|DataDisplayResponse $response The controller's response.
	 * @param string                           $path     The request path.
	 *
	 * @return JSONResponse|DataDisplayResponse The response after the middleware.
	 */
	private function decorate(
		JSONResponse|DataDisplayResponse $response,
		string $path = '/apps/openregister/api/objects/1/2/3/files'
	): JSONResponse|DataDisplayResponse {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRequestUri')->willReturn('/index.php' . $path . '?token=secret');

		$middleware = new ProblemDetailsMiddleware(request: $request, problems: new ProblemDetailsBuilder());

		return $middleware->afterController(controller: $this->createMock(Controller::class), methodName: 'index', response: $response);
	}//end decorate()

	/**
	 * An error body gains type, title, status, detail and instance and keeps its own members.
	 *
	 * @return void
	 */
	public function testAnErrorBecomesProblemDetailsAndKeepsItsMembers(): void {
		$response = $this->decorate(response: new JSONResponse(['error' => 'Object not found', 'code' => 'nf'], 404));

		$this->assertSame(
			[
				'type'     => 'about:blank',
				'title'    => 'Not Found',
				'status'   => 404,
				'detail'   => 'Object not found',
				'instance' => '/index.php/apps/openregister/api/objects/1/2/3/files',
				'error'    => 'Object not found',
				'code'     => 'nf',
			],
			$response->getData()
		);
		$this->assertSame('application/problem+json; charset=utf-8', $response->getHeaders()['Content-Type']);
		$this->assertSame(404, $response->getStatus());
	}//end testAnErrorBecomesProblemDetailsAndKeepsItsMembers()

	/**
	 * `message` is preferred over `error` as the detail.
	 *
	 * @return void
	 */
	public function testTheDetailComesFromMessageFirst(): void {
		$response = $this->decorate(response: new JSONResponse(['error' => 'rate_limited', 'message' => 'Slow down'], 429));

		$this->assertSame('Slow down', $response->getData()['detail']);
		$this->assertSame('Too Many Requests', $response->getData()['title']);
	}//end testTheDetailComesFromMessageFirst()

	/**
	 * A member the body already uses under a problem name keeps its value.
	 *
	 * @return void
	 */
	public function testAnExistingMemberIsNeverOverwritten(): void {
		$response = $this->decorate(response: new JSONResponse(['status' => 'error', 'message' => 'Broken'], 500));

		$this->assertSame('error', $response->getData()['status']);
		$this->assertSame('Internal Server Error', $response->getData()['title']);
		$this->assertSame('application/problem+json; charset=utf-8', $response->getHeaders()['Content-Type']);
	}//end testAnExistingMemberIsNeverOverwritten()

	/**
	 * A success response is left exactly as it was.
	 *
	 * @return void
	 */
	public function testASuccessIsUntouched(): void {
		$response = $this->decorate(response: new JSONResponse(['id' => 1], 200));

		$this->assertSame(['id' => 1], $response->getData());
		$this->assertSame('application/json; charset=utf-8', $response->getHeaders()['Content-Type']);
	}//end testASuccessIsUntouched()

	/**
	 * A standard protocol path keeps the error format its standard defines.
	 *
	 * @return void
	 */
	public function testAProtocolPathIsUntouched(): void {
		$body = ['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Invalid Request'], 'id' => null];

		$response = $this->decorate(response: new JSONResponse($body, 400), path: '/apps/openregister/api/mcp');

		$this->assertSame($body, $response->getData());
		$this->assertSame('application/json; charset=utf-8', $response->getHeaders()['Content-Type']);
	}//end testAProtocolPathIsUntouched()

	/**
	 * A page outside the API keeps its format.
	 *
	 * @return void
	 */
	public function testAPathOutsideTheApiIsUntouched(): void {
		$response = $this->decorate(response: new JSONResponse(['error' => 'x'], 404), path: '/apps/openregister/registers');

		$this->assertSame(['error' => 'x'], $response->getData());
	}//end testAPathOutsideTheApiIsUntouched()

	/**
	 * A list body has no members to keep, and an existing problem document is not touched again.
	 *
	 * @return void
	 */
	public function testAListAndAProblemDocumentAreUntouched(): void {
		$list = $this->decorate(response: new JSONResponse(['a', 'b'], 400));
		$this->assertSame(['a', 'b'], $list->getData());

		$existing = new JSONResponse(['type' => 'about:blank', 'title' => 'Validation failed', 'status' => 422], 422);
		$existing->addHeader('Content-Type', 'application/problem+json');
		$this->assertSame(
			['type' => 'about:blank', 'title' => 'Validation failed', 'status' => 422],
			$this->decorate(response: $existing)->getData()
		);
	}//end testAListAndAProblemDocumentAreUntouched()

	/**
	 * An empty body still becomes a problem document.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyBecomesAProblem(): void {
		$response = $this->decorate(response: new JSONResponse([], 403));

		$this->assertSame('Forbidden', $response->getData()['title']);
		$this->assertArrayNotHasKey('detail', $response->getData());
	}//end testAnEmptyBodyBecomesAProblem()

	/**
	 * A null body becomes a problem document; a request without a query string is its own instance.
	 *
	 * @return void
	 */
	public function testANullBodyBecomesAProblemWithTheWholeUriAsInstance(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn('/apps/openregister/api/registers/9');
		$request->method('getRequestUri')->willReturn('/index.php/apps/openregister/api/registers/9');
		$middleware = new ProblemDetailsMiddleware(request: $request, problems: new ProblemDetailsBuilder());

		$response = $middleware->afterController(controller: $this->createMock(Controller::class), methodName: 'show', response: new JSONResponse(null, 404));

		$this->assertSame(
			['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404, 'instance' => '/index.php/apps/openregister/api/registers/9'],
			$response->getData()
		);
	}//end testANullBodyBecomesAProblemWithTheWholeUriAsInstance()

	/**
	 * A response that is not JSON is left alone.
	 *
	 * @return void
	 */
	public function testANonJsonResponseIsUntouched(): void {
		$response = $this->decorate(response: new DataDisplayResponse('nope', 404, ['Content-Type' => 'text/plain']));

		$this->assertSame('text/plain', $response->getHeaders()['Content-Type']);
	}//end testANonJsonResponseIsUntouched()
	/**
	 * A refused webhook delivery never repeats the trigger token: its answers have no instance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-error-responses-never-echo-a-secret-bearing-path
	 */
	public function testAWebhookRefusalNeverEchoesItsToken(): void {
		$token = str_repeat('ab12', 8);
		foreach ([401 => 'Unauthorized', 404 => 'Not found', 413 => 'Too large'] as $status => $error) {
			$response = $this->decorate(
				response: new JSONResponse(['error' => $error], $status),
				path: '/apps/openregister/api/v1/flows/hooks/' . $token . '/issues'
			);

			$this->assertArrayNotHasKey('instance', $response->getData());
			$this->assertStringNotContainsString($token, (string)json_encode($response->getData()));
			$this->assertSame($status, $response->getData()['status']);
		}
	}//end testAWebhookRefusalNeverEchoesItsToken()

	/**
	 * A share link's error answer has no instance either.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-error-responses-never-echo-a-secret-bearing-path
	 */
	public function testAShareLinkErrorHasNoInstance(): void {
		$response = $this->decorate(response: new JSONResponse(['error' => 'Gone'], 410), path: '/apps/openregister/api/shared/s3cr3t');

		$this->assertArrayNotHasKey('instance', $response->getData());
		$this->assertStringNotContainsString('s3cr3t', (string)json_encode($response->getData()));
	}//end testAShareLinkErrorHasNoInstance()
}//end class
