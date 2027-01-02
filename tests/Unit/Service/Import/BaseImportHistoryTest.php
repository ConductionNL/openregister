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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectActivityAuditInterface;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseColumnLink;
use OCA\OpenRegister\Service\Import\BaseHistoryWrite;
use OCA\OpenRegister\Service\Import\BaseImportHistory;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(BaseImportHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(BaseColumnLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseHistoryWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPass::class)]
#[UsesClass(BaseImportTarget::class)]
#[UsesClass(BaseImportWriteMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
final class BaseImportHistoryTest extends TestCase {

	/**
	 * @var list<array{uuid: string, action: string, context: array<string, mixed>}>
	 */
	private array $written = [];

	public function testEachRowBecomesOneEntryOnTheRecordItLinksTo(): void {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('beheer');
		$actor->method('getDisplayName')->willReturn('Beheerder');
		$outcome = $this->history()->write(
			write: new BaseHistoryWrite(
				table: $this->table(),
				entry: ['parent' => 'Meldingen', 'column' => 'Melding'],
				source: 'nocodb',
				actor: $actor
			),
			pass: $this->pass(uuids: ['1' => 'uuid-a', '2' => 'uuid-b'])
		);

		$this->assertSame(['table' => 'Statushistorie', 'parent' => 'Meldingen', 'entries' => 3, 'skipped' => 0], $outcome);
		$this->assertSame(['uuid-a', 'uuid-a', 'uuid-b'], array_column($this->written, 'uuid'));
		$first = $this->written[0];
		$this->assertSame(BaseImportHistory::ACTION, $first['action']);
		$this->assertSame(
			[
				'source' => 'nocodb',
				'table' => 'Statushistorie',
				'row' => '10',
				'values' => ['Status' => 'Ontvangen', 'Datum' => '2026-11-02'],
				'importedBy' => 'beheer',
				'importedByName' => 'Beheerder',
			],
			$first['context']
		);
	}

	public function testARowWhoseParentWasNotImportedIsCountedAsSkipped(): void {
		$outcome = $this->history()->write(
			write: new BaseHistoryWrite(table: $this->table(), entry: ['parent' => 'Meldingen', 'column' => 'Melding'], source: 'nocodb'),
			pass: $this->pass(uuids: ['1' => 'uuid-a'])
		);

		$this->assertSame(['entries' => 2, 'skipped' => 1], ['entries' => $outcome['entries'], 'skipped' => $outcome['skipped']]);
		$this->assertCount(2, $this->written);
	}

	public function testARefusedWriteIsSkippedAndTheRestIsWritten(): void {
		$outcome = $this->history(failOn: 'uuid-a')->write(
			write: new BaseHistoryWrite(table: $this->table(), entry: ['parent' => 'Meldingen', 'column' => 'Melding'], source: 'nocodb'),
			pass: $this->pass(uuids: ['1' => 'uuid-a', '2' => 'uuid-b'])
		);

		$this->assertSame([1, 2], [$outcome['entries'], $outcome['skipped']]);
	}

	private function history(string $failOn=''): BaseImportHistory {
		$trail = $this->createMock(ObjectActivityAuditInterface::class);
		$trail->method('record')->willReturnCallback(
			function (string $objectUuid, string $action, array $context) use ($failOn): void {
				if ($objectUuid === $failOn) {
					throw new RuntimeException('trail refused');
				}

				$this->written[] = ['uuid' => $objectUuid, 'action' => $action, 'context' => $context];
			}
		);

		return new BaseImportHistory(trail: $trail);
	}

	private function table(): BaseTable {
		return new BaseTable(
			name: 'Statushistorie',
			columns: [
				new BaseColumn(name: 'Status', type: BaseColumn::TYPE_STRING),
				new BaseColumn(name: 'Datum', type: BaseColumn::TYPE_DATE),
				new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Meldingen')),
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
			target: new BaseImportTarget(registerId: 1, schemaIds: []),
			mode: new BaseImportWriteMode(policy: 'upsert', user: null)
		);
		$pass->remember(table: 'Meldingen', rows: $uuids);

		return $pass;
	}
}
