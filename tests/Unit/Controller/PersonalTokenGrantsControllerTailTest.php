<?php

/**
 * Tail tests for PersonalTokenGrantsController: an unreadable stored grant, and a preview without the access gate.
 *
 * A stored grant the store cannot read is answered as no grant (`readable: false`),
 * never echoed back. A preview on an instance without the object access gate
 * cannot read the object, so it answers 404 like an unreadable object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\PersonalTokenGrantsController;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantCallers;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantIssuing;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantPreviewing;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantsServices;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Authorization\TokenGrantCeiling;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenActor;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantBinder;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(PersonalTokenGrantsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantCeilingCheck::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantPreviewer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantView::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantWriter::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenPasswordResolver::class)]
#[UsesClass(PersonalTokenGrantsServices::class)]
#[UsesClass(PersonalTokenActor::class)]
#[UsesClass(TokenGrantCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantCallers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantIssuing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantPreviewing::class)]
final class PersonalTokenGrantsControllerTailTest extends TestCase {

	private function controller(PersonalTokenGrantStore $store, array $params = []): PersonalTokenGrantsController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

		$services = new PersonalTokenGrantsServices(
			store: $store,
			callers: new PersonalTokenGrantCallers(binder: $this->createMock(PersonalTokenGrantBinder::class), source: $this->createMock(TokenGrantSource::class)),
			issuing: new PersonalTokenGrantIssuing(validator: $this->createMock(TokenGrantValidator::class), catalogue: $this->createMock(PermissionCatalogueInterface::class))
		);

		return new PersonalTokenGrantsController($request, $session, $services, new TokenGrantCeiling());
	}

	public function testAnUnreadableStoredGrantIsAnsweredAsNoGrant(): void {
		$store = $this->createMock(PersonalTokenGrantStore::class);
		$store->method('read')->with('alice', '42')->willReturn(['grant' => false, 'label' => 'CI token', 'issuedBy' => 'alice']);

		$response = $this->controller($store)->show('42');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertNull($data['grant']);
		$this->assertFalse($data['readable']);
		$this->assertSame('alice', $data['issuedBy']);
	}

	public function testAPreviewWithoutTheObjectAccessGateIsNotFound(): void {
		$params = [
			TokenGrant::KEY => ['verbs' => ['read'], 'schemas' => ['case'], 'expiresAt' => (new \DateTimeImmutable('+30 days'))->format(DATE_ATOM)],
			'register' => 'zaken',
			'schema' => 'case',
			'object' => 'obj-1',
		];

		$response = $this->controller($this->createMock(PersonalTokenGrantStore::class), $params)->preview();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}
}
