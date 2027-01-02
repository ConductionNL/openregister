<?php

/**
 * Direct tests for BaseImportPass: remember/uuidOf, rowsOf() and pendingLinks().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseColumnLink;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseImportPass::class)]
#[UsesClass(BaseImportTarget::class)]
#[UsesClass(BaseImportWriteMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(BaseColumnLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseAttachments::class)]
final class BaseImportPassTest extends TestCase {

	/**
	 * A remembered row answers its uuid; an unknown table or row answers null.
	 *
	 * @return void
	 */
	public function testRememberAndUuidOf(): void {
		$pass = $this->pass([]);
		$pass->remember('klanten', ['1' => 'u-1', '3' => 'u-3']);
		$pass->remember('klanten', ['3' => 'u-3b']);

		$this->assertSame('u-1', $pass->uuidOf('klanten', '1'));
		$this->assertSame('u-3b', $pass->uuidOf('klanten', '3'), 'A row remembered again takes its new object.');
		$this->assertNull($pass->uuidOf('klanten', '2'));
		$this->assertNull($pass->uuidOf('orders', '1'));
	}

	/**
	 * A table the base does not hold has no rows.
	 *
	 * @return void
	 */
	public function testUnknownTableHasNoRows(): void {
		$this->assertSame([], $this->pass([])->rowsOf('nergens', false));
	}

	/**
	 * Plain cells come through under the proposal's property name, files as their names, the source row id first.
	 *
	 * @return void
	 */
	public function testPlainAndFileCellsUnderProposedNames(): void {
		$pass = $this->pass(['klanten' => ['columns' => ['Naam' => 'naam']]]);

		$rows = $pass->rowsOf('klanten', false);

		$this->assertSame(
			[
				['sourceRowId' => '1', 'naam' => 'Jansen BV', 'Plaats' => 'Zuidwaard', 'Bijlage' => ['offerte.pdf']],
				['sourceRowId' => '2', 'naam' => 'De Vries', 'Plaats' => null, 'Bijlage' => []],
			],
			$rows
		);
		$this->assertSame([], $pass->pendingLinks());
	}

	/**
	 * On the first pass a link to a table not imported yet, or to its own table, is left out and the table
	 * counted as having pending links; table names come back as strings, numeric ones included.
	 *
	 * @return void
	 */
	public function testFirstPassDefersLinksToUnimportedAndOwnTables(): void {
		$pass = $this->pass([]);

		$orders = $pass->rowsOf('2024', false);

		$this->assertSame([['sourceRowId' => '10', 'Bedrag' => 50]], $orders);
		$this->assertSame(['2024'], $pass->pendingLinks());
	}

	/**
	 * A table without rows yields no rows and is not counted as pending, even with a link the first pass defers.
	 *
	 * @return void
	 */
	public function testEmptyTableWithDeferredLinkIsNotPending(): void {
		$pass = $this->pass([]);

		$this->assertSame([], $pass->rowsOf('leeg', false));
		$this->assertSame([], $pass->pendingLinks());
	}

	/**
	 * A link to its own table stays deferred on the first pass even when rows of that table are known.
	 *
	 * @return void
	 */
	public function testFirstPassDefersOwnTableLinksEvenWhenKnown(): void {
		$pass = $this->pass([]);
		$pass->remember('klanten', ['1' => 'u-1']);
		$pass->remember('2024', ['11' => 'o-11']);

		$rows = $pass->rowsOf('2024', false);

		$this->assertSame([['sourceRowId' => '10', 'Bedrag' => 50, 'Klant' => ['u-1']]], $rows);
		$this->assertSame(['2024'], $pass->pendingLinks());
	}

	/**
	 * A link to a table already imported resolves on the first pass: many as a list, one as the first uuid.
	 *
	 * @return void
	 */
	public function testFirstPassResolvesLinksToImportedTables(): void {
		$pass = $this->pass([]);
		$pass->remember('klanten', ['1' => 'u-1']);
		$pass->remember('klanten', ['2' => 'u-2']);

		$rows = $pass->rowsOf('contacten', false);

		$this->assertSame(
			[['sourceRowId' => 'c1', 'Klanten' => ['u-1', 'u-2'], 'Hoofdklant' => 'u-2']],
			$rows
		);
		$this->assertSame([], $pass->pendingLinks());
	}

	/**
	 * The deferred pass resolves every link, own table included; ids it does not know drop out, a single
	 * link without a known id is null.
	 *
	 * @return void
	 */
	public function testDeferredPassResolvesWhatItKnows(): void {
		$pass = $this->pass([]);
		$pass->remember('klanten', ['1' => 'u-1']);
		$pass->remember('2024', ['10' => 'o-10']);

		$rows = $pass->rowsOf('2024', true);

		$this->assertSame(
			[['sourceRowId' => '10', 'Bedrag' => 50, 'Klant' => ['u-1'], 'Vorige' => null]],
			$rows
		);
		$this->assertSame([], $pass->pendingLinks());
	}

	/**
	 * A pass over a small base: klanten (plain + file), contacten (links to klanten) and 2024 (links to
	 * klanten and to itself).
	 *
	 * @param array<string, mixed> $schemas The proposal's schemas.
	 *
	 * @return BaseImportPass
	 */
	private function pass(array $schemas): BaseImportPass {
		$file    = ['name' => 'offerte.pdf', 'size' => 10, 'mime' => 'application/pdf', 'url' => 'https://x/o.pdf', 'entry' => 'o.pdf'];
		$klanten = new BaseTable(
			'klanten',
			[
				new BaseColumn('Naam', BaseColumn::TYPE_STRING),
				new BaseColumn('Plaats', BaseColumn::TYPE_STRING),
				new BaseColumn('Bijlage', BaseColumn::TYPE_FILE),
			],
			[
				1 => ['Naam' => 'Jansen BV', 'Plaats' => 'Zuidwaard', 'Bijlage' => [$file]],
				2 => ['Naam' => 'De Vries', 'Bijlage' => 'geen'],
			]
		);
		$contacten = new BaseTable(
			'contacten',
			[new BaseColumn('Klanten', BaseColumn::TYPE_LINK, new BaseColumnLink('klanten')), new BaseColumn('Hoofdklant', BaseColumn::TYPE_LINK, new BaseColumnLink('klanten', false))],
			['c1' => ['Klanten' => [1, 2, 9], 'Hoofdklant' => [2, 1]]]
		);
		$orders = new BaseTable(
			'2024',
			[
				new BaseColumn('Bedrag', BaseColumn::TYPE_NUMBER),
				new BaseColumn('Klant', BaseColumn::TYPE_LINK, new BaseColumnLink('klanten')),
				new BaseColumn('Vorige', BaseColumn::TYPE_LINK, new BaseColumnLink('2024', false)),
			],
			[10 => ['Bedrag' => 50, 'Klant' => [1], 'Vorige' => [11]]]
		);

		$leeg = new BaseTable('leeg', [new BaseColumn('Order', BaseColumn::TYPE_LINK, new BaseColumnLink('2024'))], []);

		return new BaseImportPass(
			new BaseSet('crm', 'airtable', [$klanten, $contacten, $orders, $leeg]),
			['schemas' => $schemas],
			new BaseImportTarget(6, []),
			new BaseImportWriteMode('skip', null)
		);
	}
}
