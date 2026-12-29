<?php

/**
 * Unit tests for FederatedObjectCreates: a federated peer adding an object through a share.
 *
 * Pins that a create can never address an existing object (the caller's id and
 * uuid are stripped, also under `@self`), that the new object is pinned to the
 * share's organisation both in the payload and as the trusted save actor, and
 * that an object which still lands in another organisation is removed and not
 * returned.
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

use OCA\OpenRegister\Controller\Support\FederatedObjectCreates;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(FederatedObjectCreates::class)]
final class FederatedObjectCreatesTest extends TestCase {

	/**
	 * The object service the create writes through.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The logger a misplaced object is reported to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var FederatedObjectCreates
	 */
	private FederatedObjectCreates $creates;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->creates = new FederatedObjectCreates(
			new FederationControllerServices(
				shareMapper: $this->createMock(FederatedShareMapperInterface::class),
				objectService: $this->objects,
				shareService: $this->createMock(FederationShareServiceInterface::class),
				throttler: $this->createMock(IThrottler::class),
				creatorProperties: $this->createMock(SharedObjectPropertiesInterface::class),
				remoteRecipients: $this->createMock(RemoteRecipientGate::class)
			),
			$this->logger
		);
	}

	private function share(): FederatedShare {
		$share = new FederatedShare();
		$share->setId(5);
		$share->setOrganisation('org-share');
		$share->setRegister('r');
		$share->setSchema('s');
		$share->setScope('register');
		return $share;
	}

	private function saved(string $organisation, string $uuid='new-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOrganisation($organisation);
		return $object;
	}

	public function testANewObjectIsSavedInTheSharesTargetAsTheSharesOrganisation(): void {
		$saved = $this->saved('org-share');
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $rbac, bool $tenancy) use ($saved): ObjectEntity {
				$this->assertSame(
					['r', 's', null, 'org-share', false, false],
					[
						$options->target->register,
						$options->target->schema,
						$options->uuid,
						$options->actor->organisation,
						$rbac,
						$tenancy,
					]
				);
				return $saved;
			}
		);
		$this->objects->expects($this->never())->method('deleteObject');

		$this->assertSame($saved, $this->creates->saveNewObjectInPlace($this->share(), ['title' => 'Nieuw']));
	}

	public function testTheCallersIdentityIsStrippedSoACreateCannotOverwriteAnObject(): void {
		$payload = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$payload): ObjectEntity {
				$payload = $object;
				return $this->saved('org-share');
			}
		);

		$this->creates->saveNewObjectInPlace(
			$this->share(),
			[
				'id'    => 'existing-1',
				'uuid'  => 'existing-2',
				'title' => 'Nieuw',
				'@self' => ['id' => 'existing-3', 'uuid' => 'existing-4', 'organisation' => 'org-attacker', 'owner' => 'peer'],
			]
		);

		$this->assertSame(
			['title' => 'Nieuw', '@self' => ['organisation' => 'org-share', 'owner' => 'peer']],
			$payload
		);
	}

	public function testAPayloadWithoutSelfIsPinnedToTheSharesOrganisation(): void {
		$payload = null;
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$payload): ObjectEntity {
				$payload = $object;
				return $this->saved('org-share');
			}
		);

		$this->creates->saveNewObjectInPlace($this->share(), ['title' => 'Nieuw']);

		$this->assertSame(['title' => 'Nieuw', '@self' => ['organisation' => 'org-share']], $payload);
	}

	public function testAnObjectThatLandedInAnotherOrganisationIsRemovedAndNotReturned(): void {
		$this->objects->method('saveObject')->willReturn($this->saved('org-default', 'stray-1'));
		$this->objects->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $rbac, bool $tenancy): bool {
				$this->assertSame(['stray-1', 'r', 's'], [$deletion->uuid, $deletion->target->register, $deletion->target->schema]);
				return true;
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('landed outside the share organisation'),
			['share' => 5, 'expected' => 'org-share', 'stored' => 'org-default']
		);

		$this->assertNull($this->creates->saveNewObjectInPlace($this->share(), ['title' => 'Nieuw']));
	}

	public function testAFailingRemovalIsLoggedAndTheObjectIsStillNotReturned(): void {
		$this->objects->method('saveObject')->willReturn($this->saved('org-default', 'stray-1'));
		$this->objects->method('deleteObject')->willThrowException(new RuntimeException('locked'));
		$messages = [];
		$this->logger->expects($this->exactly(2))->method('error')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->assertNull($this->creates->saveNewObjectInPlace($this->share(), ['title' => 'Nieuw']));
		$this->assertSame('[Federation] could not remove a misplaced object: locked', $messages[1]);
	}
}//end class
