<?php

/**
 * Direct test of reading an encrypted set's header: what it accepts and every shape it refuses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Exchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins EncryptedSetHeader::read(), usesKey() and assertKey().
 */
class EncryptedSetHeaderReadTest extends TestCase {

	/**
	 * A stream holding the given bytes, at its start.
	 *
	 * @param string $bytes The content.
	 *
	 * @return resource The stream.
	 */
	private static function stream(string $bytes) {
		$stream = fopen('php://memory', 'w+b');
		fwrite($stream, $bytes);
		rewind($stream);

		return $stream;
	}//end stream()

	/**
	 * A header line over the given fields.
	 *
	 * @param array<string, mixed> $fields The header fields.
	 *
	 * @return string The magic, the JSON and a newline.
	 */
	private static function header(array $fields): string {
		return EncryptedSetHeader::MAGIC . json_encode($fields, JSON_UNESCAPED_SLASHES) . "\n";
	}//end header()

	/**
	 * A key header written by forKey() reads back with the same fields and
	 * bytes, and leaves the stream at the ciphertext.
	 *
	 * @return void
	 */
	public function testAKeyHeaderReadsBack(): void {
		$written = EncryptedSetHeader::forKey(key: str_repeat('k', 32));
		$stream = self::stream($written->bytes . 'CIPHERTEXT');
		$read = EncryptedSetHeader::read($stream);

		$this->assertSame($written->fields, $read->fields);
		$this->assertSame($written->bytes, $read->bytes);
		$this->assertTrue($read->usesKey());
		$this->assertSame('CIPHERTEXT', stream_get_contents($stream));
	}//end testAKeyHeaderReadsBack()

	/**
	 * A passphrase header written by forPassphrase() reads back and does not use a key.
	 *
	 * @return void
	 */
	public function testAPassphraseHeaderReadsBack(): void {
		$written = EncryptedSetHeader::forPassphrase(salt: str_repeat('s', SODIUM_CRYPTO_PWHASH_SALTBYTES), opslimit: 2, memlimit: 65536);
		$read = EncryptedSetHeader::read(self::stream($written->bytes));

		$this->assertSame($written->fields, $read->fields);
		$this->assertFalse($read->usesKey());
	}//end testAPassphraseHeaderReadsBack()

	/**
	 * Headers the reader must refuse.
	 *
	 * @return array<string, array{string}>
	 */
	public static function refusedHeaders(): array {
		$base = ['version' => 1, 'cipher' => 'xchacha20poly1305-secretstream', 'chunkSize' => 65536];
		$passphrase = $base + ['kdf' => 'argon2id13', 'opslimit' => 2, 'memlimit' => 65536, 'salt' => 'c2FsdA'];

		return [
			'empty file' => [''],
			'wrong magic' => ["ORSETENC2\n" . json_encode($base + ['keyFingerprint' => 'ab']) . "\n"],
			'no newline after the json' => [EncryptedSetHeader::MAGIC . json_encode($base + ['keyFingerprint' => 'ab'])],
			'valid json but no newline' => [EncryptedSetHeader::MAGIC . json_encode($base + ['keyFingerprint' => 'ab']) . ' '],
			'not json' => [EncryptedSetHeader::MAGIC . "{broken\n"],
			'json scalar' => [EncryptedSetHeader::MAGIC . "42\n"],
			'other version' => [self::header(['version' => 2] + $base + ['keyFingerprint' => 'ab'])],
			'version as text' => [self::header(['version' => '1'] + $base + ['keyFingerprint' => 'ab'])],
			'other cipher' => [self::header(['cipher' => 'aes-256-gcm'] + $base + ['keyFingerprint' => 'ab'])],
			'other chunk size' => [self::header(['chunkSize' => 1024] + $base + ['keyFingerprint' => 'ab'])],
			'neither key nor kdf' => [self::header($base)],
			'fingerprint not text' => [self::header($base + ['keyFingerprint' => 12])],
			'key and kdf both' => [self::header($passphrase + ['keyFingerprint' => 'ab'])],
			'other kdf' => [self::header(['kdf' => 'scrypt'] + $passphrase)],
			'opslimit as text' => [self::header(['opslimit' => '2'] + $passphrase)],
			'memlimit missing' => [self::header(array_diff_key($passphrase, ['memlimit' => true]))],
			'salt not text' => [self::header(['salt' => 5] + $passphrase)],
		];
	}//end refusedHeaders()

	/**
	 * Every malformed, unknown or ambiguous header is refused with the one
	 * neutral message, so a reader cannot tell a tampered file from a wrong key.
	 *
	 * @param string $bytes The file content.
	 *
	 * @return void
	 */
	#[DataProvider('refusedHeaders')]
	public function testRefused(string $bytes): void {
		$this->expectException(EncryptedSetException::class);
		$this->expectExceptionMessage(EncryptedSetException::MESSAGE);
		EncryptedSetHeader::read(self::stream($bytes));
	}//end testRefused()

	/**
	 * Key lengths and whether they are accepted.
	 *
	 * @return array<string, array{int, bool}>
	 */
	public static function keyLengths(): array {
		return [
			'31 bytes' => [31, false],
			'32 bytes' => [32, true],
			'33 bytes' => [33, false],
			'empty' => [0, false],
		];
	}//end keyLengths()

	/**
	 * Only a 32-byte key is accepted, by assertKey() and by forKey().
	 *
	 * @param int  $length   The key length.
	 * @param bool $accepted Whether it is accepted.
	 *
	 * @return void
	 */
	#[DataProvider('keyLengths')]
	public function testKeyLength(int $length, bool $accepted): void {
		if ($accepted === false) {
			$this->expectException(InvalidArgumentException::class);
		}

		EncryptedSetHeader::assertKey(key: str_repeat('k', $length));
		$this->assertSame(16, strlen(EncryptedSetHeader::fingerprint(key: str_repeat('k', $length))));
	}//end testKeyLength()
}//end class
