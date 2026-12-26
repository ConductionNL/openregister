<?php

/**
 * ImportedRowHistory: a row's @self.history is read, checked and ordered oldest first.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\ImportedRowHistory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */
#[CoversClass(ImportedRowHistory::class)]
final class ImportedRowHistoryTest extends TestCase {

	/**
	 * Entries come back oldest first, in UTC, with author, display name and changes.
	 *
	 * @return void
	 */
	public function testEntriesAreCheckedAndOrderedOldestFirst(): void {
		$entries = ImportedRowHistory::entries(
			history: [
				['action' => 'update', 'at' => '2025-02-01T10:00:00+01:00', 'user' => 'bob', 'changed' => ['status' => ['old' => 'open', 'new' => 'done']]],
				['action' => 'create', 'at' => '2024-01-01T00:00:00Z', 'user' => 'alice', 'userName' => 'Alice'],
			]
		);

		$this->assertSame(['create', 'update'], array_column($entries, 'action'));
		$this->assertSame('2024-01-01T00:00:00+00:00', $entries[0]['occurredAt']->format('c'));
		$this->assertSame('2025-02-01T09:00:00+00:00', $entries[1]['occurredAt']->format('c'));
		$this->assertSame(['alice', 'Alice'], [$entries[0]['user'], $entries[0]['userName']]);
		$this->assertSame([null, []], [$entries[1]['userName'], $entries[0]['changed']]);
		$this->assertSame(['status' => ['old' => 'open', 'new' => 'done']], $entries[1]['changed']);
	}//end testEntriesAreCheckedAndOrderedOldestFirst()

	/**
	 * An entry without a moment names itself in the error.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAMomentIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('@self.history entry 1 has no moment (at).');

		ImportedRowHistory::entries(history: [['action' => 'create', 'at' => '2024-01-01'], ['action' => 'update']]);
	}//end testAnEntryWithoutAMomentIsRefused()

	/**
	 * An unreadable moment, a missing action and a non-list history are refused.
	 *
	 * @return void
	 */
	public function testBadEntriesAreRefused(): void {
		$bad = [
			'unreadable moment' => [['action' => 'update', 'at' => 'not a date']],
			'missing action' => [['at' => '2024-01-01']],
			'entry not an object' => ['update'],
			'not a list' => ['first' => ['action' => 'update', 'at' => '2024-01-01']],
		];
		foreach ($bad as $case => $history) {
			try {
				ImportedRowHistory::entries(history: $history);
				$this->fail('Accepted: '.$case);
			} catch (InvalidArgumentException $e) {
				$this->assertStringStartsWith('@self.history', $e->getMessage(), $case);
			}
		}
	}//end testBadEntriesAreRefused()

	/**
	 * A file carries a history when any row, at the top or in an envelope list, has @self.history.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-only-a-historic-import-may-carry-a-history
	 *
	 * @return void
	 */
	public function testAnyRowCarriesHistory(): void {
		$withHistory = ['title' => 'a', '@self' => ['history' => [['action' => 'create', 'at' => '2024-01-01']]]];
		$plain = ['title' => 'b', '@self' => ['id' => 'x']];

		$this->assertTrue(\OCA\OpenRegister\Service\Import\ImportFileHistoryProbe::anyRowCarriesHistory(decoded: [$plain, $withHistory]));
		$this->assertTrue(\OCA\OpenRegister\Service\Import\ImportFileHistoryProbe::anyRowCarriesHistory(decoded: ['objects' => [$withHistory]]));
		$this->assertFalse(\OCA\OpenRegister\Service\Import\ImportFileHistoryProbe::anyRowCarriesHistory(decoded: [$plain, ['title' => 'c']]));
		$this->assertFalse(\OCA\OpenRegister\Service\Import\ImportFileHistoryProbe::anyRowCarriesHistory(decoded: 'not json'));
		$this->assertNull(ImportedRowHistory::of(raw: $plain));
		$this->assertSame($withHistory['@self']['history'], ImportedRowHistory::of(raw: $withHistory));
	}//end testAnyRowCarriesHistory()
}//end class
