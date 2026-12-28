<?php

/**
 * Tests for HmacSignature: algorithms, encodings and secret selectors, failing closed.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme::class)]
class HmacSignatureTest extends TestCase {
	private const MESSAGE = 'synthetic message';

	private const KEY = 'synthetic-key';

	public function testHexAndBase64InEveryAlgorithm(): void {
		foreach (HmacSignature::ALGORITHMS as $algorithm) {
			$raw = hash_hmac($algorithm, self::MESSAGE, self::KEY, true);

			$this->assertTrue(self::signature($algorithm, 'hex', bin2hex($raw))->matches(self::KEY), $algorithm);
			$this->assertTrue(self::signature($algorithm, 'hex', strtoupper(bin2hex($raw)))->matches(self::KEY), $algorithm);
			$this->assertTrue(self::signature($algorithm, 'base64', base64_encode($raw))->matches(self::KEY), $algorithm);
			$this->assertFalse(self::signature($algorithm, 'hex', bin2hex($raw))->matches('other-key'), $algorithm);
		}
	}//end testHexAndBase64InEveryAlgorithm()

	public function testAnythingMalformedMatchesNothing(): void {
		$hex = hash_hmac('sha256', self::MESSAGE, self::KEY);

		$this->assertFalse(self::signature('md5', 'hex', hash_hmac('md5', self::MESSAGE, self::KEY))->matches(self::KEY));
		$this->assertFalse(self::signature('sha256', 'binary', $hex)->matches(self::KEY));
		$this->assertFalse(self::signature('sha256', 'hex', '')->matches(self::KEY));
		$this->assertFalse(self::signature('sha256', 'hex', 'zz' . substr($hex, 2))->matches(self::KEY));
		$this->assertFalse(self::signature('sha256', 'base64', '***')->matches(self::KEY));
		$this->assertFalse(self::signature('sha256', 'hex', $hex)->matches(''));
		$this->assertFalse(self::signature('sha256', 'hex', $hex, 'somethingElse')->matches(self::KEY));
	}//end testAnythingMalformedMatchesNothing()

	public function testSelectorsPickTheKey(): void {
		$hex      = hash_hmac('sha256', self::MESSAGE, self::KEY);
		$document = (string)json_encode(['webhookSecret' => self::KEY, 'other' => 'x']);
		$several  = (string)json_encode(['a' => 'first', 'b' => self::KEY]);

		$this->assertTrue(self::signature('sha256', 'hex', $hex, 'jsonMember:webhookSecret')->matches($document));
		$this->assertFalse(self::signature('sha256', 'hex', $hex, 'jsonMember:other')->matches($document));
		$this->assertFalse(self::signature('sha256', 'hex', $hex)->matches($document));
		$this->assertTrue(self::signature('sha256', 'hex', $hex, 'anyJsonValue')->matches($several));
		$this->assertFalse(self::signature('sha256', 'hex', $hex, 'anyJsonValue')->matches(self::KEY));
	}//end testSelectorsPickTheKey()

	public function testKnownSelectors(): void {
		$this->assertTrue(HmacSignature::isKnownSelector('plain'));
		$this->assertTrue(HmacSignature::isKnownSelector('anyJsonValue'));
		$this->assertTrue(HmacSignature::isKnownSelector('jsonMember:webhookSecret'));
		$this->assertFalse(HmacSignature::isKnownSelector('jsonMember: '));
		$this->assertFalse(HmacSignature::isKnownSelector('firstJsonValue'));
	}//end testKnownSelectors()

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
