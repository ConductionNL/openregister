<?php

/**
 * The machine-credential token half: reading a grant from a request, listing and describing a service account's tokens, issuing one, and removing its grants.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 *
 * @spec openspec/specs/auth-system/spec.md
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MachineCredentialsServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MachineCredentialGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MachineCredentialPlatformServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PersonalTokenRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantWrite::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\MachineCredentialTokens::class)]
final class MachineCredentialTokensTest extends TestCase {

	/**
	 * The grant store.
	 *
	 * @var PersonalTokenGrantStore&MockObject
	 */
	private PersonalTokenGrantStore&MockObject $store;

	/**
	 * The app-password issuer.
	 *
	 * @var AppPasswordIssuerInterface&MockObject
	 */
	private AppPasswordIssuerInterface&MockObject $passwords;

	/**
	 * The permission catalogue.
	 *
	 * @var PermissionCatalogueInterface&MockObject
	 */
	private PermissionCatalogueInterface&MockObject $catalogue;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	private MachineCredentialTokens $tokens;

	/**
	 * Build the subject over mocked stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(PersonalTokenGrantStore::class);
		$this->passwords = $this->createMock(AppPasswordIssuerInterface::class);
		$this->catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$this->session = $this->createMock(IUserSession::class);

		$services = new MachineCredentialsServices(
			accounts: $this->createMock(MachineCredentialService::class),
			passwords: $this->passwords,
			grants: new MachineCredentialGrantServices(
				store: $this->store,
				validator: $this->createMock(TokenGrantValidator::class),
				catalogue: $this->catalogue
			),
			platform: new MachineCredentialPlatformServices(
				groups: $this->createMock(IGroupManager::class),
				users: $this->createMock(IUserManager::class),
				trail: $this->createMock(AuditEntryWriterInterface::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		$this->tokens = new MachineCredentialTokens(services: $services, userSession: $this->session);
	}//end setUp()

	/**
	 * A request without an array `grant` parameter carries no issue.
	 *
	 * @return void
	 */
	public function testIssueFromWithoutGrantIsNull(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('grant')->willReturn('read');

		$this->assertNull($this->tokens->issueFrom(request: $request));
	}//end testIssueFromWithoutGrantIsNull()

	/**
	 * A request's grant becomes an issue with the catalogue's verbs and the current time.
	 *
	 * @return void
	 */
	public function testIssueFromCarriesGrantAndCatalogueVerbs(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('grant')->willReturn(['verbs' => ['read']]);
		$this->catalogue->method('verbs')->willReturn(['read', 'write']);

		$before = time();
		$issue = $this->tokens->issueFrom(request: $request);

		$this->assertInstanceOf(TokenGrantIssue::class, $issue);
		$this->assertSame(['verbs' => ['read']], $issue->grant);
		$this->assertSame(['read', 'write'], $issue->issuerVerbs);
		$this->assertGreaterThanOrEqual($before, $issue->now->getTimestamp());
	}//end testIssueFromCarriesGrantAndCatalogueVerbs()

	/**
	 * Token ids are grouped by the user that owns them.
	 *
	 * @return void
	 */
	public function testTokenIdsByUserGroupsByOwner(): void {
		$this->store->method('all')->willReturn([
			['uid' => 'svc-a', 'tokenId' => '1'],
			['uid' => 'svc-b', 'tokenId' => '2'],
			['uid' => 'svc-a', 'tokenId' => '3'],
		]);

		$this->assertSame(['svc-a' => ['1', '3'], 'svc-b' => ['2']], $this->tokens->tokenIdsByUser());
	}//end testTokenIdsByUserGroupsByOwner()

	/**
	 * Storing a token issues an app password for the account and writes its grant as the signed-in actor, labelled by the account.
	 *
	 * @return void
	 */
	public function testStoreTokenIssuesPasswordAndWritesGrant(): void {
		$issue = new TokenGrantIssue(grant: ['verbs' => ['read']], issuerVerbs: ['read'], now: new \DateTimeImmutable('2026-12-26T10:00:00Z'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->session->method('getUser')->willReturn($user);

		$this->passwords->expects($this->once())->method('issue')
			->with('svc-a', 'OpenRegister machine credential')
			->willReturn(['tokenId' => '77', 'password' => 'secret']);
		$this->store->expects($this->once())->method('write')
			->with(
				$this->callback(fn (PersonalTokenRef $ref): bool => $ref->uid === 'svc-a' && $ref->tokenId === '77'),
				$this->callback(
					fn (TokenGrantWrite $write): bool => $write->grant === ['verbs' => ['read']]
						&& $write->actor === 'admin'
						&& $write->label === 'Importer'
						&& $write->now === $issue->now
				)
			)
			->willReturn([]);

		$issued = $this->tokens->storeToken(account: ['uid' => 'svc-a', 'name' => 'Importer'], issue: $issue);

		$this->assertSame(['tokenId' => '77', 'password' => 'secret'], $issued);
	}//end testStoreTokenIssuesPasswordAndWritesGrant()

	/**
	 * Without a signed-in user the grant is written with an empty actor.
	 *
	 * @return void
	 */
	public function testStoreTokenWithoutSessionUserHasEmptyActor(): void {
		$issue = new TokenGrantIssue(grant: [], issuerVerbs: [], now: new \DateTimeImmutable());
		$this->session->method('getUser')->willReturn(null);
		$this->passwords->method('issue')->willReturn(['tokenId' => '5']);
		$this->store->expects($this->once())->method('write')
			->with($this->anything(), $this->callback(fn (TokenGrantWrite $write): bool => $write->actor === ''))
			->willReturn([]);

		$this->tokens->storeToken(account: ['uid' => 'svc-a', 'name' => 'n'], issue: $issue);
	}//end testStoreTokenWithoutSessionUserHasEmptyActor()

	/**
	 * Only the given user's grants are removed.
	 *
	 * @return void
	 */
	public function testRemoveGrantsOfRemovesOnlyThatUsersTokens(): void {
		$this->store->method('all')->willReturn([
			['uid' => 'svc-a', 'tokenId' => '1'],
			['uid' => 'svc-b', 'tokenId' => '2'],
			['uid' => 'svc-a', 'tokenId' => '3'],
		]);
		$removed = [];
		$this->store->expects($this->exactly(2))->method('remove')
			->willReturnCallback(function (string $uid, string $tokenId) use (&$removed): void {
				$removed[] = $uid . ':' . $tokenId;
			});

		$this->tokens->removeGrantsOf(uid: 'svc-a');

		$this->assertSame(['svc-a:1', 'svc-a:3'], $removed);
	}//end testRemoveGrantsOfRemovesOnlyThatUsersTokens()

	/**
	 * Each stored token is described with its label, grant, expiry and last use; a token with no record is left out.
	 *
	 * @return void
	 */
	public function testTokensOfDescribesStoredTokensAndSkipsMissingOnes(): void {
		$this->store->method('read')->willReturnMap([
			['svc-a', '1', ['label' => 'Importer', 'grant' => ['verbs' => ['read'], 'expiresAt' => '2027-01-31']]],
			['svc-a', '2', null],
			['svc-a', '3', ['grant' => 'broken']],
		]);
		$this->passwords->method('lastUsed')->willReturnMap([['1', 1766700000], ['3', null]]);

		$tokens = $this->tokens->tokensOf(uid: 'svc-a', tokenIds: ['1', '2', '3']);

		$this->assertSame(
			[
				[
					'tokenId' => '1',
					'label' => 'Importer',
					'grant' => ['verbs' => ['read'], 'expiresAt' => '2027-01-31'],
					'expiresAt' => '2027-01-31',
					'lastUsed' => 1766700000,
				],
				[
					'tokenId' => '3',
					'label' => null,
					'grant' => 'broken',
					'expiresAt' => null,
					'lastUsed' => null,
				],
			],
			$tokens
		);
	}//end testTokensOfDescribesStoredTokensAndSkipsMissingOnes()
}//end class
