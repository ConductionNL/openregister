<?php

/**
 * The origin answers a refused token with a throttled 404; the receiving side needs a session.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\RemoteObjectGrantController;
use OCA\OpenRegister\Service\Rbac\RemoteGrantObjectReader;
use OCA\OpenRegister\Service\Rbac\RemoteSharedObjects;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\RemoteObjectGrantController::class)]
class RemoteObjectGrantControllerTest extends TestCase {

	private function controller(RemoteGrantObjectReader $origin, RemoteSharedObjects $incoming, ?string $uid = null, string $token = ''): RemoteObjectGrantController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->with(RemoteSharedObjects::TOKEN_HEADER)->willReturn($token);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new RemoteObjectGrantController($request, $origin, $incoming, $session);
	}

	public function testTheOriginServesTheObjectForAValidToken(): void {
		$origin = $this->createMock(RemoteGrantObjectReader::class);
		$origin->method('read')->with('tok')->willReturn(['object' => ['id' => 'x'], 'permissions' => 1, 'grantee' => 'bob@b']);

		$response = $this->controller($origin, $this->createMock(RemoteSharedObjects::class), token: 'tok')->object();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'x'], $response->getData()['object']);
		$this->assertFalse($response->isThrottled());
	}

	public function testARefusedTokenIsAThrottled404(): void {
		$origin = $this->createMock(RemoteGrantObjectReader::class);
		$origin->method('read')->willReturn(null);

		$response = $this->controller($origin, $this->createMock(RemoteSharedObjects::class), token: 'bad')->object();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertTrue($response->isThrottled());
	}

	public function testTheListNeedsASession(): void {
		$incoming = $this->createMock(RemoteSharedObjects::class);
		$incoming->expects($this->never())->method('forUser');

		$response = $this->controller($this->createMock(RemoteGrantObjectReader::class), $incoming)->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testTheListIsTheCallersRemoteObjects(): void {
		$incoming = $this->createMock(RemoteSharedObjects::class);
		$incoming->method('forUser')->with('bob')->willReturn([['id' => 'x']]);

		$response = $this->controller($this->createMock(RemoteGrantObjectReader::class), $incoming, 'bob')->index();

		$this->assertSame(['results' => [['id' => 'x']], 'total' => 1], $response->getData());
	}

	public function testOneThatIsNotTheCallersIs404(): void {
		$incoming = $this->createMock(RemoteSharedObjects::class);
		$incoming->method('one')->with('bob', 9)->willReturn(null);

		$response = $this->controller($this->createMock(RemoteGrantObjectReader::class), $incoming, 'bob')->show(9);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}
}
