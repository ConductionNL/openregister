<?php

/**
 * OpenRegister SchemaListAnswerCache
 *
 * A host-local cache of the encoded parameterless schema list a signed-in reader gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * A host-local cache of the encoded parameterless schema list a signed-in reader gets.
 *
 * Every OpenRegister page reads GET /api/schemas at boot. For a signed-in reader without
 * parameters the answer is the same for everyone: every stored schema, no tenancy filter,
 * nothing that depends on the caller. Building it decodes and re-encodes every row (1.9 MB
 * for 397 schemas: ~40 ms of a 130 ms request). This keeps the encoded answer.
 *
 * Staleness bounds, those of {@see SchemaRowCache}: the key is taken over every row's id and
 * `updated` stamp, so an insert, a delete or a stamped update is a new key; every write through
 * the schema mapper bumps a generation that is part of the key, which also covers two writes in
 * the same second; the installed version is part of the key, so an upgrade does not serve the
 * old shape; entries expire after {@see TTL} seconds, which bounds a write that bypassed the
 * mapper within the same second as its stamp. A row without a stamp disables the cache for that
 * read. Without a local memory cache on the host it reports itself unavailable.
 */
final class SchemaListAnswerCache {

	/**
	 * Seconds an entry lives.
	 *
	 * @var integer
	 */
	public const TTL = 300;

	/**
	 * The cache key holding the write generation.
	 *
	 * @var string
	 */
	private const GENERATION = 'generation';

	/**
	 * The local cache, or null when the host has none.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache;

	/**
	 * Build on the host-local cache.
	 *
	 * @param ICacheFactory|null $cacheFactory The cache factory, null for none.
	 */
	public function __construct(?ICacheFactory $cacheFactory) {
		$this->cache = self::localCache(cacheFactory: $cacheFactory);
	}//end __construct()

	/**
	 * Whether answers are cached at all.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function isAvailable(): bool {
		return $this->cache !== null;
	}//end isAvailable()

	/**
	 * The key of an answer over these rows, or null when a row carries no stamp.
	 *
	 * @param string                           $variant Which answer (the caller kind and the installed version).
	 * @param array<int, array<string, mixed>> $rows    Every listed row's `id` and `updated`.
	 *
	 * @return string|null The key, or null when the answer must not be cached.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function key(string $variant, array $rows): ?string {
		if ($this->cache === null) {
			return null;
		}

		$stamps = $this->stamps(rows: $rows);
		if ($stamps === null) {
			return null;
		}

		return 'list:' . hash(algo: 'xxh128', data: $variant . "\n" . $this->generation() . "\n" . implode(',', $stamps));
	}//end key()

	/**
	 * The `id@updated` stamp of every row, or null when a row has no usable stamp.
	 *
	 * @param array<int, array<string, mixed>> $rows Every listed row's `id` and `updated`.
	 *
	 * @return array<int, string>|null
	 */
	private function stamps(array $rows): array|null {
		$stamps = [];
		foreach ($rows as $row) {
			$id      = ($row['id'] ?? null);
			$updated = ($row['updated'] ?? null);
			if (is_numeric($id) === false || is_scalar($updated) === false || (string) $updated === '') {
				return null;
			}

			$stamps[] = ((int) $id) . '@' . ((string) $updated);
		}

		return $stamps;
	}//end stamps()

	/**
	 * The encoded answer under a key, or null.
	 *
	 * @param string $key The key from key().
	 *
	 * @return string|null The encoded answer.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function get(string $key): ?string {
		try {
			$hit = $this->cache?->get($key);
		} catch (Throwable) {
			return null;
		}

		if (is_string($hit) === false || $hit === '') {
			return null;
		}

		return $hit;
	}//end get()

	/**
	 * Keep an encoded answer under a key.
	 *
	 * @param string $key     The key from key().
	 * @param string $encoded The encoded answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function put(string $key, string $encoded): void {
		try {
			$this->cache?->set($key, $encoded, self::TTL);
		} catch (Throwable) {
			// Not kept: the next read builds the answer again.
			return;
		}
	}//end put()

	/**
	 * Make every kept answer unreachable: a schema was written through the mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function forget(): void {
		try {
			$this->cache?->set(self::GENERATION, bin2hex(random_bytes(8)), 0);
		} catch (Throwable) {
			// Without a generation the stamps and the TTL still bound staleness.
			return;
		}
	}//end forget()

	/**
	 * The current write generation.
	 *
	 * @return string The generation, empty before the first write.
	 */
	private function generation(): string {
		try {
			$generation = $this->cache?->get(self::GENERATION);
		} catch (Throwable) {
			return '';
		}

		if (is_string($generation) === false) {
			return '';
		}

		return $generation;
	}//end generation()

	/**
	 * The host-local cache, or null when the host has none.
	 *
	 * @param ICacheFactory|null $cacheFactory The cache factory.
	 *
	 * @return ICache|null
	 */
	private static function localCache(ICacheFactory|null $cacheFactory): ICache|null {
		if ($cacheFactory === null) {
			return null;
		}
		try {
			if ($cacheFactory->isLocalCacheAvailable() === false) {
				return null;
			}

			return $cacheFactory->createLocal('openregister_schema_list');
		} catch (Throwable) {
			// A cache that cannot be built only costs speed: the answer is built as before.
			return null;
		}
	}//end localCache()
}//end class
