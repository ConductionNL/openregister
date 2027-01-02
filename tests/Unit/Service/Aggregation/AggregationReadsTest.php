<?php

/**
 * Unit tests for the reads handed to the aggregation runner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationCacheInterface;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The reads carry the sources and the cache they were given.
 */
#[CoversClass(AggregationReads::class)]
#[UsesClass(AggregationSources::class)]
final class AggregationReadsTest extends TestCase {

	/**
	 * The sources and the cache come back as given.
	 *
	 * @return void
	 */
	public function testTheReadsCarryTheirSourcesAndCache(): void {
		$sources = new AggregationSources(catalog: $this->createMock(SchemaCatalogInterface::class), db: $this->createMock(IDBConnection::class));
		$cache   = $this->createMock(AggregationCacheInterface::class);

		$reads = new AggregationReads(sources: $sources, cache: $cache);

		$this->assertSame($sources, $reads->sources);
		$this->assertSame($cache, $reads->cache);
	}//end testTheReadsCarryTheirSourcesAndCache()
}//end class
