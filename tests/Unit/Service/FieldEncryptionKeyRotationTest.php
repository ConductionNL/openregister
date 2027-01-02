<?php

/**
 * Field encryption under a rotated key: v2 envelopes name their key and open with it (#2709).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Exception\FieldDecryptionException;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\FieldEncryptionKeyRing;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The ring adds keys and keeps old ones; the handler writes under the active key and reads under the named one.
 */
final class FieldEncryptionKeyRotationTest extends TestCase {

	/**
	 * The app config store.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * A crypto that marks which password sealed a value and refuses another.
	 *
	 * @return ICrypto
	 */
	public static function crypto(TestCase $test): ICrypto {
		$crypto = (new \PHPUnit\Framework\MockObject\MockBuilder($test, ICrypto::class))->getMock();
		$crypto->method('encrypt')->willReturnCallback(static fn (string $plain, string $password = ''): string => base64_encode($password . '|' . $plain));
		$crypto->method('decrypt')->willReturnCallback(
			static function (string $cipher, string $password = ''): string {
				[$sealedWith, $plain] = explode('|', (string) base64_decode($cipher), 2);
				if ($sealedWith !== $password) {
					throw new \RuntimeException('HMAC does not match.');
				}

				return $plain;
			}
		);

		return $crypto;
	}//end crypto()

	/**
	 * A ring over the in-memory config.
	 *
	 * @return FieldEncryptionKeyRing
	 */
	private function ring(): FieldEncryptionKeyRing {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(static fn (int $length): string => substr(str_repeat(bin2hex(random_bytes(8)), 8), 0, $length));

		return new FieldEncryptionKeyRing($appConfig, $random);
	}//end ring()

	private function handler(): FieldEncryptionHandler {
		return new FieldEncryptionHandler(self::crypto($this), new NullLogger(), $this->ring());
	}//end handler()

	public function testBeforeAnyRotationValuesStayV1(): void {
		$envelope = $this->handler()->encryptValue(plaintext: '123456789');

		self::assertStringStartsWith(FieldEncryptionHandler::ENVELOPE_PREFIX, $envelope);
		self::assertFalse($this->handler()->needsRewrap(envelope: $envelope));
	}//end testBeforeAnyRotationValuesStayV1()

	public function testAfterRotationNewValuesNameTheNewKey(): void {
		$old   = $this->handler()->encryptValue(plaintext: '123456789');
		$keyId = $this->ring()->rotate();

		$new = $this->handler()->encryptValue(plaintext: '123456789');
		self::assertStringStartsWith(FieldEncryptionHandler::ENVELOPE_V2_PREFIX . $keyId . ':', $new);
		self::assertSame($keyId, $this->handler()->keyIdOf(envelope: $new));
		self::assertSame('123456789', $this->handler()->decryptValue(envelope: $new));

		self::assertTrue($this->handler()->needsRewrap(envelope: $old));
		self::assertFalse($this->handler()->needsRewrap(envelope: $new));
	}//end testAfterRotationNewValuesNameTheNewKey()

	public function testAValueUnderThePreviousKeyStillOpensAndRewraps(): void {
		$this->ring()->rotate();
		$first = $this->handler()->encryptValue(plaintext: 'geheim');
		$second = $this->ring()->rotate();

		self::assertSame('geheim', $this->handler()->decryptValue(envelope: $first));
		$rewrapped = $this->handler()->rewrap(envelope: $first);
		self::assertSame($second, $this->handler()->keyIdOf(envelope: $rewrapped));
		self::assertSame('geheim', $this->handler()->decryptValue(envelope: $rewrapped));
	}//end testAValueUnderThePreviousKeyStillOpensAndRewraps()

	public function testAnEnvelopeNamingAMissingKeyFailsLoudly(): void {
		$this->expectException(FieldDecryptionException::class);
		$this->expectExceptionMessage("'gone'");

		$this->handler()->decryptValue(envelope: FieldEncryptionHandler::ENVELOPE_V2_PREFIX . 'gone:' . base64_encode('x|y'));
	}//end testAnEnvelopeNamingAMissingKeyFailsLoudly()
}//end class
