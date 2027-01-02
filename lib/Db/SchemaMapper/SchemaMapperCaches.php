<?php

/**
 * SchemaMapperCaches: the cross-request caches SchemaMapper reads, built from one cache factory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache;
use OCP\ICacheFactory;

/**
 * The stored-row cache, the list-answer cache and the probe-answer cache of SchemaMapper.
 *
 * Without a cache factory every cache is disabled and the mapper reads the database each time.
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */
final class SchemaMapperCaches {

	/**
	 * Cross-request cache of stored rows, keyed on id and `updated` stamp.
	 *
	 * @var SchemaRowCache
	 */
	public readonly SchemaRowCache $rows;

	/**
	 * The encoded parameterless list a signed-in reader gets, across requests.
	 *
	 * @var SchemaListAnswerCache
	 */
	public readonly SchemaListAnswerCache $listAnswers;

	/**
	 * Probe answers kept across requests, under the shared catalogue generation; built on first use.
	 *
	 * @var MagicCatalogueCache|null
	 */
	private ?MagicCatalogueCache $lookups = null;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory|null $cacheFactory The factory the caches are built from, or null for disabled caches.
	 */
	public function __construct(
		private readonly ?ICacheFactory $cacheFactory,
	) {
		$this->rows        = new SchemaRowCache(cacheFactory: $cacheFactory);
		$this->listAnswers = new SchemaListAnswerCache(cacheFactory: $cacheFactory);
	}//end __construct()

	/**
	 * The cross-request lookup cache, built on first use.
	 *
	 * @param callable(): string $version Answers the installed app version, asked only when a cache factory is present.
	 *
	 * @return MagicCatalogueCache The cache; a disabled one without a cache factory.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromFactory() is the named constructor of the cache.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function lookups(callable $version): MagicCatalogueCache {
		if ($this->lookups !== null) {
			return $this->lookups;
		}

		$this->lookups = new MagicCatalogueCache(local: null, shared: null);
		if ($this->cacheFactory !== null) {
			$this->lookups = MagicCatalogueCache::fromFactory(factory: $this->cacheFactory, version: $version());
		}

		return $this->lookups;
	}//end lookups()
}//end class
