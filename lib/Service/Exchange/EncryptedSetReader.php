<?php

/**
 * Reads and verifies an encrypted instance set.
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

use InvalidArgumentException;
use RuntimeException;

/**
 * Reads an encrypted instance set (design D-1), and verifies one without
 * writing anything (design D-4).
 *
 * Every refusal is the same {@see EncryptedSetException}: a flipped byte, a
 * changed header field, a missing final chunk and a wrong key all read "this
 * file was changed or the key is wrong", naming no offset that would help
 * anybody work on the file.
 *
 * Decrypting writes as it goes, so a load verifies the whole set first and
 * only then streams it again into the place that applies it.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
 */
class EncryptedSetReader {

	/**
	 * Read the header, which says how to make the key.
	 *
	 * @param resource $encrypted The encrypted set, at its start.
	 *
	 * @return EncryptedSetHeader The header; the stream is left after it.
	 *
	 * @throws EncryptedSetException When the stream is not an encrypted set this reader knows.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EncryptedSetHeader's named constructor and key checks are pure functions of their arguments.
	 */
	public function header($encrypted): EncryptedSetHeader {
		return EncryptedSetHeader::read(stream: $encrypted);
	}//end header()

	/**
	 * Decrypt every chunk to its final tag, writing nothing.
	 *
	 * @param resource           $encrypted The encrypted set, positioned after its header.
	 * @param string             $key       The 32-byte key.
	 * @param EncryptedSetHeader $header    The header read from it.
	 *
	 * @return void
	 *
	 * @throws EncryptedSetException When the set was changed, is truncated or the key is wrong.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
	 */
	public function verify($encrypted, string $key, EncryptedSetHeader $header): void {
		$this->decrypt(encrypted: $encrypted, plain: null, key: $key, header: $header);
	}//end verify()

	/**
	 * Decrypt the set into a stream, or into nothing when none is given.
	 *
	 * A failure partway leaves what was already written; a caller that must
	 * write nothing on failure calls {@see verify()} first.
	 *
	 * @param resource           $encrypted The encrypted set, positioned after its header.
	 * @param resource|null      $plain     Where the plaintext goes, or null to only check.
	 * @param string             $key       The 32-byte key.
	 * @param EncryptedSetHeader $header    The header read from it.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the key is not 32 bytes.
	 * @throws EncryptedSetException When the set was changed, is truncated or the key is wrong.
	 * @throws RuntimeException When the output cannot be written.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
	 */
	public function decrypt($encrypted, $plain, string $key, EncryptedSetHeader $header): void {
		self::assertKeyFits(key: $key, header: $header);
		$puller = new EncryptedChunkPuller(encrypted: $encrypted, key: $key);

		$additional = $header->bytes;
		do {
			[$bytes, $tag] = $puller->pull(additional: $additional);
			if ($plain !== null && fwrite($plain, $bytes) !== strlen($bytes)) {
				throw new RuntimeException('The decrypted set could not be written.');
			}

			$additional = '';
		} while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);

		// Nothing may follow the final chunk: bytes after it are not part of the set.
		if ($puller->atEnd() === false) {
			throw new EncryptedSetException();
		}
	}//end decrypt()

	/**
	 * Check the key: 32 bytes, and the one the header names when it names one.
	 *
	 * @param string             $key    The 32-byte key.
	 * @param EncryptedSetHeader $header The header read from the set.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the key is not 32 bytes.
	 * @throws EncryptedSetException When the key is not the one the header names.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EncryptedSetHeader's named constructor and key checks are pure functions of their arguments.
	 */
	private static function assertKeyFits(string $key, EncryptedSetHeader $header): void {
		EncryptedSetHeader::assertKey(key: $key);
		if ($header->usesKey() === true && hash_equals((string)$header->fields['keyFingerprint'], EncryptedSetHeader::fingerprint(key: $key)) === false) {
			throw new EncryptedSetException();
		}
	}//end assertKeyFits()
}//end class
