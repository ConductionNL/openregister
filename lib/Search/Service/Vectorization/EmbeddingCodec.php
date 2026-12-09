<?php

/**
 * EmbeddingCodec
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization;

/**
 * The stored form of an embedding in `openregister_vectors.embedding` (#14265).
 *
 * Contract: a JSON array of numbers, for example `[0.12,-0.5,1.0]`, UTF-8,
 * readable by any consumer (pgvector loaders, external indexers, workers in
 * other languages). Rows written before this contract hold a PHP-serialized
 * array; they are still read, never written, and the
 * RewriteLegacyEmbeddings repair step converts them.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class EmbeddingCodec {

	/**
	 * The stored form of an embedding.
	 *
	 * @param array<int|string, mixed> $embedding The embedding (a list of numbers).
	 *
	 * @return string The JSON array.
	 *
	 * @throws \JsonException When a value cannot be encoded (NAN, INF).
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public static function encode(array $embedding): string {
		$numbers = array_map(static fn (mixed $value): float => (float)$value, array_values($embedding));
		return json_encode($numbers, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
	}//end encode()

	/**
	 * The embedding a stored column value holds, in either format, or null.
	 *
	 * PostgreSQL returns BLOB columns as stream resources (live-verified on
	 * PG16); they are read to a string first. A legacy value is unserialized
	 * without classes (SEC-SVC-9): a tampered blob must not create PHP objects.
	 *
	 * @param mixed $stored The raw column value.
	 *
	 * @return array<int, mixed>|null The embedding, or null when the value holds none.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator)  @unserialize: a malformed legacy blob emits
	 *   E_WARNING; the false return becomes null and the caller skips the row.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public static function decode(mixed $stored): ?array {
		$text = self::text(stored: $stored);
		if ($text === null) {
			return null;
		}

		if (str_starts_with($text, '[') === true) {
			$decoded = json_decode($text, true);
			return self::listOrNull(decoded: $decoded);
		}

		if (self::isLegacy(text: $text) === false) {
			return null;
		}

		// NOSEMGREP: php.lang.security.unserialize-use.unserialize-use -- Allowed_classes is false, so no object can be created.
		$decoded = @unserialize($text, ['allowed_classes' => false]);
		return self::listOrNull(decoded: $decoded);
	}//end decode()

	/**
	 * Whether a stored value is in the legacy PHP-serialized format.
	 *
	 * @param mixed $stored The raw column value (string or stream).
	 *
	 * @return bool True for a serialized array.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public static function isLegacyValue(mixed $stored): bool {
		$text = self::text(stored: $stored);
		return $text !== null && self::isLegacy(text: $text);
	}//end isLegacyValue()

	/**
	 * Whether a string is a PHP-serialized array.
	 *
	 * @param string $text The stored text.
	 *
	 * @return bool True when it starts like serialize() of an array.
	 */
	private static function isLegacy(string $text): bool {
		return str_starts_with($text, 'a:') === true;
	}//end isLegacy()

	/**
	 * The stored value as trimmed text, or null when it is not text.
	 *
	 * @param mixed $stored The raw column value.
	 *
	 * @return string|null The text.
	 */
	private static function text(mixed $stored): ?string {
		if (is_resource($stored) === true) {
			$stored = stream_get_contents($stored);
		}

		if (is_string($stored) === false) {
			return null;
		}

		return trim($stored);
	}//end text()

	/**
	 * The decoded value when it is an array, else null.
	 *
	 * @param mixed $decoded The decoded value.
	 *
	 * @return array<int|string, mixed>|null The array.
	 */
	private static function listOrNull(mixed $decoded): ?array {
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end listOrNull()
}//end class
