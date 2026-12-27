<?php

/**
 * Tests for the stored form of a session id in the audit trail.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/audit-session-hash/specs/audit-trail-immutable/spec.md#requirement-an-audit-entry-stores-a-keyed-hash-of-the-session-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

/**
 * An audit row stores a keyed hash of the session id, never the id.
 */
class AuditSessionDigestTest extends TestCase {
	/**
	 * The digest under a given instance secret.
	 *
	 * @param string $secret The instance secret.
	 *
	 * @return AuditSessionDigest The digest.
	 */
	private function digest(string $secret): AuditSessionDigest {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturnMap(
			[
				['secret', '', $secret],
			]
		);

		return new AuditSessionDigest(config: $config);
	}//end digest()

	/**
	 * Scenario: a new trail entry stores no raw session id.
	 *
	 * @return void
	 */
	public function testAStoredSessionIsAKeyedHashAndNotTheId(): void {
		$stored = $this->digest(secret: 'instance-secret')->of(sessionId: 'abc123session');

		$this->assertStringNotContainsString(needle: 'abc123session', haystack: $stored);
		$this->assertSame(
			expected: 'h1:'.hash_hmac('sha256', 'abc123session', 'openregister-audit-session|instance-secret'),
			actual: $stored
		);
		$this->assertTrue(condition: AuditSessionDigest::isHashed(stored: $stored));
	}//end testAStoredSessionIsAKeyedHashAndNotTheId()

	/**
	 * Two entries of one session carry the same value, another session another.
	 *
	 * @return void
	 */
	public function testEntriesOfOneSessionShareTheirValue(): void {
		$digest = $this->digest(secret: 'instance-secret');

		$this->assertSame(expected: $digest->of(sessionId: 'one'), actual: $digest->of(sessionId: 'one'));
		$this->assertNotSame(expected: $digest->of(sessionId: 'one'), actual: $digest->of(sessionId: 'two'));
	}//end testEntriesOfOneSessionShareTheirValue()

	/**
	 * The instance secret keys the hash, so another instance gives another value.
	 *
	 * @return void
	 */
	public function testTheInstanceSecretKeysTheHash(): void {
		$this->assertNotSame(
			expected: $this->digest(secret: 'one-instance')->of(sessionId: 'same-id'),
			actual: $this->digest(secret: 'other-instance')->of(sessionId: 'same-id')
		);
	}//end testTheInstanceSecretKeysTheHash()

	/**
	 * Without a session nothing is stored, as before.
	 *
	 * @return void
	 */
	public function testNoSessionStoresEmpty(): void {
		$this->assertSame(expected: '', actual: $this->digest(secret: 'instance-secret')->of(sessionId: ''));
	}//end testNoSessionStoresEmpty()

	/**
	 * An old raw id reads as not hashed, so the two forms can be told apart.
	 *
	 * @return void
	 */
	public function testAnOldRawIdIsNotTakenForAHash(): void {
		$this->assertFalse(condition: AuditSessionDigest::isHashed(stored: 'k2l8v0fq3n1t7c9d'));
		$this->assertFalse(condition: AuditSessionDigest::isHashed(stored: null));
		$this->assertFalse(condition: AuditSessionDigest::isHashed(stored: 'h1:'.str_repeat('z', 64)));
	}//end testAnOldRawIdIsNotTakenForAHash()
}//end class
