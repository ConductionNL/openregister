<?php

/**
 * Unit tests for CredentialShareAdmission.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialShareAdmission;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use OCA\OpenRegister\Service\Sharing\ShareListCheck;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CredentialShareAdmission::class)]
#[UsesClass(CredentialPrincipals::class)]
#[UsesClass(GrantLookup::class)]
#[UsesClass(ShareGrantee::class)]
#[UsesClass(ShareListCheck::class)]
final class CredentialShareAdmissionTest extends TestCase {

	private function principals(bool $memberOfOrg = true, array $groups = ['staff']): CredentialPrincipals {
		$tenancy = $this->createMock(TenancyInterface::class);
		$tenancy->method('hasAccessToOrganisation')->willReturn($memberOfOrg);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		return new CredentialPrincipals(
			userSession: $this->createMock(IUserSession::class),
			organisationService: $tenancy,
			groupManager: $groupManager,
		);
	}

	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	public function testAShareAdmitsTheActingUserWithItsGroupsAndTheUseVerb(): void {
		$shares = $this->createMock(SharePrincipalsInterface::class);
		$shares->expects($this->once())->method('grants')->with(
			$this->callback(static fn (ShareGrantee $g): bool => $g->userId === 'alice' && $g->groups === ['staff']),
			$this->callback(static fn (ShareListCheck $c): bool => $c->permissions === ['use', null])
		)->willReturn(true);

		$admission = new CredentialShareAdmission(principals: $this->principals(), sessionUser: $this->user('alice'), sharePrincipals: $shares);

		$this->assertTrue($admission->sharedPrincipalAdmits(data: ['sharedWith' => [['user' => 'alice']]], uid: 'alice'));
	}

	public function testAShareAdmitsNobodyWithoutAnIdentityAListOrAShareReader(): void {
		$shares = $this->createMock(SharePrincipalsInterface::class);
		$shares->expects($this->never())->method('grants');
		$data = ['sharedWith' => [['user' => 'alice']]];

		$this->assertFalse((new CredentialShareAdmission(principals: $this->principals(), sessionUser: null, sharePrincipals: $shares))->sharedPrincipalAdmits(data: $data, uid: null));
		$this->assertFalse((new CredentialShareAdmission(principals: $this->principals(), sessionUser: null, sharePrincipals: $shares))->sharedPrincipalAdmits(data: ['sharedWith' => []], uid: 'alice'));
		$this->assertFalse((new CredentialShareAdmission(principals: $this->principals(), sessionUser: null))->sharedPrincipalAdmits(data: $data, uid: 'alice'));
	}

	public function testAShareNeverCrossesTheCredentialsOrganisation(): void {
		$shares = $this->createMock(SharePrincipalsInterface::class);
		$shares->expects($this->never())->method('grants');
		$data = ['organisation' => 'org-a', 'sharedWith' => [['user' => 'alice']]];

		$inSession = new CredentialShareAdmission(principals: $this->principals(memberOfOrg: false), sessionUser: $this->user('alice'), sharePrincipals: $shares);
		$this->assertFalse($inSession->sharedPrincipalAdmits(data: $data, uid: 'alice', actingOrganisationId: 'org-a'));

		$sessionless = new CredentialShareAdmission(principals: $this->principals(), sessionUser: null, sharePrincipals: $shares);
		$this->assertFalse($sessionless->sharedPrincipalAdmits(data: $data, uid: 'alice', actingOrganisationId: 'org-b'));
	}

	public function testAGrantAdmitsOnlyWithTheUseVerbOnTheCredentialsUuid(): void {
		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->expects($this->once())->method('grantCarriesVerb')->with(
			$this->callback(static fn (GrantLookup $l): bool => $l->userId === 'alice' && $l->objectUuid === 'cred-1'),
			'use'
		)->willReturn(true);

		$admission = new CredentialShareAdmission(principals: $this->principals(), sessionUser: $this->user('alice'), objectGrants: $grants);

		$this->assertTrue($admission->objectGrantAdmits(data: ['id' => 'cred-1']));
	}

	public function testAGrantFailsClosedWithoutAResolverAUuidOrTheTenant(): void {
		$grants = $this->createMock(ObjectGrantResolverInterface::class);
		$grants->expects($this->never())->method('grantCarriesVerb');

		$this->assertFalse((new CredentialShareAdmission(principals: $this->principals(), sessionUser: $this->user('alice')))->objectGrantAdmits(data: ['id' => 'cred-1']));
		$this->assertFalse((new CredentialShareAdmission(principals: $this->principals(), sessionUser: $this->user('alice'), objectGrants: $grants))->objectGrantAdmits(data: []));
		$this->assertFalse((new CredentialShareAdmission(principals: $this->principals(memberOfOrg: false), sessionUser: $this->user('alice'), objectGrants: $grants))->objectGrantAdmits(data: ['id' => 'cred-1', 'organisation' => 'org-a']));
	}
}
