<?php

/**
 * The request a metrics entry describes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\RequestMetricsRequest;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\RequestMetricsRequest::class)]
final class RequestMetricsRequestTest extends TestCase {

	/**
	 * The context names the request, its signed-in user and the route's register and schema, and
	 * leaves the query string out of the path.
	 *
	 * @return void
	 */
	public function testTheContextNamesTheRequestAndItsUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$subject = new RequestMetricsRequest(request: $this->request(params: ['register' => 'zaken', 'schema' => 7]), session: $session);

		$this->assertSame(
			[
				'request_id' => 'req-7',
				'user' => 'alice',
				'method' => 'POST',
				'path' => '/index.php/apps/openregister/api/objects/zaken/meldingen',
				'register' => 'zaken',
				'schema' => '7',
			],
			$subject->context()
		);
	}//end testTheContextNamesTheRequestAndItsUser()

	/**
	 * Without a session the user is null; an array, an empty string or an absent parameter
	 * is null, and a long one is cut at 64 characters.
	 *
	 * @return void
	 */
	public function testParametersThatAreNotShortScalarsAreLeftOutOrCut(): void {
		$subject = new RequestMetricsRequest(request: $this->request(params: ['register' => ['x'], 'schema' => str_repeat('s', 80)]));

		$context = $subject->context();

		$this->assertNull($context['user']);
		$this->assertNull($context['register']);
		$this->assertSame(str_repeat('s', 64), $context['schema']);

		$empty = new RequestMetricsRequest(request: $this->request(params: ['register' => '']));
		$this->assertNull($empty->context()['register']);
		$this->assertNull($empty->context()['schema']);
	}//end testParametersThatAreNotShortScalarsAreLeftOutOrCut()

	/**
	 * The method is the request's, and the route name is read only when it is a string.
	 *
	 * @return void
	 */
	public function testMethodAndRouteName(): void {
		$named = new RequestMetricsRequest(request: $this->request(params: ['_route' => 'openregister.objects.index']));
		$this->assertSame('POST', $named->method());
		$this->assertSame('openregister.objects.index', $named->routeName());

		$this->assertNull((new RequestMetricsRequest(request: $this->request(params: ['_route' => 12])))->routeName());
		$this->assertNull((new RequestMetricsRequest(request: $this->request(params: [])))->routeName());
	}//end testMethodAndRouteName()

	/**
	 * A POST request with these route parameters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getMethod')->willReturn('POST');
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));
		$request->method('getId')->willReturn('req-7');
		$request->method('getRequestUri')->willReturn('/index.php/apps/openregister/api/objects/zaken/meldingen?bsn=123456789');

		return $request;
	}//end request()
}//end class
