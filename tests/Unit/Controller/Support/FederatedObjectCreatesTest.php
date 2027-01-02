<?php

/**
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FederatedObjectCreates;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Controller\Support\FederationShareLimits;
use OCA\OpenRegister\Controller\Support\FederationSharePrincipals;
use OCA\OpenRegister\Controller\Support\FederationShareStore;
use OCA\OpenRegister\Controller\Support\FederationShares;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\AppFramework\Http;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The response to a create through a share (201 with the object, or a 500) and the
 * guards on what a create may write.
 */
class FederatedObjectCreatesTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private LoggerInterface&MockObject $logger;

	private FederatedObjectCreates $creates;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->creates = new FederatedObjectCreates(
			services: new FederationControllerServices(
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
			),
			logger: $this->logger
		);
	}

	private function share(): FederatedShare {
		$share = new FederatedShare();
		$share->setOrganisation('org-1');
		$share->setRegister('r');
		$share->setSchema('s');
		$share->setScope('schema');
		$share->setPermissions('read-write');
		return $share;
	}

	public function testAFailedSaveIsLoggedAndAnsweredWithA500(): void {
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('error')->with('[Federation] create object failed: disk full');

		$response = $this->creates->createdResponse(share: $this->share(), data: ['title' => 'a']);
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Could not create object'], $response->getData());
	}

	public function testAnObjectThatLandedElsewhereIsAnsweredWithA500(): void {
		$elsewhere = new ObjectEntity();
		$elsewhere->setUuid('u-9');
		$elsewhere->setOrganisation('org-2');
		$this->objects->method('saveObject')->willReturn($elsewhere);

		$response = $this->creates->createdResponse(share: $this->share(), data: ['title' => 'a']);
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}

	public function testASavedObjectIsAnsweredWith201(): void {
		$saved = new ObjectEntity();
		$saved->setUuid('u-1');
		$saved->setOrganisation('org-1');
		$saved->setObject(['title' => 'a']);
		$this->objects->method('saveObject')->willReturn($saved);

		$response = $this->creates->createdResponse(share: $this->share(), data: ['title' => 'a']);
		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertIsArray($response->getData());
	}

	private function placedShare(): FederatedShare {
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

		$this->assertSame($saved, $this->creates->saveNewObjectInPlace($this->placedShare(), ['title' => 'Nieuw']));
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
			$this->placedShare(),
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

		$this->creates->saveNewObjectInPlace($this->placedShare(), ['title' => 'Nieuw']);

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

		$this->assertNull($this->creates->saveNewObjectInPlace($this->placedShare(), ['title' => 'Nieuw']));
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

		$this->assertNull($this->creates->saveNewObjectInPlace($this->placedShare(), ['title' => 'Nieuw']));
		$this->assertSame('[Federation] could not remove a misplaced object: locked', $messages[1]);
	}
}
