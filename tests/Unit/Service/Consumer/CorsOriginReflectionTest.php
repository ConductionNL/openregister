<?php

/**
 * Unit tests for CorsOriginReflection
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OC\AppFramework\Middleware\Security\Exceptions\SecurityException;
use OCA\OpenRegister\Service\Consumer\CorsOriginReflection;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The request's Origin is reflected, unless the response allows credentials.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-3/tasks.md#task-5
 */
#[CoversClass(CorsOriginReflection::class)]
class CorsOriginReflectionTest extends TestCase {

	public function testTheOriginIsReflected(): void {
		$response = (new CorsOriginReflection())->apply(request: $this->request(origin: 'https://example.org'), response: new Response());

		$this->assertSame('https://example.org', $response->getHeaders()['Access-Control-Allow-Origin']);
	}

	public function testARequestWithoutOriginGetsNoHeader(): void {
		$response = (new CorsOriginReflection())->apply(request: $this->request(origin: ''), response: new Response());

		$this->assertArrayNotHasKey('Access-Control-Allow-Origin', $response->getHeaders());
	}

	public function testAResponseAllowingCredentialsIsRefused(): void {
		$response = new Response();
		$response->addHeader('Access-Control-Allow-Credentials', ' TRUE ');

		$this->expectException(SecurityException::class);
		(new CorsOriginReflection())->apply(request: $this->request(origin: 'https://example.org'), response: $response);
	}

	public function testCredentialsSetToFalseAreAllowed(): void {
		$response = new Response();
		$response->addHeader('Access-Control-Allow-Credentials', 'false');

		$result = (new CorsOriginReflection())->apply(request: $this->request(origin: 'https://example.org'), response: $response);

		$this->assertSame('https://example.org', $result->getHeaders()['Access-Control-Allow-Origin']);
	}

	/**
	 * A request carrying the given Origin header.
	 *
	 * @param string $origin The Origin, '' for none.
	 *
	 * @return IRequest
	 */
	private function request(string $origin): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->with('Origin')->willReturn($origin);

		return $request;
	}
}//end class
