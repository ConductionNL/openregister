<?php

/**
 * Unit test for MachineCredentialTokens.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\MachineCredentialGrantServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialPlatformServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialsServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialTokens;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Authorization\AppPasswordIssuerInterface;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\PersonalTokenRef;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCA\OpenRegister\Service\Rbac\TokenGrantWrite;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reads, writes and removes the token grants behind machine credentials.
 *
 * @covers \OCA\OpenRegister\Controller\Support\MachineCredentialTokens
 */
class MachineCredentialTokensTest extends TestCase {
	/**
	 * @var PersonalTokenGrantStore&MockObject The store double.
	 */
	private PersonalTokenGrantStore&MockObject $store;

	/**
	 * @var AppPasswordIssuerInterface&MockObject The passwords double.
	 */
	private AppPasswordIssuerInterface&MockObject $passwords;

	/**
	 * @var PermissionCatalogueInterface&MockObject The catalogue double.
	 */
	private PermissionCatalogueInterface&MockObject $catalogue;

	protected function setUp(): void {
		$this->store     = $this->createMock(PersonalTokenGrantStore::class);
		$this->passwords = $this->createMock(AppPasswordIssuerInterface::class);
		$this->catalogue = $this->createMock(PermissionCatalogueInterface::class);
	}

	private function tokens(?string $actor = 'root'): MachineCredentialTokens {
		$services = new MachineCredentialsServices(
			$this->createMock(MachineCredentialService::class),
			$this->passwords,
			new MachineCredentialGrantServices($this->store, $this->createMock(TokenGrantValidator::class), $this->catalogue),
			new MachineCredentialPlatformServices(
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class),
				$this->createMock(AuditEntryWriterInterface::class),
				$this->createMock(LoggerInterface::class)
			)
		);
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($actor !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($actor);
		}
		$session->method('getUser')->willReturn($user);

		return new MachineCredentialTokens($services, $session);
	}

	public function testARequestWithoutAGrantObjectIssuesNothing(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('grant')->willReturn('read everything');

		$this->assertNull($this->tokens()->issueFrom($request));
	}

	public function testARequestWithAGrantIssuesItWithTheCataloguesVerbs(): void {
		$grant   = ['verbs' => ['read'], 'expiresAt' => '2027-01-01'];
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('grant')->willReturn($grant);
		$this->catalogue->method('verbs')->willReturn(['read', 'update']);

		$issue = $this->tokens()->issueFrom($request);

		$this->assertInstanceOf(TokenGrantIssue::class, $issue);
		$this->assertSame($grant, $issue->grant);
		$this->assertSame(['read', 'update'], $issue->issuerVerbs);
	}

	public function testTokenIdsAreGroupedPerUser(): void {
		$this->store->method('all')->willReturn(
			[
				['uid' => 'svc-a', 'tokenId' => '1'],
				['uid' => 'svc-b', 'tokenId' => '2'],
				['uid' => 'svc-a', 'tokenId' => '3'],
			]
		);

		$this->assertSame(['svc-a' => ['1', '3'], 'svc-b' => ['2']], $this->tokens()->tokenIdsByUser());
	}

	public function testStoringATokenKeepsTheGrantOnTheIssuedToken(): void {
		$now   = new DateTimeImmutable('2026-12-26T10:00:00+00:00');
		$issue = new TokenGrantIssue(['verbs' => ['read']], ['read'], $now);
		$this->passwords->expects($this->once())->method('issue')->with('svc-a', 'OpenRegister machine credential')
			->willReturn(['tokenId' => '42', 'token' => 'issued-app-password']);
		$this->store->expects($this->once())->method('write')->with(
			$this->callback(static fn (PersonalTokenRef $ref): bool => $ref->uid === 'svc-a' && $ref->tokenId === '42'),
			$this->callback(
				static fn (TokenGrantWrite $write): bool => $write->grant === ['verbs' => ['read']]
					&& $write->actor === 'root'
					&& $write->now === $now
					&& $write->label === 'Portal sync'
			)
		)->willReturn([]);

		$issued = $this->tokens()->storeToken(['uid' => 'svc-a', 'name' => 'Portal sync'], $issue);

		$this->assertSame(['tokenId' => '42', 'token' => 'issued-app-password'], $issued);
	}

	public function testATokenStoredWithoutASignedInUserNamesNoActor(): void {
		$this->passwords->method('issue')->willReturn(['tokenId' => '42', 'token' => 'issued-app-password']);
		$this->store->expects($this->once())->method('write')->with(
			$this->anything(),
			$this->callback(static fn (TokenGrantWrite $write): bool => $write->actor === '')
		)->willReturn([]);

		$this->tokens(null)->storeToken(['uid' => 'svc-a', 'name' => 'x'], new TokenGrantIssue([], [], new DateTimeImmutable()));
	}

	public function testRemovingGrantsTouchesOnlyThatUsersTokens(): void {
		$this->store->method('all')->willReturn(
			[
				['uid' => 'svc-a', 'tokenId' => '1'],
				['uid' => 'svc-b', 'tokenId' => '2'],
				['uid' => 'svc-a', 'tokenId' => '3'],
			]
		);
		$removed = [];
		$this->store->method('remove')->willReturnCallback(
			static function (string $uid, string $tokenId) use (&$removed): void {
				$removed[] = $uid.'/'.$tokenId;
			}
		);

		$this->tokens()->removeGrantsOf('svc-a');

		$this->assertSame(['svc-a/1', 'svc-a/3'], $removed);
	}

	public function testTokensWithoutAStoredGrantAreLeftOutAndTheRestCarryExpiryAndLastUse(): void {
		$this->store->method('read')->willReturnCallback(
			static fn (string $uid, string $tokenId): ?array => match ($tokenId) {
				'1' => ['grant' => ['expiresAt' => '2027-03-01'], 'label' => 'Portal sync'],
				'2' => null,
				'3' => ['grant' => 'corrupt'],
			}
		);
		$this->passwords->method('lastUsed')->willReturnCallback(static fn (string $tokenId): ?int => ['1' => 1766700000][$tokenId] ?? null);

		$tokens = $this->tokens()->tokensOf('svc-a', ['1', '2', '3']);

		$this->assertSame(
			[
				['tokenId' => '1', 'label' => 'Portal sync', 'grant' => ['expiresAt' => '2027-03-01'], 'expiresAt' => '2027-03-01', 'lastUsed' => 1766700000],
				['tokenId' => '3', 'label' => null, 'grant' => 'corrupt', 'expiresAt' => null, 'lastUsed' => null],
			],
			$tokens
		);
	}
}
