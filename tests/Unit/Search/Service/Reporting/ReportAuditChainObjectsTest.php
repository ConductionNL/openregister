<?php

/**
 * ReportAuditChainObjectsTest
 *
 * Unit tests for the uuid reader of an audit-chain section.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainObjects;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainObjects::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportAuditChainObjectsTest extends TestCase {

	private function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']],
			section: ['filters' => ['status' => 'open']]
		);
	}

	/**
	 * A reader that returns the given rows and records the filter it was asked with.
	 */
	private function rows(array $rows, ?array &$seenFilter = null): ReportRowReader {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([$this->createMock(Register::class), $this->createMock(Schema::class)]);
		$reader->method('rows')->willReturnCallback(
			static function (Register $register, Schema $schema, array $filter, array $fields) use ($rows, &$seenFilter) {
				$seenFilter = $filter;
				yield from $rows;
			}
		);

		return $reader;
	}

	public function testTheUuidsComeFromTheSelfBlockOrTheRowIdAndEmptyOnesAreDropped(): void {
		$user = $this->createMock(ReportAuditUser::class);
		$user->expects($this->once())->method('assertMayRead');
		$rows = [
			['@self' => ['id' => 'uuid-1']],
			['id' => 'uuid-2'],
			['@self' => ['id' => ''], 'id' => 'ignored-because-self-wins-but-empty'],
			['name' => 'no id at all'],
		];

		$uuids = (new ReportAuditChainObjects(rows: $this->rows($rows), reader: $user))->uuids(
			source: $this->source(),
			period: new ReportPeriod('2026-01-01', '2026-03-31')
		);

		$this->assertSame(['uuid-1', 'uuid-2'], $uuids);
	}

	public function testTheRowsAreReadForThePeriodOnTheSourceFilter(): void {
		$user = $this->createMock(ReportAuditUser::class);
		$source = $this->source();
		$seen = null;

		(new ReportAuditChainObjects(rows: $this->rows([], $seen), reader: $user))->uuids(
			source: $source,
			period: new ReportPeriod('2026-01-01', '2026-03-31')
		);

		$this->assertSame('open', $seen['status']);
		$this->assertSame('2026-01-01', $seen[$source->dateField]['gte']);
		$this->assertSame('2026-04-01', $seen[$source->dateField]['lt']);
	}

	public function testACallerWhoMayNotReadTheAuditTrailReadsNoRows(): void {
		$user = $this->createMock(ReportAuditUser::class);
		$user->method('assertMayRead')->willThrowException(new NotAuthorizedException(message: 'no'));
		$reader = $this->createMock(ReportRowReader::class);
		$reader->expects($this->never())->method('rows');

		$this->expectException(NotAuthorizedException::class);

		(new ReportAuditChainObjects(rows: $reader, reader: $user))->uuids(
			source: $this->source(),
			period: new ReportPeriod('2026-01-01', '2026-03-31')
		);
	}
}
