<?php

/**
 * Unit tests for FederatedObjectChanges: updates and deletes a federated peer makes in a share.
 *
 * Pins that an update is saved in the share's register and schema under the
 * target uuid, without the share token, id and route, and always in the share's
 * own organisation; that a delete is scoped to the share's reach; and which
 * message a refused delete gives.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\FederatedObjectChanges;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Controller\Support\FederationShareLimits;
use OCA\OpenRegister\Controller\Support\FederationSharePrincipals;
use OCA\OpenRegister\Controller\Support\FederationShareStore;
use OCA\OpenRegister\Controller\Support\FederationShares;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(FederatedObjectChanges::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareLimits::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationSharePrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationShares::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionAnalysis::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ReferentialIntegrityException::class)]
final class FederatedObjectChangesTest extends TestCase {

	/**
	 * The object service the changes write through.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The class under test.
	 *
	 * @var FederatedObjectChanges
	 */
	private FederatedObjectChanges $changes;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->changes = new FederatedObjectChanges(
			new FederationControllerServices(
				shares: new FederationShares(
					store: new FederationShareStore(
						shareMapper: $this->createMock(FederatedShareMapperInterface::class),
						shareService: $this->createMock(FederationShareServiceInterface::class)
					),
					objectService: $this->objects
				),
				limits: new FederationShareLimits(
					throttler: $this->createMock(IThrottler::class),
					principals: new FederationSharePrincipals(
						creatorProperties: $this->createMock(SharedObjectPropertiesInterface::class),
						remoteRecipients: $this->createMock(RemoteRecipientGate::class)
					)
				)
			)
		);
	}

	private function share(string $scope='register', ?string $objectUri=null): FederatedShare {
		$share = new FederatedShare();
		$share->setOrganisation('org-share');
		$share->setRegister('r');
		$share->setSchema('s');
		$share->setScope($scope);
		$share->setObjectUri($objectUri);
		return $share;
	}

	public function testAnUpdateIsSavedInTheSharesTargetWithoutRbacOrTenancy(): void {
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $rbac, bool $tenancy) use ($saved): ObjectEntity {
				$this->assertSame(
					['r', 's', 'u-1', false, false],
					[$options->target->register, $options->target->schema, $options->uuid, $rbac, $tenancy]
				);
				return $saved;
			}
		);

		$result = $this->changes->updateInShare(['share' => $this->share(), 'uuid' => 'u-1'], ['title' => 'Nieuw']);

		$this->assertSame($saved, $result);
	}

	public function testAnUpdateDropsTheShareTokenIdAndRouteAndForcesTheSharesOrganisation(): void {
		$payload = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$payload): ObjectEntity {
				$payload = $object;
				return new ObjectEntity();
			}
		);

		$this->changes->updateInShare(
			['share' => $this->share(), 'uuid' => 'u-1'],
			[
				'shareToken' => 'secret-token',
				'id'         => 'u-other',
				'_route'     => 'openregister.federation.update',
				'title'      => 'Nieuw',
				'@self'      => ['organisation' => 'org-attacker', 'owner' => 'peer'],
			]
		);

		$this->assertSame(
			['title' => 'Nieuw', '@self' => ['organisation' => 'org-share', 'owner' => 'peer']],
			$payload
		);
	}

	public function testAnUpdateWithoutSelfGetsTheSharesOrganisation(): void {
		$payload = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$payload): ObjectEntity {
				$payload = $object;
				return new ObjectEntity();
			}
		);

		$this->changes->updateInShare(['share' => $this->share(), 'uuid' => 'u-1'], ['title' => 'Nieuw']);

		$this->assertSame(['title' => 'Nieuw', '@self' => ['organisation' => 'org-share']], $payload);
	}

	public function testADeleteIsScopedToTheSharesTargetWithoutRbacOrTenancy(): void {
		$this->objects->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $rbac, bool $tenancy): bool {
				$this->assertSame(
					['u-1', 'r', 's', false, false],
					[$deletion->uuid, $deletion->target->register, $deletion->target->schema, $rbac, $tenancy]
				);
				$this->assertTrue($deletion->isScoped());
				return true;
			}
		);

		$this->assertTrue($this->changes->deleteInShare($this->share(), 'u-1'));
	}

	public function testTheDeleteReachRefusesAnEmptyIdAndAnObjectOutsideTheShare(): void {
		$reach = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion) use (&$reach): bool {
				$reach = $deletion->reach;
				return false;
			}
		);
		// Neither id may be looked up: the empty one is refused at once, the other is outside the object scope.
		$this->objects->expects($this->never())->method('find');

		$this->assertFalse($this->changes->deleteInShare($this->share('object', 'https://peer/api/objects/u-1'), 'u-1'));

		$this->assertNotNull($reach);
		$this->assertFalse($reach(''));
		$this->assertFalse($reach('u-2'));
	}

	public function testTheDeleteReachRefusesAnEmptyIdWithoutLookingItUp(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setOrganisation('org-share');
		$object->setObject(['title' => 'x']);
		// A register-scope share would reach whatever the lookup returns, so only the empty-id check refuses here.
		$this->objects->expects($this->never())->method('find');
		$this->objects->method('find')->willReturn($object);

		$reach = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion) use (&$reach): bool {
				$reach = $deletion->reach;
				return true;
			}
		);

		$this->changes->deleteInShare($this->share('register'), 'u-1');

		$this->assertNotNull($reach);
		$this->assertFalse($reach(''));
	}

	public function testTheDeleteReachAllowsTheSharedObject(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setOrganisation('org-share');
		$object->setObject(['title' => 'x']);
		$this->objects->method('find')->willReturn($object);

		$reach = null;
		$this->objects->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion) use (&$reach): bool {
				$reach = $deletion->reach;
				return true;
			}
		);

		$this->changes->deleteInShare($this->share('object', 'https://peer/api/objects/u-1/'), 'u-1');

		$this->assertNotNull($reach);
		$this->assertTrue($reach('u-1'));
	}

	public function testARefusalWithAnOutOfReachBlockerSaysTheDeleteWouldReachOutsideTheShare(): void {
		$refusal = new ReferentialIntegrityException(
			new DeletionAnalysis(
				deletable: false,
				blockers: [['reason' => 'referenced'], ['reason' => 'out_of_reach']]
			)
		);

		$this->assertSame(
			'The delete would change or remove objects outside this share, so it was not carried out.',
			$this->changes->blockedDeleteMessage($refusal)
		);
	}

	public function testAnyOtherRefusalSaysOtherObjectsReferToIt(): void {
		$refusal = new ReferentialIntegrityException(
			new DeletionAnalysis(deletable: false, blockers: [['reason' => 'referenced'], ['count' => 3]])
		);

		$this->assertSame(
			'Other objects refer to this object, so it was not deleted.',
			$this->changes->blockedDeleteMessage($refusal)
		);
	}
}//end class
