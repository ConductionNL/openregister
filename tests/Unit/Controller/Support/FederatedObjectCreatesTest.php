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
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\AppFramework\Http;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The response to a create through a share: 201 with the object, or a 500.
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
}
