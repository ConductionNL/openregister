<?php

/**
 * Builds the sources bundles around mocks for the SourceSyncActions and SourceDatabaseActions tests.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional mock calls.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Controller\Support\SourcesDatabaseReading;
use OCA\OpenRegister\Controller\Support\SourcesDomain;
use OCA\OpenRegister\Controller\Support\SourcesFetching;
use OCA\OpenRegister\Controller\Support\SourcesHarvesting;
use OCA\OpenRegister\Controller\Support\SourcesPlatform;
use OCA\OpenRegister\Controller\Support\SourcesWriting;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;

/**
 * Shared set-up: a domain bundle over the given mocks and a translator that returns its text.
 */
abstract class SourceActionsTestCase extends TestCase {

	/**
	 * A domain bundle; every collaborator not given is a mock that is never configured.
	 *
	 * @param array<string, object|null> $parts Mocks by role: fetchers, pipeline, flows, connections, introspection, preview.
	 *
	 * @return SourcesDomain
	 */
	protected function domain(array $parts = []): SourcesDomain {
		return new SourcesDomain(
			harvesting: new SourcesHarvesting(
				fetching: new SourcesFetching(
					fetcherRegistry: $parts['fetchers'] ?? $this->createMock(SourceFetcherLookupInterface::class),
					pipeline: $parts['pipeline'] ?? $this->createMock(HarvestPipelineServiceInterface::class)
				),
				writing: new SourcesWriting(flows: $parts['flows'] ?? null)
			),
			database: new SourcesDatabase(
				reading: new SourcesDatabaseReading(
					connectionFactory: $parts['connections'] ?? $this->createMock(DbalConnectionsInterface::class),
					introspectionService: $parts['introspection'] ?? $this->createMock(DatabaseIntrospectionInterface::class)
				),
				queryPreview: $parts['preview'] ?? $this->createMock(QueryPreviewInterface::class)
			)
		);
	}//end domain()

	/**
	 * A platform bundle whose translator returns the text unchanged.
	 *
	 * @return SourcesPlatform
	 */
	protected function platform(): SourcesPlatform {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new SourcesPlatform(
			config: $this->createMock(IAppConfig::class),
			l10n: $l10n,
			crypto: $this->createMock(ICrypto::class)
		);
	}//end platform()

	/**
	 * A flow writer mock, for the tests that name a flow.
	 *
	 * @return StoredFlowWriterInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	protected function flows(): StoredFlowWriterInterface {
		return $this->createMock(StoredFlowWriterInterface::class);
	}//end flows()
}//end class
