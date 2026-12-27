<?php

/**
 * Tests for HmacSecretMatch: algorithms, encodings and secret selectors, failing closed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use OCA\OpenRegister\Service\Credential\HmacSecretMatch;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Credential\HmacSecretMatch
 */
class HmacSecretMatchTest extends TestCase {
	private const MESSAGE = 'synthetic message';

	private const KEY = 'synthetic-key';

	public function testHexAndBase64InEveryAlgorithm(): void {
		foreach (HmacSignature::ALGORITHMS as $algorithm) {
			$raw = hash_hmac($algorithm, self::MESSAGE, self::KEY, true);

			$this->assertTrue(self::verified(self::signature($algorithm, 'hex', bin2hex($raw)), self::KEY), $algorithm);
			$this->assertTrue(self::verified(self::signature($algorithm, 'hex', strtoupper(bin2hex($raw))), self::KEY), $algorithm);
			$this->assertTrue(self::verified(self::signature($algorithm, 'base64', base64_encode($raw)), self::KEY), $algorithm);
			$this->assertFalse(self::verified(self::signature($algorithm, 'hex', bin2hex($raw)), 'other-key'), $algorithm);
		}
	}//end testHexAndBase64InEveryAlgorithm()

	public function testAnythingMalformedMatchesNothing(): void {
		$hex = hash_hmac('sha256', self::MESSAGE, self::KEY);

		$this->assertFalse(self::verified(self::signature('md5', 'hex', hash_hmac('md5', self::MESSAGE, self::KEY)), self::KEY));
		$this->assertFalse(self::verified(self::signature('sha256', 'binary', $hex), self::KEY));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', ''), self::KEY));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', 'zz' . substr($hex, 2)), self::KEY));
		$this->assertFalse(self::verified(self::signature('sha256', 'base64', '***'), self::KEY));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', $hex), ''));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', $hex, 'somethingElse'), self::KEY));
	}//end testAnythingMalformedMatchesNothing()

	public function testSelectorsPickTheKey(): void {
		$hex      = hash_hmac('sha256', self::MESSAGE, self::KEY);
		$document = (string)json_encode(['webhookSecret' => self::KEY, 'other' => 'x']);
		$several  = (string)json_encode(['a' => 'first', 'b' => self::KEY]);

		$this->assertTrue(self::verified(self::signature('sha256', 'hex', $hex, 'jsonMember:webhookSecret'), $document));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', $hex, 'jsonMember:other'), $document));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', $hex), $document));
		$this->assertTrue(self::verified(self::signature('sha256', 'hex', $hex, 'anyJsonValue'), $several));
		$this->assertFalse(self::verified(self::signature('sha256', 'hex', $hex, 'anyJsonValue'), self::KEY));
	}//end testSelectorsPickTheKey()

	/**
	 * Whether the signature matches the stored secret.
	 *
	 * @param HmacSignature $signature The signature.
	 * @param string        $stored    The stored secret.
	 *
	 * @return bool
	 */
	private static function verified(HmacSignature $signature, string $stored): bool {
		return (new HmacSecretMatch())->matches(signature: $signature, stored: $stored);
	}//end verified()

	/**
	 * A signature over MESSAGE.
	 *
	 * @param string $algorithm The algorithm.
	 * @param string $encoding  The encoding.
	 * @param string $given     The claimed signature.
	 * @param string $selector  The secret selector.
	 *
	 * @return HmacSignature
	 */
	private static function signature(string $algorithm, string $encoding, string $given, string $selector = 'plain'): HmacSignature {
		return new HmacSignature(new HmacScheme($algorithm, $encoding, $selector), self::MESSAGE, $given);
	}//end signature()
}//end class
