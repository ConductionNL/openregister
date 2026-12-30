<?php

/**
 * CredentialShareGrantMigration: the empty answers and a revoke that fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Contract\RegisterSchemaSlugs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\CredentialGrantPass::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
final class CredentialShareGrantMigrationEdgeTest extends TestCase {

	/**
	 * The migration over the given doubles.
	 *
	 * @param ObjectOperationsInterface|null     $objects The object operations
	 * @param ObjectSharingServiceInterface|null $sharing The sharing service
	 * @param IUserManager|null                  $users   The user manager
	 *
	 * @return CredentialShareGrantMigration
	 */
	private function migration(
		?ObjectOperationsInterface $objects=null,
		?ObjectSharingServiceInterface $sharing=null,
		?IUserManager $users=null
	): CredentialShareGrantMigration {
		return new CredentialShareGrantMigration(
			($objects ?? $this->createMock(ObjectOperationsInterface::class)),
			($sharing ?? $this->createMock(ObjectSharingServiceInterface::class)),
			$this->createMock(IUserSession::class),
			($users ?? $this->createMock(IUserManager::class))
		);
	}//end migration()

	/**
	 * With nobody signed in there is nothing to refuse.
	 *
	 * @return void
	 */
	public function testNoRefusalWithoutASignedInUser(): void {
		$this->assertSame('', $this->migration()->refusal());
	}//end testNoRefusalWithoutASignedInUser()

	/**
	 * A search answering a count lists no credentials.
	 *
	 * @return void
	 */
	public function testACountAnswerListsNoCredentials(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willReturn(3);

		$this->assertSame([], $this->migration(objects: $objects)->credentials());
	}//end testACountAnswerListsNoCredentials()

	/**
	 * A credential without a share list migrates nothing and asks for no owner.
	 *
	 * @return void
	 */
	public function testACredentialWithoutAShareListMigratesNothing(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('get');

		$credential = new ObjectEntity();
		$credential->setObject(['name' => 'key']);

		$this->assertSame([], $this->migration(users: $users)->migrate($credential, true));
	}//end testACredentialWithoutAShareListMigratesNothing()

	/**
	 * A credential without an owner has nothing to roll back.
	 *
	 * @return void
	 */
	public function testACredentialWithoutAnOwnerRollsBackNothing(): void {
		$sharing = $this->createMock(ObjectSharingServiceInterface::class);
		$sharing->expects($this->never())->method('listGrants');

		$this->assertSame([], $this->migration(sharing: $sharing)->rollBack(new ObjectEntity(), true));
	}//end testACredentialWithoutAnOwnerRollsBackNothing()

	/**
	 * A revoke that throws is reported as failed with its reason.
	 *
	 * @return void
	 */
	public function testAFailedRevokeIsReported(): void {
		$credential = new ObjectEntity();
		$sharing    = $this->createMock(ObjectSharingServiceInterface::class);
		$sharing->expects($this->once())->method('revoke')
			->with($this->identicalTo($credential), 'ocinternal:12')
			->willThrowException(new RuntimeException('share gone'));

		$outcome = (new \ReflectionMethod(CredentialShareGrantMigration::class, 'revokeOne'))
			->invoke($this->migration(sharing: $sharing), $credential, 'ocinternal:12');

		$this->assertSame('failed: share gone', $outcome);
	}//end testAFailedRevokeIsReported()
}//end class
