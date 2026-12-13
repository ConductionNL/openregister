<?php

/**
 * Which probes a consistency check runs, and how a probe that does not apply
 * on this instance is reported.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\ConsistencyCheckService;
use OCA\OpenRegister\Service\Operations\IndexReconciliationProbes;
use OCA\OpenRegister\Service\Operations\PublishedDigestProbes;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Probe-set tests for {@see ConsistencyCheckService}.
 */
class ConsistencyCheckServiceProbeSetTest extends TestCase {

	/**
	 * A probe with a fixed title, for the probe-set tests.
	 *
	 * @param string $title The probe title.
	 *
	 * @return array<string, mixed> The probe.
	 */
	private static function probe(string $title): array {
		return [
			'title' => $title,
			'description' => $title.' described.',
			'query' => static fn (IQueryBuilder $qb): IQueryBuilder => $qb,
		];
	}//end probe()

	/**
	 * Without probes handed in, the shipped probes come first, then the index probes, then the digest probes.
	 *
	 * @return void
	 */
	public function testAddedProbesFollowTheShippedSetInOrder(): void {
		$index = $this->createMock(IndexReconciliationProbes::class);
		$index->method('probes')->willReturn(['index-a' => self::probe('A'), 'shared' => self::probe('from index')]);
		$digest = $this->createMock(PublishedDigestProbes::class);
		$digest->method('probes')->willReturn(['shared' => self::probe('from digest'), 'digest-b' => self::probe('B')]);

		$service = new ConsistencyCheckService(
			db: $this->createMock(IDBConnection::class),
			indexProbes: $index,
			digestProbes: $digest
		);

		$this->assertSame(
			['orphan-relations', 'orphan-follows', 'runs-never-closed', 'index-a', 'shared', 'digest-b'],
			$service->slugs()
		);
	}//end testAddedProbesFollowTheShippedSetInOrder()

	/**
	 * Probes handed in replace the shipped set and nothing is added to them.
	 *
	 * @return void
	 */
	public function testProbesHandedInAreTheWholeSet(): void {
		$index = $this->createMock(IndexReconciliationProbes::class);
		$index->expects($this->never())->method('probes');

		$service = new ConsistencyCheckService(
			db: $this->createMock(IDBConnection::class),
			probes: ['only' => self::probe('Only')],
			indexProbes: $index
		);

		$this->assertSame(['only'], $service->slugs());
	}//end testProbesHandedInAreTheWholeSet()

	/**
	 * A probe that does not apply is reported as not run, without building its query.
	 *
	 * @return void
	 */
	public function testASkippedProbeIsUnavailableAndNeverQueried(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$service = new ConsistencyCheckService(
			db: $db,
			probes: ['vectors' => self::probe('Vectors') + ['skip' => 'Vectorisation is off.']]
		);

		$this->assertSame(
			[
				'slug' => 'vectors',
				'title' => 'Vectors',
				'description' => 'Vectors described.',
				'count' => 0,
				'objects' => [],
				'unavailable' => 'Vectorisation is off.',
			],
			$service->checkOne(slug: 'vectors')
		);
	}//end testASkippedProbeIsUnavailableAndNeverQueried()
}//end class
