<?php

/**
 * OpenRegister CompiledShapes
 *
 * The compiled shapes of a schema, built once per slice set and cached.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);
namespace OCA\OpenRegister\Service\Shacl;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Compile once, validate often (design section 4.2).
 *
 * The compiled tree is kept per (schema id, schema version, fingerprint of
 * the slice bodies, compiler version) in the distributed cache
 * `openregister-shacl` for 24 hours, and in this instance for the rest of
 * the request, so no write pays the parse. Raise COMPILER_VERSION whenever
 * the shape of the compiled tree changes.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class CompiledShapes {

	/**
	 * The version of the compiled tree's shape, part of the cache key.
	 */
	public const COMPILER_VERSION = '1';

	/**
	 * How long a compiled tree stays in the distributed cache, in seconds.
	 */
	public const TTL = 86400;

	/**
	 * The distributed cache.
	 *
	 * @var ICache
	 */
	private ICache $cache;

	/**
	 * The trees compiled or read in this request, by cache key.
	 *
	 * @var array<string, array{shapes: array<string, array<string, mixed>>}>
	 */
	private array $request = [];

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory.
	 * @param ShapeCompiler $compiler     The compiler.
	 */
	public function __construct(
		ICacheFactory $cacheFactory,
		private readonly ShapeCompiler $compiler=new ShapeCompiler(),
	) {
		$this->cache = $cacheFactory->createDistributed('openregister-shacl');
	}//end __construct()

	/**
	 * The compiled shapes of a schema version and its attached slices.
	 *
	 * @param int|string                       $schemaId      The schema id.
	 * @param int|string                       $schemaVersion The schema version.
	 * @param array<int, array<string, mixed>> $slices        The `configuration.shacl.shapes` entries.
	 *
	 * @return array{shapes: array<string, array<string, mixed>>}
	 *
	 * @throws \InvalidArgumentException When a slice does not parse.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ShapeGraph is built through its named constructor, and its fingerprint is a pure function of the slices.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function for(int|string $schemaId, int|string $schemaVersion, array $slices): array {
		$key = implode('-', ['shapes', $schemaId, $schemaVersion, ShapeGraph::fingerprintOf(slices: $slices), self::COMPILER_VERSION]);
		if (isset($this->request[$key]) === true) {
			return $this->request[$key];
		}

		$cached = $this->cached(key: $key);
		if ($cached !== null) {
			$this->request[$key] = $cached;
			return $cached;
		}

		$compiled = $this->compiler->compile(shapes: ShapeGraph::fromSlices(slices: $slices)->graph);
		$this->cache->set($key, $compiled, self::TTL);
		$this->request[$key] = $compiled;

		return $compiled;
	}//end for()

	/**
	 * The compiled shapes the distributed cache holds under a key.
	 *
	 * @param string $key The cache key.
	 *
	 * @return array{shapes: array<string, array<string, mixed>>}|null The compiled shapes, or null when the cache holds none.
	 */
	private function cached(string $key): ?array {
		$cached = $this->cache->get($key);
		if (is_array($cached) === false || is_array($cached['shapes'] ?? null) === false) {
			return null;
		}

		// The cache holds only what compile() wrote under this key.
		// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- Psalm only reads @var from a /** */ block.
		/** @var array{shapes: array<string, array<string, mixed>>} $compiled */
		$compiled = ['shapes' => $cached['shapes']];

		return $compiled;
	}//end cached()
}//end class
