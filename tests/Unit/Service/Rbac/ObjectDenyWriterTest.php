<?php

/**
 * An object's own deny list: written by its owner or an administrator, never
 * reaching the owner, checked like a schema block, and audited.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Rbac\AuthorizationAssignment;
use OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\Rbac\InheritedGrantLister;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectDenyWriter;
use OCA\OpenRegister\Service\Rbac\ObjectGrantRecords;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectSharingContext;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectDenyWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationAssignment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectGrantRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyCollision::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ObjectDenyWriterTest extends TestCase {

	/**
	 * The blocks written, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * The deny changes audited, in order.
	 *
	 * @var array<int, array{0: array, 1: array}>
	 */
	private array $audited = [];

	public function testTheOwnerDeniesAGroupAndTheRestOfTheBlockStays(): void {
		$object = $this->object(block: ['scope' => 'organisation']);

		$stored = $this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $object, deny: ['read' => ['waarnemers', 'waarnemers']]);

		$this->assertSame(['read' => ['waarnemers']], $stored);
		$this->assertSame([['scope' => 'organisation', 'deny' => ['read' => ['waarnemers']]]], $this->written);
		$this->assertSame([[[], ['read' => ['waarnemers']]]], $this->audited);
	}//end testTheOwnerDeniesAGroupAndTheRestOfTheBlockStays()

	public function testSomebodyElseIsRefusedAndNothingIsWritten(): void {
		try {
			$this->writer(caller: 'bob')->setDeny(table: $this->table(), object: $this->object(block: []), deny: ['read' => ['waarnemers']]);
			$this->fail('A caller who is neither owner nor administrator wrote a deny.');
		} catch (NotAuthorizedException) {
			$this->assertSame([], $this->written);
		}
	}//end testSomebodyElseIsRefusedAndNothingIsWritten()

	public function testADenyReachingTheOwnerThroughAnyoneSignedInIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('reaches the owner through "authenticated"');

		$this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $this->object(block: []), deny: ['read' => ['authenticated']]);
	}//end testADenyReachingTheOwnerThroughAnyoneSignedInIsRefused()

	public function testADenyReachingTheOwnerThroughTheirGroupIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('reaches the owner through "behandelaars"');

		$this->writer(caller: 'admin')->setDeny(table: $this->table(), object: $this->object(block: []), deny: ['update' => ['behandelaars']]);
	}//end testADenyReachingTheOwnerThroughTheirGroupIsRefused()

	public function testAListThatIsNoListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $this->object(block: []), deny: ['read' => 'waarnemers']);
	}//end testAListThatIsNoListIsRefused()

	public function testAVerbThatIsNoVerbIsRefusedBeforeAnythingIsWritten(): void {
		foreach ([['read' => ['waarnemers'], 0 => ['stagiairs']], ['lees mee' => ['waarnemers']]] as $deny) {
			try {
				$this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $this->object(block: []), deny: $deny);
				$this->fail('A deny without a verb was written.');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('A deny names a verb such as "read" for each list of principals', $e->getMessage());
			}
		}

		$this->assertSame([], $this->written);
	}//end testAVerbThatIsNoVerbIsRefusedBeforeAnythingIsWritten()

	public function testAPrincipalThatIsNoNameIsRefused(): void {
		foreach ([['waarnemers', '  '], ['waarnemers', 7]] as $principals) {
			try {
				$this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $this->object(block: []), deny: ['read' => $principals]);
				$this->fail('A deny naming no principal was written.');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('The deny of "read" names a principal that is not a name', $e->getMessage());
			}
		}

		$this->assertSame([], $this->written);
	}//end testAPrincipalThatIsNoNameIsRefused()

	public function testAStoredDenyThatIsNoListCountsAsNoneAndIsReplaced(): void {
		$object = $this->object(block: ['scope' => 'organisation', 'deny' => 'waarnemers']);

		$this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $object, deny: ['read' => ['waarnemers']]);

		$this->assertSame([['scope' => 'organisation', 'deny' => ['read' => ['waarnemers']]]], $this->written);
		$this->assertSame([[[], ['read' => ['waarnemers']]]], $this->audited);
	}//end testAStoredDenyThatIsNoListCountsAsNoneAndIsReplaced()

	public function testAGrantAndADenyOfOneVerbForOnePrincipalIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$object = $this->object(block: ['read' => ['waarnemers']]);

		$this->writer(caller: 'anna')->setDeny(table: $this->table(), object: $object, deny: ['read' => ['waarnemers']]);
	}//end testAGrantAndADenyOfOneVerbForOnePrincipalIsRefused()

	public function testAnEmptyListRemovesTheDeny(): void {
		$object = $this->object(block: ['scope' => 'private', 'deny' => ['read' => ['waarnemers']]]);

		$stored = $this->writer(caller: 'admin')->setDeny(table: $this->table(), object: $object, deny: []);

		$this->assertSame([], $stored);
		$this->assertSame([['scope' => 'private']], $this->written);
		$this->assertSame([[['read' => ['waarnemers']], []]], $this->audited);
	}//end testAnEmptyListRemovesTheDeny()

	/**
	 * An object owned by anna, who is in the group `behandelaars`.
	 *
	 * @param array<string, mixed> $block The object's authorization block.
	 *
	 * @return ObjectEntity
	 */
	private function object(array $block): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-1');
		$object->setOwner('anna');
		$object->setAuthorization($block);

		return $object;
	}//end object()

	/**
	 * A register and schema to write into.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		return new RegisterSchema(register: new Register(), schema: new Schema());
	}//end table()

	/**
	 * The writer as one caller: anna (the owner), bob (nobody) or admin.
	 *
	 * @param string $caller The caller's uid.
	 *
	 * @return ObjectDenyWriter
	 */
	private function writer(string $caller): ObjectDenyWriter {
		$users = [];
		foreach (['anna', 'bob', 'admin'] as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[$uid] = $user;
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($users[$caller]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturnCallback(
			static fn (IUser $user): array => ['anna' => ['behandelaars'], 'bob' => [], 'admin' => ['admin']][$user->getUID()]
		);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));

		$authorizationWriter = $this->createMock(ObjectAuthorizationWriter::class);
		$authorizationWriter->method('writeAuthorizationBlock')->willReturnCallback(
			function (RegisterSchema $table, AuthorizationAssignment $assignment): void {
				$this->written[] = $assignment->block;
			}
		);
		$auditor = $this->createMock(GrantChangeAuditor::class);
		$auditor->method('recordDeny')->willReturnCallback(
			function (ObjectEntity $object, array $before, array $after): void {
				$this->audited[] = [$before, $after];
			}
		);

		return new ObjectDenyWriter(
			records: new ObjectGrantRecords(
				authorizationWriter: $authorizationWriter,
				scopeResolver: new ObjectScopeResolver(),
				grantResolver: $this->createMock(ObjectGrantResolver::class),
				inheritedGrants: $this->createMock(InheritedGrantLister::class)
			),
			context: new ObjectSharingContext(userSession: $session, groupManager: $groups, logger: new NullLogger(), auditor: $auditor),
			validator: new AuthorizationDenyValidator(denyResolver: new DenyResolver()),
			denies: new DenyResolver(),
			users: $userManager
		);
	}//end writer()
}//end class
