<?php

/**
 * Pulls the chunks of an encrypted instance set's secretstream.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Exchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Exchange;

/**
 * One open secretstream of an encrypted set: the stream it reads and the pull
 * state it advances, chunk by chunk.
 *
 * Every refusal is the same {@see EncryptedSetException}, as in
 * {@see EncryptedSetReader}: it names no offset.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
 */
final class EncryptedChunkPuller {

	/**
	 * The secretstream pull state, advanced by every pull.
	 *
	 * @var string
	 */
	private string $state;

	/**
	 * Start pulling the stream: read its secretstream header and open it with the key.
	 *
	 * @param resource $encrypted The encrypted set, positioned after its set header.
	 * @param string   $key       The 32-byte key, already checked against the set header.
	 *
	 * @throws EncryptedSetException When the stream has no secretstream header.
	 */
	public function __construct(
		private readonly mixed $encrypted,
		string $key,
	) {
		$streamHeader = self::readExactly(stream: $encrypted, length: SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
		if (strlen($streamHeader) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
			throw new EncryptedSetException();
		}

		$this->state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($streamHeader, $key);
	}//end __construct()

	/**
	 * Read and open the next chunk.
	 *
	 * @param string $additional The chunk's additional data.
	 *
	 * @return array{0: string, 1: int} The plaintext and the chunk's tag.
	 *
	 * @throws EncryptedSetException When the chunk was altered, the key is wrong or the stream ended before the final tag.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
	 */
	public function pull(string $additional): array {
		$chunk = self::readExactly(
			stream: $this->encrypted,
			length: (EncryptedSetHeader::CHUNK_SIZE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)
		);
		if (strlen($chunk) < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
			throw new EncryptedSetException();
		}

		$opened = sodium_crypto_secretstream_xchacha20poly1305_pull($this->state, $chunk, $additional);
		if ($opened === false) {
			throw new EncryptedSetException();
		}

		return $opened;
	}//end pull()

	/**
	 * Whether nothing follows: bytes after the final chunk are not part of the set.
	 *
	 * @return bool True when the stream has no byte left.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
	 */
	public function atEnd(): bool {
		return self::readExactly(stream: $this->encrypted, length: 1) === '';
	}//end atEnd()

	/**
	 * Exactly this many bytes, or fewer only at the end of the stream.
	 *
	 * @param resource $stream The stream.
	 * @param int      $length The number of bytes.
	 *
	 * @return string The bytes.
	 */
	private static function readExactly($stream, int $length): string {
		$bytes = '';
		while (strlen($bytes) < $length && feof($stream) === false) {
			$read = fread($stream, ($length - strlen($bytes)));
			if ($read === false || $read === '') {
				break;
			}

			$bytes .= $read;
		}

		return $bytes;
	}//end readExactly()
}//end class
