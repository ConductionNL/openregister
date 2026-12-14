<?php

/**
 * OasMetaSchemaCheck: the OpenAPI 3.1 meta-schema verdict of a generated
 * document, remembered per document.
 *
 * Validating a generated document against the meta-schema is most of the
 * cost of every OAS request (the all-registers document of a fresh install:
 * ~160 of ~290 ms). The verdict depends only on the document, the meta-schema
 * and the validator's code, so it is kept in the distributed cache under a
 * hash of the first two and OpenRegister's version: an unchanged document is
 * judged once, any change to a register or schema makes a new document and so
 * a new key. The findings are the same either way; only the work is skipped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-performance-impact-of-validation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * Meta-schema findings of a document, judged once per distinct document.
 */
class OasMetaSchemaCheck {
	/**
	 * Distributed cache prefix.
	 */
	private const CACHE_PREFIX = 'openregister_oas_meta_verdict';

	/**
	 * How long a verdict is kept (seconds).
	 */
	private const TTL = 86400;

	/**
	 * The cache, once asked for; false when none is available.
	 *
	 * @var ICache|false|null
	 */
	private ICache|false|null $cache = null;

	/**
	 * @param ICacheFactory|null $cacheFactory Distributed cache; without one every document is judged.
	 * @param IAppManager|null   $appManager   OpenRegister's version is part of the key, so an upgraded validator judges again.
	 */
	public function __construct(
		private readonly ?ICacheFactory $cacheFactory = null,
		private readonly ?IAppManager $appManager = null,
	) {
	}//end __construct()

	/**
	 * The meta-schema violations of a document: remembered when this document
	 * was judged before, otherwise judged by the validator and remembered.
	 *
	 * @param OasRequestValidator  $validator The validator.
	 * @param array<string, mixed> $oas       The generated document.
	 * @param array<string, mixed> $meta      The meta-schema.
	 *
	 * @return array<int, array{path: string, message: string}> The violations; empty when the document is valid.
	 *
	 * @spec openspec/specs/oas-validation/spec.md#requirement-performance-impact-of-validation
	 */
	public function errors(OasRequestValidator $validator, array $oas, array $meta): array {
		$cache = $this->cache();
		$key = null;
		if ($cache !== null) {
			$key = $this->key(oas: $oas, meta: $meta);
			$known = $this->remembered(cache: $cache, key: $key);
			if ($known !== null) {
				return $known;
			}
		}

		$errors = $validator->validate(body: $oas, schema: $meta);
		if ($cache !== null && $key !== null) {
			$this->remember(cache: $cache, key: $key, errors: $errors);
		}

		return $errors;
	}//end errors()

	/**
	 * The cache key of a document: its hash, the meta-schema's hash and OpenRegister's version.
	 *
	 * @param array<string, mixed> $oas  The generated document.
	 * @param array<string, mixed> $meta The meta-schema.
	 *
	 * @return string The key.
	 */
	private function key(array $oas, array $meta): string {
		$version = (string)($this->appManager?->getAppVersion('openregister') ?? '');

		return hash('xxh128', (string)json_encode($oas))
			.'-'.hash('xxh128', (string)json_encode($meta))
			.'-'.hash('xxh128', $version);
	}//end key()

	/**
	 * A remembered verdict, or null when there is none (or it is unreadable).
	 *
	 * @param ICache $cache The cache.
	 * @param string $key   The key.
	 *
	 * @return array<int, array{path: string, message: string}>|null The violations, or null.
	 */
	private function remembered(ICache $cache, string $key): ?array {
		$stored = self::storedString(cache: $cache, key: $key);
		if ($stored === null) {
			return null;
		}

		return self::errorList(stored: $stored);
	}//end remembered()

	/**
	 * The cached text under a key; null when the cache fails or holds no text.
	 *
	 * @param ICache $cache The cache.
	 * @param string $key   The key.
	 *
	 * @return string|null The stored text.
	 */
	private static function storedString(ICache $cache, string $key): ?string {
		try {
			$stored = $cache->get($key);
		} catch (Throwable) {
			return null;
		}

		if (is_string($stored) === false) {
			return null;
		}

		return $stored;
	}//end storedString()

	/**
	 * A remembered verdict read back: a list of errors with a path and a message each.
	 *
	 * @param string $stored The stored JSON.
	 *
	 * @return list<array{path: string, message: string}>|null The errors, or null when it is not such a list.
	 */
	private static function errorList(string $stored): ?array {
		$errors = json_decode($stored, true);
		if (is_array($errors) === false || array_is_list($errors) === false) {
			return null;
		}

		if (self::allErrors(errors: $errors) === false) {
			return null;
		}

		return $errors;
	}//end errorList()

	/**
	 * Whether every entry of a list is an error with a text path and message.
	 *
	 * @param list<mixed> $errors The entries.
	 *
	 * @return bool True when all are errors.
	 */
	private static function allErrors(array $errors): bool {
		foreach ($errors as $error) {
			if (self::isError(error: $error) === false) {
				return false;
			}
		}

		return true;
	}//end allErrors()

	/**
	 * Whether one entry is an error with a text path and message.
	 *
	 * @param mixed $error The entry.
	 *
	 * @return bool True for an error.
	 */
	private static function isError(mixed $error): bool {
		return is_array($error) === true && is_string($error['path'] ?? null) === true && is_string($error['message'] ?? null) === true;
	}//end isError()

	/**
	 * Remember a verdict; a cache that refuses it is ignored.
	 *
	 * @param ICache                                           $cache  The cache.
	 * @param string                                           $key    The key.
	 * @param array<int, array{path: string, message: string}> $errors The violations.
	 *
	 * @return void
	 */
	private function remember(ICache $cache, string $key, array $errors): void {
		try {
			$cache->set($key, (string)json_encode(array_values($errors)), self::TTL);
		} catch (Throwable) {
			// Not remembered: the next request judges the document again.
		}
	}//end remember()

	/**
	 * The distributed cache, or null when none is configured.
	 *
	 * @return ICache|null The cache.
	 */
	private function cache(): ?ICache {
		if ($this->cache === null) {
			// Settled before asking, so a factory that fails is not asked again.
			$this->cache = false;
			$this->cache = $this->availableCache();
		}

		if ($this->cache === false) {
			return null;
		}

		return $this->cache;
	}//end cache()

	/**
	 * The distributed cache, or false when there is no factory or no cache available.
	 *
	 * @return ICache|false The cache.
	 */
	private function availableCache(): ICache|false {
		if ($this->cacheFactory !== null && $this->cacheFactory->isAvailable() === true) {
			return $this->cacheFactory->createDistributed(self::CACHE_PREFIX);
		}

		return false;
	}//end availableCache()
}//end class
