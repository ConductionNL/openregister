<?php

/**
 * The object deny endpoint: PUT /api/objects/{register}/{schema}/{id}/deny.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectSharingController;
use OCA\OpenRegister\Controller\Support\ObjectSharingControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectSharingGranter;
use OCA\OpenRegister\Controller\Support\ObjectSharingReads;
use OCA\OpenRegister\Controller\Support\ObjectSharingStores;
use OCA\OpenRegister\Controller\Support\ObjectSharingTargets;
use OCA\OpenRegister\Controller\Support\ObjectSharingWrites;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Rbac\AuthorizationAssignment;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\InheritedGrantLister;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectDenyWriter;
use OCA\OpenRegister\Service\Rbac\ObjectGrantRecords;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectSharingContext;
use OCA\OpenRegister\Service\Rbac\ObjectSharingService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\MapperBackedSchemaCatalog;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Who may replace an object's own deny list, and what the endpoint answers.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectSharingController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGrantCeilingCheck::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationAssignment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectDenyWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectGrantRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingContext::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\HiddenObjectAnswer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingGranter::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingReads::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingStores::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingTargets::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectSharingWrites::class)]
final class ObjectSharingControllerDenyTest extends TestCase {

	private const UUID = '11111111-1111-4111-8111-111111111111';

	/**
	 * Authorization blocks the writer stored.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $written = [];

	public function testTheOwnerReplacesTheDenyList(): void {
		$response = $this->controller(['deny' => ['read' => ['stagiairs']]], 'anna', $this->object())->setDeny('zaken', 'zaak', self::UUID);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['deny' => ['read' => ['stagiairs']]], $response->getData());
		$this->assertSame([['deny' => ['read' => ['stagiairs']]]], $this->written);
	}

	public function testSomeoneElseIsRefusedAndNothingIsWritten(): void {
		$response = $this->controller(['deny' => ['read' => ['stagiairs']]], 'bob', $this->object())->setDeny('zaken', 'zaak', self::UUID);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame([], $this->written);
	}

	public function testAMalformedListIsABadRequest(): void {
		$response = $this->controller(['deny' => ['read' => [42]]], 'anna', $this->object())->setDeny('zaken', 'zaak', self::UUID);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame([], $this->written);
	}

	public function testWithoutADenyListTheRequestIsRefused(): void {
		$response = $this->controller(['deny' => 'read'], 'anna', $this->object())->setDeny('zaken', 'zaak', self::UUID);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'A deny list is required: {"deny": {"read": ["group"]}}'], $response->getData());
	}

	public function testWithoutTheDenyWriterWiredTheRequestIsRefused(): void {
		$response = $this->controller(['deny' => ['read' => ['stagiairs']]], 'anna', $this->object(), false)->setDeny('zaken', 'zaak', self::UUID);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame([], $this->written);
	}

	public function testAnUnreadableObjectIsNotFoundBeforeAnyWrite(): void {
		$response = $this->controller(['deny' => ['read' => ['stagiairs']]], 'anna', null)->setDeny('zaken', 'zaak', self::UUID);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame([], $this->written);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setOwner('anna');

		return $object;
	}

	/**
	 * The controller with the real deny writer over a recording authorization writer.
	 *
	 * @param array<string,mixed> $params  The request parameters.
	 * @param string              $caller  The signed-in user.
	 * @param ObjectEntity|null   $object  The object the resolver answers, or null when it may not be read.
	 * @param bool                $withDeny Whether the deny writer is wired.
	 *
	 * @return ObjectSharingController
	 */
	private function controller(array $params, string $caller, ?ObjectEntity $object, bool $withDeny = true): ObjectSharingController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('getObject')->willReturn($object);
		$objects->method('getRegister')->willReturn(4);
		$objects->method('getSchema')->willReturn(9);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$denies = null;
		if ($withDeny === true) {
			$denies = $this->denyWriter($caller);
		}

		return new ObjectSharingController(
			request: $request,
			services: new ObjectSharingControllerServices(
				reads: new ObjectSharingReads(
					targets: new ObjectSharingTargets(
						objectService: $objects,
						catalog: new MapperBackedSchemaCatalog(registers: $registers, schemas: $schemas)
					),
					logger: new NullLogger()
				),
				writes: new ObjectSharingWrites(
					stores: new ObjectSharingStores(
						sharing: $this->createMock(ObjectSharingService::class),
						denies: $denies
					),
					granter: new ObjectSharingGranter()
				)
			)
		);
	}

	private function denyWriter(string $caller): ObjectDenyWriter {
		$users = [];
		foreach (['anna', 'bob'] as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[$uid] = $user;
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($users[$caller]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$groups->method('isAdmin')->willReturn(false);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));

		$authorizationWriter = $this->createMock(ObjectAuthorizationWriter::class);
		$authorizationWriter->method('writeAuthorizationBlock')->willReturnCallback(
			function (RegisterSchema $table, AuthorizationAssignment $assignment): void {
				$this->written[] = $assignment->block;
			}
		);

		return new ObjectDenyWriter(
			records: new ObjectGrantRecords(
				authorizationWriter: $authorizationWriter,
				scopeResolver: new ObjectScopeResolver(),
				grantResolver: $this->createMock(ObjectGrantResolver::class),
				inheritedGrants: $this->createMock(InheritedGrantLister::class)
			),
			context: new ObjectSharingContext(userSession: $session, groupManager: $groups, logger: new NullLogger()),
			denies: new DenyResolver(),
			users: $userManager
		);
	}
}
