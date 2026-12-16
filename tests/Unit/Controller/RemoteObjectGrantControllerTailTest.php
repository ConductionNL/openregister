<?php

/**
 * Tail tests for RemoteObjectGrantController::show(): one incoming remote object for the signed-in caller.
 *
 * Without a session the answer is 401 and nothing is read; a share that is the
 * caller's answers the row read from its origin.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(RemoteObjectGrantController::class)]
final class RemoteObjectGrantControllerTailTest extends TestCase {

	private function controller(RemoteSharedObjects $incoming, ?string $uid): RemoteObjectGrantController {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new RemoteObjectGrantController($this->createMock(IRequest::class), $this->createMock(RemoteGrantObjectReader::class), $incoming, $session);
	}

	public function testOneRemoteObjectNeedsASession(): void {
		$incoming = $this->createMock(RemoteSharedObjects::class);
		$incoming->expects($this->never())->method('one');

		$response = $this->controller($incoming, null)->show(7);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Unauthorized'], $response->getData());
	}

	public function testTheCallersShareAnswersItsRow(): void {
		$row = ['id' => 7, 'origin' => 'https://a.example', 'object' => ['title' => 'Besluit']];
		$incoming = $this->createMock(RemoteSharedObjects::class);
		$incoming->expects($this->once())->method('one')->with('bob', 7)->willReturn($row);

		$response = $this->controller($incoming, 'bob')->show(7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($row, $response->getData());
	}
}
