<?php

/**
 * The sources domain hands on the harvest and database groups it is given, and no writers unless given them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesHarvest;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see SourcesDomain}, {@see SourcesHarvest} and {@see SourcesDatabase}.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class SourcesDomainTest extends TestCase {

	public function testEachServiceGivenToAGroupIsTheOneTheDomainHandsOn(): void {
		$fetchers      = $this->createMock(SourceFetcherLookupInterface::class);
		$pipeline      = $this->createMock(HarvestPipelineServiceInterface::class);
		$connections   = $this->createMock(DbalConnectionsInterface::class);
		$introspection = $this->createMock(DatabaseIntrospectionInterface::class);
		$preview       = $this->createMock(QueryPreviewInterface::class);

		$domain = new SourcesDomain(
			harvest: new SourcesHarvest(fetcherRegistry: $fetchers, pipeline: $pipeline),
			database: new SourcesDatabase(connectionFactory: $connections, introspectionService: $introspection, queryPreview: $preview),
		);

		$this->assertSame($fetchers, $domain->harvest->fetcherRegistry);
		$this->assertSame($pipeline, $domain->harvest->pipeline);
		$this->assertSame($connections, $domain->database->connectionFactory);
		$this->assertSame($introspection, $domain->database->introspectionService);
		$this->assertSame($preview, $domain->database->queryPreview);
		$this->assertNull($domain->sourceService);
		$this->assertNull($domain->flows);
	}
}//end class
