<?php

/**
 * FlowNodeSubjectGate: a direct node run's subject must exist and be updatable by the caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DsarCasePlatform;
use OCA\OpenRegister\Controller\Support\FlowNodeRunControllerServices;
use OCA\OpenRegister\Controller\Support\FlowNodeRunExecution;
use OCA\OpenRegister\Controller\Support\FlowNodeRunGraph;
use OCA\OpenRegister\Controller\Support\FlowNodeRunMappers;
use OCA\OpenRegister\Controller\Support\FlowNodeSubjectGate;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Flow\FlowLocatorInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowPublishedGraphInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunExecution::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunGraph::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DsarCasePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowNodeSubjectGate::class)]
final class FlowNodeSubjectGateTest extends TestCase {

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var PermissionHandlerInterface&MockObject */
	private PermissionHandlerInterface $permissions;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	private FlowNodeSubjectGate $gate;

	private const REF = ['uuid' => ' obj-1 ', 'register' => '3', 'schema' => '7'];

	/**
	 * The gate over mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$this->gate = new FlowNodeSubjectGate(new FlowNodeRunControllerServices(
			mappers: new FlowNodeRunMappers(schemas: $this->schemas),
			graph: new FlowNodeRunGraph(
				flows: $this->createMock(FlowServiceInterface::class),
				publishedGraphs: $this->createMock(FlowPublishedGraphInterface::class),
				subjects: $this->createMock(FlowLocatorInterface::class),
				nodes: $this->createMock(FlowNodeRegistryInterface::class),
			),
			execution: new FlowNodeRunExecution(
				runner: $this->createMock(FlowRunServiceInterface::class),
				objects: $this->objects,
				permissions: $this->permissions,
			),
			platform: new DsarCasePlatform(userSession: $this->userSession),
		));
	}//end setUp()

	/**
	 * The subject object, owned by bob, of schema 7.
	 *
	 * @return ObjectEntity
	 */
	private function subject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setSchema('7');
		$object->setRegister('3');
		$object->setOwner('bob');

		return $object;
	}//end subject()

	/**
	 * Sign alice in.
	 *
	 * @return void
	 */
	private function signInAlice(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
	}//end signInAlice()

	/**
	 * A reference missing any of uuid, register or schema is a 400 and nothing is loaded.
	 *
	 * @return void
	 */
	public function testAnIncompleteReferenceIsABadRequest(): void {
		$this->objects->expects($this->never())->method('find');

		foreach (['uuid', 'register', 'schema'] as $missing) {
			$ref = self::REF;
			$ref[$missing] = '  ';
			$result = $this->gate->resolveAuthorizedSubject($ref);

			$this->assertInstanceOf(JSONResponse::class, $result);
			$this->assertSame(400, $result->getStatus());
			$this->assertSame(['error' => 'A subject needs uuid, register and schema.'], $result->getData());
		}
	}//end testAnIncompleteReferenceIsABadRequest()

	/**
	 * An object that is not found, or whose lookup fails, is a 404.
	 *
	 * @return void
	 */
	public function testAMissingSubjectIsNotFound(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, $this->throwException(new RuntimeException('db')));

		foreach ([1, 2] as $_) {
			$result = $this->gate->resolveAuthorizedSubject(self::REF);
			$this->assertSame(404, $result->getStatus());
			$this->assertSame(['error' => 'No such object.'], $result->getData());
		}
	}//end testAMissingSubjectIsNotFound()

	/**
	 * A subject whose schema does not resolve is refused, never allowed.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaFailsClosed(): void {
		$this->objects->method('find')->willReturn($this->subject());
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$this->permissions->expects($this->never())->method('hasPermission');

		$result = $this->gate->resolveAuthorizedSubject(self::REF);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame(['error' => "The subject's schema could not be resolved."], $result->getData());
	}//end testAnUnresolvableSchemaFailsClosed()

	/**
	 * A caller without update permission is refused.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotUpdateIsRefused(): void {
		$this->signInAlice();
		$this->objects->method('find')->willReturn($this->subject());
		$this->schemas->method('find')->willReturn(new Schema());
		$this->permissions->method('hasPermission')->willReturn(false);

		$result = $this->gate->resolveAuthorizedSubject(self::REF);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame(['error' => 'You do not have permission to act on this object.'], $result->getData());
	}//end testACallerWhoMayNotUpdateIsRefused()

	/**
	 * An updatable subject is returned with its trimmed reference; the load is unaudited and RBAC-free,
	 * and the update permission is asked for the caller against the object's owner.
	 *
	 * @return void
	 */
	public function testAnUpdatableSubjectIsReturned(): void {
		$this->signInAlice();
		$subject = $this->subject();
		$schema = new Schema();
		$this->objects->expects($this->once())->method('find')->with(
			'obj-1',
			$this->callback(static fn (ObjectFindOptions $options): bool => $options->register === '3' && $options->schema === '7' && $options->audit === false),
			false,
			true
		)->willReturn($subject);
		$this->schemas->expects($this->once())->method('find')->with('7', [], false, false)->willReturn($schema);
		$this->permissions->expects($this->once())->method('hasPermission')->with(
			$this->callback(static fn (PermissionAsk $ask): bool => $ask->schema === $schema && $ask->action === 'update'
				&& $ask->userId === 'alice' && $ask->objectOwner === 'bob' && $ask->object === $subject),
			true
		)->willReturn(true);

		$result = $this->gate->resolveAuthorizedSubject(self::REF);

		$this->assertSame(['object' => $subject, 'ref' => ['uuid' => 'obj-1', 'register' => '3', 'schema' => '7']], $result);
	}//end testAnUpdatableSubjectIsReturned()

	/**
	 * The caller's uid, or null without a session.
	 *
	 * @return void
	 */
	public function testCallerUid(): void {
		$this->assertNull($this->gate->callerUid());

		$this->signInAlice();
		$this->assertSame('alice', $this->gate->callerUid());
	}//end testCallerUid()
}//end class
