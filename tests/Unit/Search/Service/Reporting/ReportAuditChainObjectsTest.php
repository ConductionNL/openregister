<?php

/**
 * ReportAuditChainObjects: the uuids of an audit-chain section's objects in the period.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use Generator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainObjects;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditUser;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * Who may read, which objects are read, and which uuids come back.
 */
class ReportAuditChainObjectsTest extends TestCase {

	/**
	 * A section on register `zaken`, schema `zaak`, dated by `closedAt`, counting closed cases.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'zaak']],
			section: ['type' => 'audit-chain', 'dateField' => 'closedAt', 'filters' => ['status' => 'closed']]
		);
	}//end source()

	/**
	 * A user check that lets the caller read the audit trail.
	 *
	 * @return ReportAuditUser
	 */
	private function allowed(): ReportAuditUser {
		$user = $this->createMock(originalClassName: ReportAuditUser::class);
		$user->expects($this->once())->method(constraint: 'assertMayRead');
		return $user;
	}//end allowed()

	/**
	 * A row reader that returns the given rows and keeps the arguments it was asked with.
	 *
	 * @param list<array<string, mixed>> $rows  The rows to return.
	 * @param array<string, mixed>       $asked Filled with the pair references and the filter.
	 *
	 * @return ReportRowReader
	 */
	private function reader(array $rows, array &$asked): ReportRowReader {
		$reader = $this->createMock(originalClassName: ReportRowReader::class);
		$reader->method('pair')->willReturnCallback(
			static function (string $registerRef, string $schemaRef) use (&$asked): array {
				$asked['pair'] = [$registerRef, $schemaRef];
				return [new Register(), new Schema()];
			}
		);
		$reader->method('rows')->willReturnCallback(
			static function (Register $register, Schema $schema, array $filter, array $fields) use ($rows, &$asked): Generator {
				$asked['filter'] = $filter;
				$asked['fields'] = $fields;
				yield from $rows;
			}
		);
		return $reader;
	}//end reader()

	/**
	 * The uuid comes from `@self.id`, else from `id`; a row without either is left out, in row order.
	 *
	 * @return void
	 */
	public function testItReturnsTheUuidsOfTheRowsInOrderAndSkipsRowsWithoutOne(): void {
		$asked = [];
		$rows = [
			['@self' => ['id' => 'uuid-a'], 'id' => 'ignored'],
			['id' => 'uuid-b'],
			['title' => 'no id at all'],
			['@self' => ['id' => ''], 'id' => ''],
			['@self' => ['id' => 'uuid-c']],
		];
		$objects = new ReportAuditChainObjects(rows: $this->reader(rows: $rows, asked: $asked), reader: $this->allowed());

		$uuids = $objects->uuids(source: self::source(), period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'));

		$this->assertSame(expected: ['uuid-a', 'uuid-b', 'uuid-c'], actual: $uuids);
	}//end testItReturnsTheUuidsOfTheRowsInOrderAndSkipsRowsWithoutOne()

	/**
	 * The rows are read from the section's register and schema, with its own filter narrowed to the period on its date field.
	 *
	 * @return void
	 */
	public function testItReadsTheSectionsSourceNarrowedToThePeriod(): void {
		$asked = [];
		$objects = new ReportAuditChainObjects(rows: $this->reader(rows: [], asked: $asked), reader: $this->allowed());
		$period = new ReportPeriod(from: '2026-01-01', to: '2026-03-31');

		$this->assertSame(expected: [], actual: $objects->uuids(source: self::source(), period: $period));
		$this->assertSame(expected: ['zaken', 'zaak'], actual: $asked['pair']);
		$this->assertSame(expected: [], actual: $asked['fields']);
		$this->assertSame(expected: 'closed', actual: $asked['filter']['status']);
		$this->assertSame(
			expected: $period->narrow(filter: ['status' => 'closed'], field: 'closedAt')['closedAt'],
			actual: $asked['filter']['closedAt']
		);
		$this->assertSame(expected: '2026-01-01', actual: $asked['filter']['closedAt']['gte']);
	}//end testItReadsTheSectionsSourceNarrowedToThePeriod()

	/**
	 * A caller who may not read the audit trail is refused before any object is read.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotReadTheAuditTrailIsRefusedBeforeAnythingIsRead(): void {
		$user = $this->createMock(originalClassName: ReportAuditUser::class);
		$user->method('assertMayRead')->willThrowException(new NotAuthorizedException(message: 'No audit trail for you'));
		$reader = $this->createMock(originalClassName: ReportRowReader::class);
		$reader->expects($this->never())->method(constraint: 'pair');
		$reader->expects($this->never())->method(constraint: 'rows');
		$objects = new ReportAuditChainObjects(rows: $reader, reader: $user);

		$this->expectException(exception: NotAuthorizedException::class);
		$objects->uuids(source: self::source(), period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'));
	}//end testACallerWhoMayNotReadTheAuditTrailIsRefusedBeforeAnythingIsRead()
}//end class
