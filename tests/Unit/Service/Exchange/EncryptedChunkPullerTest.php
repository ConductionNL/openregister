<?php

/**
 * EncryptedChunkPullerTest: the chunks of a secretstream are pulled in order, and a changed or cut stream is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Exchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use OCA\OpenRegister\Service\Exchange\EncryptedChunkPuller;
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pulls a stream pushed with the same key, chunk by chunk.
 */
#[CoversClass(EncryptedChunkPuller::class)]
final class EncryptedChunkPullerTest extends TestCase {

	/**
	 * The key every stream here is pushed with.
	 *
	 * @var string
	 */
	private const KEY = '0123456789abcdef0123456789abcdef';

	/**
	 * A stream holding a secretstream header and two chunks: a full one with additional data `head`, then the final `second`.
	 *
	 * @return resource The stream, rewound.
	 */
	private static function pushed(): mixed {
		[$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(self::KEY);
		$bytes            = $header;
		$bytes           .= sodium_crypto_secretstream_xchacha20poly1305_push($state, self::firstChunk(), 'head');
		$bytes           .= sodium_crypto_secretstream_xchacha20poly1305_push($state, 'second', '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);

		return self::streamOf(bytes: $bytes);
	}//end pushed()

	/**
	 * The plaintext of the first chunk: every chunk but the last is exactly CHUNK_SIZE bytes.
	 *
	 * @return string The plaintext.
	 */
	private static function firstChunk(): string {
		return str_repeat(string: 'a', times: EncryptedSetHeader::CHUNK_SIZE);
	}//end firstChunk()

	/**
	 * A rewound memory stream holding these bytes.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return resource The stream.
	 */
	private static function streamOf(string $bytes): mixed {
		$stream = fopen('php://memory', 'w+b');
		fwrite($stream, $bytes);
		rewind($stream);

		return $stream;
	}//end streamOf()

	/**
	 * The chunks come out in order with their tags, and nothing follows the final one.
	 *
	 * @return void
	 */
	public function testTheChunksArePulledInOrder(): void {
		$puller = new EncryptedChunkPuller(encrypted: self::pushed(), key: self::KEY);

		$this->assertSame(
			expected: [self::firstChunk(), SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE],
			actual: $puller->pull(additional: 'head')
		);
		$this->assertSame(expected: ['second', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL], actual: $puller->pull(additional: ''));
		$this->assertTrue(condition: $puller->atEnd());
	}//end testTheChunksArePulledInOrder()

	/**
	 * A byte after a full final chunk is not the end of the set.
	 *
	 * @return void
	 */
	public function testAByteAfterTheFinalChunkIsNotTheEnd(): void {
		[$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(self::KEY);
		$tag              = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
		$final            = sodium_crypto_secretstream_xchacha20poly1305_push($state, self::firstChunk(), 'head', $tag);
		$puller           = new EncryptedChunkPuller(encrypted: self::streamOf(bytes: $header.$final.'x'), key: self::KEY);

		$this->assertSame(expected: SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL, actual: $puller->pull(additional: 'head')[1]);
		$this->assertFalse(condition: $puller->atEnd());
	}//end testAByteAfterTheFinalChunkIsNotTheEnd()

	/**
	 * Wrong additional data (a changed set header) is refused.
	 *
	 * @return void
	 */
	public function testWrongAdditionalDataIsRefused(): void {
		$puller = new EncryptedChunkPuller(encrypted: self::pushed(), key: self::KEY);

		$this->expectException(exception: EncryptedSetException::class);
		$puller->pull(additional: 'changed');
	}//end testWrongAdditionalDataIsRefused()

	/**
	 * A stream that ends before the next chunk is refused.
	 *
	 * @return void
	 */
	public function testAStreamThatEndsBeforeAChunkIsRefused(): void {
		$puller = new EncryptedChunkPuller(encrypted: self::pushed(), key: self::KEY);
		$puller->pull(additional: 'head');
		$puller->pull(additional: '');

		$this->expectException(exception: EncryptedSetException::class);
		$puller->pull(additional: '');
	}//end testAStreamThatEndsBeforeAChunkIsRefused()

	/**
	 * A stream too short for its secretstream header is refused on open.
	 *
	 * @return void
	 */
	public function testAStreamWithoutAHeaderIsRefused(): void {
		$this->expectException(exception: EncryptedSetException::class);
		new EncryptedChunkPuller(encrypted: self::streamOf(bytes: 'short'), key: self::KEY);
	}//end testAStreamWithoutAHeaderIsRefused()
}//end class
