<?php

/**
 * Unit tests for CredentialAdmissionGate: Guard 1 of the broker, asked by plain values.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialAdmissionGate;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The gate admits and refuses exactly as the broker's own admission did.
 */
class CredentialAdmissionGateTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * A sessionless gate over one personal credential owned by alice.
	 *
	 * @return CredentialAdmissionGate
	 */
	private function gate(): CredentialAdmissionGate {
		$credential = new ObjectEntity();
		$credential->setUuid(self::UUID);
		$credential->setOwner('alice');
		$credential->setObject(['name' => 'Doffin subscription key', 'provider' => 'doffin', 'owner' => 'alice', 'allowedApps' => ['spectr']]);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($credential);

		$sources = new CredentialSources(
			objectService: $objectService,
			credentialStore: $this->createMock(CredentialStore::class),
			catalogue: $this->createMock(ProviderCatalogue::class)
		);
		$principals = new CredentialPrincipals(
			userSession: $this->createMock(IUserSession::class),
			organisationService: $this->createMock(OrganisationService::class)
		);

		return new CredentialAdmissionGate(
			principals: $principals,
			sessionUser: null,
			sources: $sources,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end gate()

	/**
	 * The owner, asserted by a sessionless caller, is admitted to the credential.
	 *
	 * @return void
	 */
	public function testOwnerIsAdmitted(): void {
		$credential = $this->gate()->admitted(credentialId: self::UUID, actingUserId: 'alice');

		$this->assertSame(self::UUID, $credential->getUuid());
	}//end testOwnerIsAdmitted()

	/**
	 * Another user is refused with the static message.
	 *
	 * @return void
	 */
	public function testOtherUserIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Request not permitted');

		$this->gate()->admitted(credentialId: self::UUID, actingUserId: 'bob');
	}//end testOtherUserIsRefused()

	/**
	 * A uuid reference stands for itself.
	 *
	 * @return void
	 */
	public function testUuidReferenceIsKept(): void {
		$this->assertSame(self::UUID, $this->gate()->uuid(credentialId: self::UUID, actingUserId: 'alice'));
	}//end testUuidReferenceIsKept()

	/**
	 * Only the organisation scope is read as organisation; anything else is personal.
	 *
	 * @return void
	 */
	public function testScopeOf(): void {
		$gate = $this->gate();
		$this->assertSame(CredentialAdmissionGate::SCOPE_ORGANISATION, $gate->scopeOf(data: ['scope' => 'organisation']));
		$this->assertSame('personal', $gate->scopeOf(data: ['scope' => 'team']));
		$this->assertSame('personal', $gate->scopeOf(data: []));
	}//end testScopeOf()
}//end class
