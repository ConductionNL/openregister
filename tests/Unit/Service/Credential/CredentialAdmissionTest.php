<?php

/**
 * Unit tests for CredentialAdmission, Guard 1 of the credential broker.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialAdmission;
use OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest;
use OCA\OpenRegister\Service\Credential\CredentialLookup;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialShareAdmission;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Guard 1: the scope guards, the share admission and the denial logging.
 */
final class CredentialAdmissionTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	private const ORG = 'org-a';

	/**
	 * The admission over one credential, with an optional session user and member list.
	 *
	 * @param array<string, mixed> $data        The credential's data.
	 * @param IUser|null           $sessionUser The session user.
	 * @param bool                 $member      Whether organisation membership checks answer yes.
	 * @param LoggerInterface|null $logger      The logger.
	 *
	 * @return CredentialAdmission
	 */
	private function admission(array $data, ?IUser $sessionUser, bool $member=false, ?LoggerInterface $logger=null): CredentialAdmission {
		$credential = new ObjectEntity();
		$credential->setUuid(self::UUID);
		$credential->setOwner('alice');
		$credential->setObject($data);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($credential);

		$tenancy = $this->createMock(TenancyInterface::class);
		$tenancy->method('hasAccessToOrganisation')->willReturn($member);
		$tenancy->method('isMemberOfOrganisation')->willReturn($member);

		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$bob->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([['bob', $bob]]);

		$principals = new CredentialPrincipals(
			userSession: $this->createMock(IUserSession::class),
			organisationService: $tenancy,
			userManager: $users
		);
		$logger ??= $this->createMock(LoggerInterface::class);

		return new CredentialAdmission(
			lookup: new CredentialLookup(objectService: $objects, logger: $logger),
			shares: new CredentialShareAdmission(principals: $principals, sessionUser: $sessionUser)
		);
	}//end admission()

	/**
	 * A session user with this uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	public function testThePersonalOwnerIsAdmitted(): void {
		$credential = $this->admission(data: [], sessionUser: $this->user(uid: 'alice'))
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID));

		self::assertSame(self::UUID, $credential->getUuid());
	}//end testThePersonalOwnerIsAdmitted()

	public function testAnotherUserIsDeniedAPersonalCredentialAndTheReasonIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('[CredentialBrokerService] request denied: caller is not the credential owner', ['credential' => self::UUID]);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Request not permitted');
		$this->admission(data: [], sessionUser: $this->user(uid: 'mallory'), logger: $logger)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID));
	}//end testAnotherUserIsDeniedAPersonalCredentialAndTheReasonIsLogged()

	public function testNoIdentityIsDenied(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->admission(data: [], sessionUser: null)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID));
	}//end testNoIdentityIsDenied()

	public function testASessionMemberIsAdmittedToAnOrganisationCredential(): void {
		$data = ['scope' => 'organisation', 'organisation' => self::ORG];
		$credential = $this->admission(data: $data, sessionUser: $this->user(uid: 'bob'), member: true)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID));

		self::assertSame(self::UUID, $credential->getUuid());
	}//end testASessionMemberIsAdmittedToAnOrganisationCredential()

	public function testASessionNonMemberIsDeniedEvenWhenItAssertsTheOrganisation(): void {
		$data = ['scope' => 'organisation', 'organisation' => self::ORG];
		$this->expectException(CredentialAccessDeniedException::class);
		$this->admission(data: $data, sessionUser: $this->user(uid: 'mallory'), member: false)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingOrganisationId: self::ORG));
	}//end testASessionNonMemberIsDeniedEvenWhenItAssertsTheOrganisation()

	public function testASessionlessCallerAssertingTheOrganisationIsAdmitted(): void {
		$data = ['scope' => 'organisation', 'organisation' => self::ORG];
		$credential = $this->admission(data: $data, sessionUser: null)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingOrganisationId: self::ORG));

		self::assertSame(self::UUID, $credential->getUuid());
	}//end testASessionlessCallerAssertingTheOrganisationIsAdmitted()

	public function testASessionlessCallerAssertingAnotherOrganisationIsDenied(): void {
		$data = ['scope' => 'organisation', 'organisation' => self::ORG];
		$this->expectException(CredentialAccessDeniedException::class);
		$this->admission(data: $data, sessionUser: null)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingOrganisationId: 'org-b'));
	}//end testASessionlessCallerAssertingAnotherOrganisationIsDenied()

	public function testASessionlessCallerActingForAnEnabledMemberIsAdmitted(): void {
		$data = ['scope' => 'organisation', 'organisation' => self::ORG];
		$credential = $this->admission(data: $data, sessionUser: null, member: true)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingUserId: 'bob'));

		self::assertSame(self::UUID, $credential->getUuid());
	}//end testASessionlessCallerActingForAnEnabledMemberIsAdmitted()

	public function testASessionlessCallerActingForAnUnknownUserIsDenied(): void {
		$data = ['scope' => 'organisation', 'organisation' => self::ORG];
		$this->expectException(CredentialAccessDeniedException::class);
		$this->admission(data: $data, sessionUser: null, member: true)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingUserId: 'ghost'));
	}//end testASessionlessCallerActingForAnUnknownUserIsDenied()

	public function testTheSessionUserWinsOverAnAssertedActingUser(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->admission(data: [], sessionUser: $this->user(uid: 'mallory'))
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingUserId: 'alice'));
	}//end testTheSessionUserWinsOverAnAssertedActingUser()

	public function testASessionlessCallerAssertingTheOwnerIsAdmittedToAPersonalCredential(): void {
		$credential = $this->admission(data: [], sessionUser: null)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingUserId: 'alice'));

		self::assertSame(self::UUID, $credential->getUuid());
	}//end testASessionlessCallerAssertingTheOwnerIsAdmittedToAPersonalCredential()

	public function testAnOrganisationCredentialWithoutAnOrganisationIsDenied(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->admission(data: ['scope' => 'organisation'], sessionUser: $this->user(uid: 'bob'), member: true)
			->loadAdmittedCredential(ask: new CredentialAdmissionRequest(credentialId: self::UUID));
	}//end testAnOrganisationCredentialWithoutAnOrganisationIsDenied()

	public function testAUuidReferenceIsReturnedUnchanged(): void {
		$uuid = $this->admission(data: [], sessionUser: $this->user(uid: 'alice'))
			->credentialUuid(ask: new CredentialAdmissionRequest(credentialId: self::UUID));

		self::assertSame(self::UUID, $uuid);
	}//end testAUuidReferenceIsReturnedUnchanged()

	public function testANameIsSearchedInTheOrganisationOnlyWithASessionUser(): void {
		foreach ([[$this->user(uid: 'alice'), true], [null, false]] as [$sessionUser, $multitenancy]) {
			$objects = $this->createMock(ObjectOperationsInterface::class);
			$objects->expects($this->once())->method('searchObjectsBySlug')
				->with($this->anything(), ['name' => 'github-token'], false, $multitenancy)
				->willReturn([]);
			$admission = new CredentialAdmission(
				lookup: new CredentialLookup(objectService: $objects, logger: $this->createMock(LoggerInterface::class)),
				shares: new CredentialShareAdmission(
					principals: new CredentialPrincipals(
						userSession: $this->createMock(IUserSession::class),
						organisationService: $this->createMock(TenancyInterface::class),
						userManager: $this->createMock(IUserManager::class)
					),
					sessionUser: $sessionUser
				)
			);

			self::assertSame('github-token', $admission->credentialUuid(ask: new CredentialAdmissionRequest(credentialId: 'github-token')));
		}
	}//end testANameIsSearchedInTheOrganisationOnlyWithASessionUser()

	public function testTheScopeIsPersonalUnlessItSaysOrganisation(): void {
		self::assertSame('personal', CredentialAdmission::scopeOf(data: []));
		self::assertSame('personal', CredentialAdmission::scopeOf(data: ['scope' => 'team']));
		self::assertSame('organisation', CredentialAdmission::scopeOf(data: ['scope' => 'organisation']));
	}//end testTheScopeIsPersonalUnlessItSaysOrganisation()
}//end class
