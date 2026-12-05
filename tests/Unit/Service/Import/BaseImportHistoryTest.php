<?php

/**
 * BaseImportHistoryTest: a history row becomes one audit entry on its parent record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/whole-base-import-matches-the-board/specs/data-import-export/spec.md#REQ-WBB-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseImportHistory;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(BaseImportHistory::class)]
final class BaseImportHistoryTest extends TestCase {

	/**
	 * @var list<ObjectAuditEntry>
	 */
	private array $written = [];

	public function testEachRowBecomesOneEntryOnTheRecordItLinksTo(): void {
		$outcome = $this->history()->write(
			table: $this->table(),
			entry: ['parent' => 'Meldingen', 'column' => 'Melding'],
			pass: $this->pass(uuids: ['1' => 'uuid-a', '2' => 'uuid-b']),
			source: 'nocodb',
			actorId: 'beheer',
			actorName: 'Beheerder'
		);

		$this->assertSame(['table' => 'Statushistorie', 'parent' => 'Meldingen', 'entries' => 3, 'skipped' => 0], $outcome);
		$uuids = array_map(static fn (ObjectAuditEntry $entry): string => $entry->object->getUuid(), $this->written);
		$this->assertSame(['uuid-a', 'uuid-a', 'uuid-b'], $uuids);
		$first = $this->written[0];
		$this->assertSame(BaseImportHistory::ACTION, $first->action);
		$this->assertSame(['beheer', 'Beheerder'], [$first->actorId, $first->actorName]);
		$this->assertSame(
			['source' => 'nocodb', 'table' => 'Statushistorie', 'row' => '10', 'values' => ['Status' => 'Ontvangen', 'Datum' => '2026-11-02']],
			$first->context
		);
	}

	public function testARowWhoseParentWasNotImportedIsCountedAsSkipped(): void {
		$outcome = $this->history()->write(
			table: $this->table(),
			entry: ['parent' => 'Meldingen', 'column' => 'Melding'],
			pass: $this->pass(uuids: ['1' => 'uuid-a']),
			source: 'nocodb'
		);

		$this->assertSame(['entries' => 2, 'skipped' => 1], ['entries' => $outcome['entries'], 'skipped' => $outcome['skipped']]);
		$this->assertCount(2, $this->written);
	}

	public function testARefusedWriteIsSkippedAndTheRestIsWritten(): void {
		$outcome = $this->history(failOn: 'uuid-a')->write(
			table: $this->table(),
			entry: ['parent' => 'Meldingen', 'column' => 'Melding'],
			pass: $this->pass(uuids: ['1' => 'uuid-a', '2' => 'uuid-b']),
			source: 'nocodb'
		);

		$this->assertSame([1, 2], [$outcome['entries'], $outcome['skipped']]);
	}

	private function history(string $failOn=''): BaseImportHistory {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturnCallback(
			static function (string $id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid($id);
				return $object;
			}
		);

		$trail = $this->createMock(ObjectAuditRecorderInterface::class);
		$trail->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $entry) use ($failOn): void {
				if ($entry->object->getUuid() === $failOn) {
					throw new RuntimeException('trail refused');
				}

				$this->written[] = $entry;
			}
		);

		return new BaseImportHistory(objects: $objects, trail: $trail);
	}

	private function table(): BaseTable {
		return new BaseTable(
			name: 'Statushistorie',
			columns: [
				new BaseColumn(name: 'Status', type: BaseColumn::TYPE_STRING),
				new BaseColumn(name: 'Datum', type: BaseColumn::TYPE_DATE),
				new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, linkTable: 'Meldingen'),
			],
			rows: [
				'10' => ['Status' => 'Ontvangen', 'Datum' => '2026-11-02', 'Melding' => ['1']],
				'11' => ['Status' => 'In behandeling', 'Datum' => '2026-11-03', 'Melding' => ['1']],
				'12' => ['Status' => 'Ontvangen', 'Datum' => '2026-11-04', 'Melding' => ['2']],
			]
		);
	}

	private function pass(array $uuids): BaseImportPass {
		$pass = new BaseImportPass(
			set: new BaseSet(name: 'b', source: 'nocodb', tables: [new BaseTable(name: 'Meldingen', columns: [], rows: [])]),
			proposal: [],
			registerId: 1,
			schemaIds: [],
			policy: 'upsert',
			user: null
		);
		foreach ($uuids as $rowId => $uuid) {
			$pass->remember(table: 'Meldingen', rowId: (string) $rowId, uuid: $uuid);
		}

		return $pass;
	}
}
