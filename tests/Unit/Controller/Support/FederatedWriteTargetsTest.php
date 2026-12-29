<?php

/**
 * Unit tests for FederatedWriteTargets: which object a write through a share may touch.
 *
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

use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Controller\Support\FederatedWriteTargets;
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
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The create-scope check and the write-target guard of a federated write.
 */
class FederatedWriteTargetsTest extends TestCase {

	private FederatedShareMapperInterface&MockObject $shares;

	private ObjectOperationsInterface&MockObject $objects;

	private IThrottler&MockObject $throttler;

	private RemoteRecipientGate&MockObject $recipients;

	private LoggerInterface&MockObject $logger;

	private FederatedWriteTargets $targets;

	protected function setUp(): void {
		$this->shares     = $this->createMock(FederatedShareMapperInterface::class);
		$this->objects    = $this->createMock(ObjectOperationsInterface::class);
		$this->throttler  = $this->createMock(IThrottler::class);
		$this->recipients = $this->createMock(RemoteRecipientGate::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->targets    = new FederatedWriteTargets(
			services: new FederationControllerServices(
				shares: new FederationShares(
					store: new FederationShareStore(
						shareMapper: $this->shares,
						shareService: $this->createMock(FederationShareServiceInterface::class)
					),
					objectService: $this->objects
				),
				limits: new FederationShareLimits(
					throttler: $this->throttler,
					principals: new FederationSharePrincipals(
						creatorProperties: $this->createMock(SharedObjectPropertiesInterface::class),
						remoteRecipients: $this->recipients
					)
				)
			),
			logger: $this->logger
		);
	}

	private function share(string $scope, string $permissions='read-write', ?array $queryFilter=null): FederatedShare {
		$share = new FederatedShare();
		$share->setOrganisation('org-1');
		$share->setRegister('r');
		$share->setSchema('s');
		$share->setDirection('outgoing');
		$share->setStatus('accepted');
		$share->setScope($scope);
		$share->setPermissions($permissions);
		$share->setQueryFilter($queryFilter);
		return $share;
	}

	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOrganisation('org-1');
		$object->setObject(['title' => 'x']);
		return $object;
	}

	private function assertRefusal(mixed $result, int $status, string $error): void {
		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame($status, $result->getStatus());
		$this->assertSame(['error' => $error], $result->getData());
	}

	public function testAnObjectShareAdmitsNoNewObjectAndATableShareAdmitsAny(): void {
		$this->assertFalse($this->targets->admitsNewObject(share: $this->share(scope: 'object'), data: ['title' => 'a']));
		$this->assertTrue($this->targets->admitsNewObject(share: $this->share(scope: 'schema'), data: ['title' => 'a']));
		$this->assertTrue($this->targets->admitsNewObject(share: $this->share(scope: 'register'), data: []));
	}

	public function testAQueryShareAdmitsOnlyAPayloadThatMeetsItsPlainConditions(): void {
		$share = $this->share(scope: 'query', queryFilter: ['status' => 'open']);
		$this->assertTrue($this->targets->admitsNewObject(share: $share, data: ['status' => 'open']));
		$this->assertFalse($this->targets->admitsNewObject(share: $share, data: ['status' => 'closed']));
		$this->assertFalse($this->targets->admitsNewObject(share: $share, data: []));
	}

	public function testAQueryShareWithoutAFilterAdmitsNothing(): void {
		$this->assertFalse($this->targets->admitsNewObject(share: $this->share(scope: 'query'), data: ['status' => 'open']));
	}

	public function testAnUnknownTokenIsRefusedAndThrottled(): void {
		$this->shares->method('findByToken')->willThrowException(new DoesNotExistException('none'));
		$this->throttler->expects($this->once())->method('registerAttempt')
			->with(FederationController::THROTTLE_ACTION, '10.0.0.9');
		$this->objects->expects($this->never())->method('find');

		$result = $this->targets->writableTarget(shareToken: 'tok', ip: '10.0.0.9', id: 'u-1', verb: 'update');
		$this->assertRefusal(result: $result, status: Http::STATUS_FORBIDDEN, error: 'Invalid share or read-only');
	}

	public function testAReadOnlyShareIsRefused(): void {
		$this->shares->method('findByToken')->willReturn($this->share(scope: 'schema', permissions: 'read'));
		$this->objects->expects($this->never())->method('find');

		$result = $this->targets->writableTarget(shareToken: 'tok', ip: '10.0.0.9', id: 'u-1', verb: 'delete');
		$this->assertRefusal(result: $result, status: Http::STATUS_FORBIDDEN, error: 'Invalid share or read-only');
	}

	public function testAnObjectTheShareDoesNotReachIsNotFound(): void {
		$this->shares->method('findByToken')->willReturn($this->share(scope: 'schema'));
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->recipients->expects($this->never())->method('refuses');

		$result = $this->targets->writableTarget(shareToken: 'tok', ip: '10.0.0.9', id: 'u-1', verb: 'update');
		$this->assertRefusal(result: $result, status: Http::STATUS_NOT_FOUND, error: 'Not found');
	}

	public function testAFailedLookupIsLoggedAndAnsweredWithA500(): void {
		$this->shares->method('findByToken')->willReturn($this->share(scope: 'schema'));
		$this->objects->method('find')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('write target lookup failed: db down'));

		$result = $this->targets->writableTarget(shareToken: 'tok', ip: '10.0.0.9', id: 'u-1', verb: 'update');
		$this->assertRefusal(result: $result, status: Http::STATUS_INTERNAL_SERVER_ERROR, error: 'Could not read shared object');
	}

	public function testARecipientDeniedTheVerbIsRefused(): void {
		$share  = $this->share(scope: 'schema');
		$object = $this->object(uuid: 'u-1');
		$this->shares->method('findByToken')->willReturn($share);
		$this->objects->method('find')->willReturn($object);
		// The visibility check asks the gate about reading; only the write verb is denied here.
		$this->recipients->method('refuses')->willReturnCallback(
			static fn (FederatedShare $asked, RecipientAct $act): bool => $asked === $share && $act->object === $object && $act->verb === 'delete'
		);

		$result = $this->targets->writableTarget(shareToken: 'tok', ip: '10.0.0.9', id: 'u-1', verb: 'delete');
		$this->assertRefusal(result: $result, status: Http::STATUS_FORBIDDEN, error: 'Not permitted for this recipient');
	}

	public function testAReachedObjectIsNamedByItsUuid(): void {
		$share = $this->share(scope: 'schema');
		$this->shares->method('findByToken')->willReturn($share);
		$this->objects->method('find')->willReturn($this->object(uuid: 'u-1'));
		$this->recipients->method('refuses')->willReturn(false);

		$result = $this->targets->writableTarget(shareToken: 'tok', ip: '10.0.0.9', id: 'u-1', verb: 'update');
		$this->assertSame(['share' => $share, 'uuid' => 'u-1'], $result);
	}
}
