<?php

/**
 * Unit tests for FederatedShareLookup: resolving the share a federation token names.
 *
 * Pins which shares a token reaches (live outgoing ones the share service will
 * serve), that every unknown, failing or dead token counts as a failed attempt
 * for the brute-force throttle, that a refused share is logged and not served,
 * and that only a read-write share with an organisation is writable.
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

use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Controller\Support\FederatedShareLookup;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Controller\Support\FederationShareLimits;
use OCA\OpenRegister\Controller\Support\FederationSharePrincipals;
use OCA\OpenRegister\Controller\Support\FederationShareStore;
use OCA\OpenRegister\Controller\Support\FederationShares;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(FederatedShareLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareLimits::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationSharePrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationShares::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
final class FederatedShareLookupTest extends TestCase {

	/**
	 * The share mapper the token is looked up in.
	 *
	 * @var FederatedShareMapperInterface&MockObject
	 */
	private FederatedShareMapperInterface&MockObject $mapper;

	/**
	 * The share service that may refuse to serve a share.
	 *
	 * @var FederationShareServiceInterface&MockObject
	 */
	private FederationShareServiceInterface&MockObject $shareService;

	/**
	 * The brute-force throttle failed attempts are registered with.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler&MockObject $throttler;

	/**
	 * The logger refusals and failures go to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var FederatedShareLookup
	 */
	private FederatedShareLookup $lookup;

	protected function setUp(): void {
		$this->mapper       = $this->createMock(FederatedShareMapperInterface::class);
		$this->shareService = $this->createMock(FederationShareServiceInterface::class);
		$this->throttler    = $this->createMock(IThrottler::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->lookup       = new FederatedShareLookup(
			new FederationControllerServices(
				shares: new FederationShares(
					store: new FederationShareStore(
						shareMapper: $this->mapper,
						shareService: $this->shareService
					),
					objectService: $this->createMock(ObjectOperationsInterface::class)
				),
				limits: new FederationShareLimits(
					throttler: $this->throttler,
					principals: new FederationSharePrincipals(
						creatorProperties: $this->createMock(SharedObjectPropertiesInterface::class),
						remoteRecipients: $this->createMock(RemoteRecipientGate::class)
					)
				)
			),
			$this->logger
		);
	}

	private function share(
		string $direction='outgoing',
		string $status='accepted',
		string $permissions='read-write',
		?string $organisation='org-1'
	): FederatedShare {
		$share = new FederatedShare();
		$share->setId(3);
		$share->setOwner('alice');
		$share->setDirection($direction);
		$share->setStatus($status);
		$share->setPermissions($permissions);
		$share->setOrganisation($organisation);
		return $share;
	}

	private function expectAFailedAttemptFrom(string $ip): void {
		$this->throttler->expects($this->once())
			->method('registerAttempt')
			->with(FederationController::THROTTLE_ACTION, $ip);
	}

	public function testALiveOutgoingShareTheServiceServesIsResolvedWithoutAFailedAttempt(): void {
		$share = $this->share();
		$this->mapper->expects($this->once())->method('findByToken')->with('tok-1')->willReturn($share);
		$this->shareService->method('servingRefusal')->willReturn(null);
		$this->throttler->expects($this->never())->method('registerAttempt');

		$this->assertSame($share, $this->lookup->resolveAcceptedShare('tok-1', '10.0.0.1'));
	}

	public function testAnEmptyTokenIsNotLookedUpAndCountsAsAFailedAttempt(): void {
		$this->mapper->expects($this->never())->method('findByToken');
		$this->expectAFailedAttemptFrom('10.0.0.2');

		$this->assertNull($this->lookup->resolveAcceptedShare('', '10.0.0.2'));
	}

	public function testAnUnknownTokenCountsAsAFailedAttempt(): void {
		$this->mapper->method('findByToken')->willThrowException(new DoesNotExistException('none'));
		$this->expectAFailedAttemptFrom('10.0.0.3');
		$this->logger->expects($this->never())->method('warning');

		$this->assertNull($this->lookup->resolveAcceptedShare('tok-x', '10.0.0.3'));
	}

	public function testAFailingLookupIsLoggedAndCountsAsAFailedAttempt(): void {
		$this->mapper->method('findByToken')->willThrowException(new RuntimeException('db gone'));
		$this->expectAFailedAttemptFrom('10.0.0.4');
		$this->logger->expects($this->once())->method('warning')->with('[Federation] token lookup failed: db gone');

		$this->assertNull($this->lookup->resolveAcceptedShare('tok-x', '10.0.0.4'));
	}

	/**
	 * Shares a token must not reach: incoming, revoked and declined.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function deadShares(): array {
		return [
			'an incoming share' => ['incoming', 'accepted'],
			'a revoked share'   => ['outgoing', 'revoked'],
			'a declined share'  => ['outgoing', 'declined'],
		];
	}

	#[DataProvider('deadShares')]
	public function testAShareThatIsNotLiveOutgoingIsRefusedAsAFailedAttempt(string $direction, string $status): void {
		$this->mapper->method('findByToken')->willReturn($this->share(direction: $direction, status: $status));
		$this->shareService->expects($this->never())->method('servingRefusal');
		$this->expectAFailedAttemptFrom('10.0.0.5');

		$this->assertNull($this->lookup->resolveAcceptedShare('tok-1', '10.0.0.5'));
	}

	public function testAShareTheServiceRefusesIsLoggedAndNotServed(): void {
		$share = $this->share();
		$this->mapper->method('findByToken')->willReturn($share);
		$this->shareService->expects($this->once())->method('servingRefusal')->with($share)->willReturn('the owner left');
		$this->logger->expects($this->once())->method('warning')->with(
			'[Federation] share not served: the owner left',
			['shareId' => 3, 'owner' => 'alice']
		);
		$this->throttler->expects($this->never())->method('registerAttempt');

		$this->assertNull($this->lookup->resolveAcceptedShare('tok-1', '10.0.0.6'));
	}

	public function testAFailingThrottleIsLoggedAndTheTokenStillRefused(): void {
		$this->mapper->method('findByToken')->willThrowException(new DoesNotExistException('none'));
		$this->throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));
		$this->logger->expects($this->once())->method('warning')->with('[Federation] throttler registerAttempt failed: cache down');

		$this->assertNull($this->lookup->resolveAcceptedShare('tok-x', '10.0.0.7'));
	}

	public function testAReadWriteShareWithAnOrganisationIsWritable(): void {
		$share = $this->share();
		$this->mapper->method('findByToken')->willReturn($share);

		$this->assertSame($share, $this->lookup->resolveWritableShare('tok-1', '10.0.0.8'));
	}

	/**
	 * Accepted shares that still may not write: read-only, or without an organisation.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function unwritableShares(): array {
		return [
			'a read-only share'           => ['read', 'org-1'],
			'a share without organisation' => ['read-write', null],
			'a share with an empty one'   => ['read-write', ''],
		];
	}

	#[DataProvider('unwritableShares')]
	public function testAShareIsWritableOnlyWhenReadWriteWithAnOrganisation(string $permissions, ?string $organisation): void {
		$this->mapper->method('findByToken')->willReturn($this->share(permissions: $permissions, organisation: $organisation));

		$this->assertNull($this->lookup->resolveWritableShare('tok-1', '10.0.0.9'));
	}

	public function testAnUnresolvableTokenIsNotWritable(): void {
		$this->mapper->method('findByToken')->willThrowException(new DoesNotExistException('none'));
		$this->expectAFailedAttemptFrom('10.0.0.10');

		$this->assertNull($this->lookup->resolveWritableShare('tok-x', '10.0.0.10'));
	}
}//end class
