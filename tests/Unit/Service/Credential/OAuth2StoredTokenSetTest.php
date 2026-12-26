<?php

/**
 * OAuth2StoredTokenSetTest: reading a stored token set and refusing a blocked credential.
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
 * @spec openspec/specs/credential-oauth2-token-set/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshStores;
use OCA\OpenRegister\Service\Credential\OAuth2StoredTokenSet;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use PHPUnit\Framework\TestCase;

/**
 * Pins the stored-set read and the blocked-status refusal.
 */
final class OAuth2StoredTokenSetTest extends TestCase {

	private function subject(?string $stored): OAuth2StoredTokenSet {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn($stored);

		return new OAuth2StoredTokenSet(
			stores: new OAuth2RefreshStores(credentialStore: $store, objectService: $this->createMock(ObjectOperationsInterface::class))
		);
	}//end subject()

	public function testReadsTheStoredSet(): void {
		$set    = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600]);
		$result = $this->subject(stored: $set->toStoredJson())->read(credentialId: 'c1', scope: 'personal');

		$this->assertSame('at', $result->getAccessToken());
		$this->assertSame('rt', $result->getRefreshToken());
	}//end testReadsTheStoredSet()

	public function testNothingStoredIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->subject(stored: null)->read(credentialId: 'c1', scope: 'personal');
	}//end testNothingStoredIsRefused()

	public function testAnEmptyDocumentIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->subject(stored: '')->read(credentialId: 'c1', scope: 'personal');
	}//end testAnEmptyDocumentIsRefused()

	public function testAMalformedDocumentIsRefusedWithoutQuotingIt(): void {
		try {
			$this->subject(stored: 'not-json-SECRET')->read(credentialId: 'c1', scope: 'personal');
			$this->fail('A malformed set must be refused.');
		} catch (CredentialAccessDeniedException $refused) {
			$this->assertStringContainsString('stored token set is unusable', $refused->getMessage());
			$this->assertStringNotContainsString('SECRET', $refused->getMessage());
		}
	}//end testAMalformedDocumentIsRefusedWithoutQuotingIt()

	public function testBlockingStatusesAreRefused(): void {
		foreach (OAuth2StoredTokenSet::BLOCKING_STATUSES as $status) {
			try {
				$this->subject(stored: null)->assertNotBlocked(credential: ['status' => $status], credentialId: 'c1');
				$this->fail('Status ' . $status . ' must block.');
			} catch (CredentialRelinkRequiredException $blocked) {
				$this->assertStringContainsString($status, $blocked->getMessage());
			}
		}
	}//end testBlockingStatusesAreRefused()

	public function testActiveOrMissingStatusPasses(): void {
		$subject = $this->subject(stored: null);
		$subject->assertNotBlocked(credential: ['status' => 'active'], credentialId: 'c1');
		$subject->assertNotBlocked(credential: [], credentialId: 'c1');
		$this->assertSame(['relink_needed', 'disabled'], OAuth2StoredTokenSet::BLOCKING_STATUSES);
	}//end testActiveOrMissingStatusPasses()
}//end class
