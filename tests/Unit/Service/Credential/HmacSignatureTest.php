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

use OCA\OpenRegister\Service\Credential\HmacSignature;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Credential\HmacSignature
 */
class HmacSignatureTest extends TestCase {
	private const MESSAGE = 'synthetic message';

	private const KEY = 'synthetic-key';

	public function testHexAndBase64InEveryAlgorithm(): void {
		foreach (HmacSignature::ALGORITHMS as $algorithm) {
			$raw = hash_hmac($algorithm, self::MESSAGE, self::KEY, true);

			$this->assertTrue((new HmacSignature($algorithm, 'hex', self::MESSAGE, bin2hex($raw)))->matches(self::KEY), $algorithm);
			$this->assertTrue((new HmacSignature($algorithm, 'hex', self::MESSAGE, strtoupper(bin2hex($raw))))->matches(self::KEY), $algorithm);
			$this->assertTrue((new HmacSignature($algorithm, 'base64', self::MESSAGE, base64_encode($raw)))->matches(self::KEY), $algorithm);
			$this->assertFalse((new HmacSignature($algorithm, 'hex', self::MESSAGE, bin2hex($raw)))->matches('other-key'), $algorithm);
		}
	}//end testHexAndBase64InEveryAlgorithm()

	public function testAnythingMalformedMatchesNothing(): void {
		$hex = hash_hmac('sha256', self::MESSAGE, self::KEY);

		$this->assertFalse((new HmacSignature('md5', 'hex', self::MESSAGE, hash_hmac('md5', self::MESSAGE, self::KEY)))->matches(self::KEY));
		$this->assertFalse((new HmacSignature('sha256', 'binary', self::MESSAGE, $hex))->matches(self::KEY));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, ''))->matches(self::KEY));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, 'zz' . substr($hex, 2)))->matches(self::KEY));
		$this->assertFalse((new HmacSignature('sha256', 'base64', self::MESSAGE, '***'))->matches(self::KEY));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex))->matches(''));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex, 'somethingElse'))->matches(self::KEY));
	}//end testAnythingMalformedMatchesNothing()

	public function testSelectorsPickTheKey(): void {
		$hex      = hash_hmac('sha256', self::MESSAGE, self::KEY);
		$document = (string)json_encode(['webhookSecret' => self::KEY, 'other' => 'x']);
		$several  = (string)json_encode(['a' => 'first', 'b' => self::KEY]);

		$this->assertTrue((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex, 'jsonMember:webhookSecret'))->matches($document));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex, 'jsonMember:other'))->matches($document));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex))->matches($document));
		$this->assertTrue((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex, 'anyJsonValue'))->matches($several));
		$this->assertFalse((new HmacSignature('sha256', 'hex', self::MESSAGE, $hex, 'anyJsonValue'))->matches(self::KEY));
	}//end testSelectorsPickTheKey()

	public function testKnownSelectors(): void {
		$this->assertTrue(HmacSignature::isKnownSelector('plain'));
		$this->assertTrue(HmacSignature::isKnownSelector('anyJsonValue'));
		$this->assertTrue(HmacSignature::isKnownSelector('jsonMember:webhookSecret'));
		$this->assertFalse(HmacSignature::isKnownSelector('jsonMember: '));
		$this->assertFalse(HmacSignature::isKnownSelector('firstJsonValue'));
	}//end testKnownSelectors()
}//end class
