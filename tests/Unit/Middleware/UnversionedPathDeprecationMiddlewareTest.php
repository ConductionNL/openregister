<?php

/**
 * UnversionedPathDeprecationMiddlewareTest: an unversioned API path keeps
 * answering and says which path replaces it.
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

use OCA\OpenRegister\Middleware\Support\ApiPathAliases;
use OCA\OpenRegister\Middleware\UnversionedPathDeprecationMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\UnversionedPathDeprecationMiddleware::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
class UnversionedPathDeprecationMiddlewareTest extends TestCase {

	/**
	 * The headers of a response after the middleware, for a request on a path.
	 *
	 * @param string            $path     The path info.
	 * @param JSONResponse|null $response The controller's response, or a plain one.
	 *
	 * @return array<string, string> The response headers.
	 */
	private function headersFor(string $path, ?JSONResponse $response=null): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRequestUri')->willReturn('/index.php' . $path . '?_limit=5');

		$response = (new UnversionedPathDeprecationMiddleware(request: $request))->afterController(
			controller: $this->createMock(Controller::class),
			methodName: 'index',
			response: ($response ?? new JSONResponse(data: ['ok' => true]))
		);

		return $response->getHeaders();
	}//end headersFor()

	/**
	 * An unversioned API path is marked deprecated and links its successor.
	 *
	 * @return void
	 */
	public function testAnUnversionedPathIsDeprecated(): void {
		$headers = $this->headersFor(path: '/apps/openregister/api/objects/a/b/c/filesMultipart');

		$this->assertSame('@1794441600', $headers['Deprecation']);
		$this->assertSame(
			'</index.php/apps/openregister/api/v1/objects/a/b/c/files-multipart>; rel="successor-version"',
			$headers['Link']
		);
		$this->assertSame('Mon, 01 Mar 2027 00:00:00 GMT', $headers['Sunset']);
	}//end testAnUnversionedPathIsDeprecated()

	/**
	 * The sunset is a valid RFC 8594 HTTP-date for 1 March 2027.
	 *
	 * @return void
	 */
	public function testTheSunsetIsTheFirstOfMarch2027(): void {
		$sunset = \DateTimeImmutable::createFromFormat(format: \DateTimeInterface::RFC7231, datetime: ApiPathAliases::SUNSET);

		$this->assertNotFalse($sunset);
		$this->assertSame('2027-03-01T00:00:00+00:00', $sunset->format(format: \DateTimeInterface::ATOM));
	}//end testTheSunsetIsTheFirstOfMarch2027()

	/**
	 * A versioned path, a protocol path and a page are not marked.
	 *
	 * @return void
	 */
	public function testOtherPathsAreNotMarked(): void {
		foreach (['/apps/openregister/api/v1/objects/a/b', '/apps/openregister/api/mcp', '/apps/openregister/registers', ''] as $path) {
			$headers = $this->headersFor(path: $path);
			$this->assertArrayNotHasKey('Deprecation', $headers, $path);
			$this->assertArrayNotHasKey('Sunset', $headers, $path);
		}
	}//end testOtherPathsAreNotMarked()

	/**
	 * A response the controller already marked deprecated keeps its own successor.
	 *
	 * @return void
	 */
	public function testAControllerSetSuccessorIsKept(): void {
		$response = new JSONResponse(data: ['ok' => true]);
		$response->addHeader('Deprecation', 'true');
		$response->addHeader('Link', '</apps/openregister/api/objects/a/b/c/watch>; rel="successor-version"');

		$headers = $this->headersFor(path: '/apps/openregister/api/objects/a/b/c/favourite', response: $response);

		$this->assertSame('true', $headers['Deprecation']);
		$this->assertSame('</apps/openregister/api/objects/a/b/c/watch>; rel="successor-version"', $headers['Link']);
		$this->assertSame('Mon, 01 Mar 2027 00:00:00 GMT', $headers['Sunset']);
	}//end testAControllerSetSuccessorIsKept()

	/**
	 * A sunset the controller set itself is kept.
	 *
	 * @return void
	 */
	public function testAControllerSetSunsetIsKept(): void {
		$response = new JSONResponse(data: ['ok' => true]);
		$response->addHeader('Sunset', 'Fri, 01 Jan 2027 00:00:00 GMT');

		$headers = $this->headersFor(path: '/apps/openregister/api/objects/a/b', response: $response);

		$this->assertSame('Fri, 01 Jan 2027 00:00:00 GMT', $headers['Sunset']);
		$this->assertSame('@1794441600', $headers['Deprecation']);
	}//end testAControllerSetSunsetIsKept()

	/**
	 * When the request URI does not carry the path info, the successor link has no front-controller prefix.
	 *
	 * @return void
	 */
	public function testAUriWithoutThePathLinksTheBareSuccessor(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getPathInfo')->willReturn('/apps/openregister/api/registers/1');
		$request->method('getRequestUri')->willReturn('/rewritten/elsewhere');

		$headers = (new UnversionedPathDeprecationMiddleware(request: $request))->afterController(
			controller: $this->createMock(originalClassName: Controller::class),
			methodName: 'show',
			response: new JSONResponse(data: ['ok' => true])
		)->getHeaders();

		$this->assertSame(expected: '</apps/openregister/api/v1/registers/1>; rel="successor-version"', actual: $headers['Link']);
	}//end testAUriWithoutThePathLinksTheBareSuccessor()
}//end class
