<?php

/**
 * The harvested record carries one fetched record through the import stage.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Service\Sync\HarvestedRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The record keeps what it was given and answers with the earlier row's
 * object uuid, or null for a record seen for the first time.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
#[CoversClass(HarvestedRecord::class)]
#[UsesClass(SyncRecord::class)]
class HarvestedRecordTest extends TestCase {

	public function testTheRecordKeepsTheRowTheMappedContentAndTheHash(): void {
		$row    = new SyncRecord();
		$record = new HarvestedRecord($row, ['title' => 'A'], 'abc123', null);

		$this->assertSame($row, $record->record);
		$this->assertSame(['title' => 'A'], $record->mapped);
		$this->assertSame('abc123', $record->hash);
		$this->assertNull($record->tracked);
	}

	public function testTheTrackedUuidIsTheEarlierRowsObjectUuid(): void {
		$earlier = new SyncRecord();
		$earlier->setObjectUuid('0b9f2d6e-1111-4222-8333-444455556666');

		$record = new HarvestedRecord(new SyncRecord(), [], 'h', $earlier);

		$this->assertSame('0b9f2d6e-1111-4222-8333-444455556666', $record->trackedUuid());
	}

	public function testARecordSeenForTheFirstTimeHasNoTrackedUuid(): void {
		$record = new HarvestedRecord(new SyncRecord(), [], 'h', null);

		$this->assertNull($record->trackedUuid());
	}

	public function testAnEarlierRowWithoutAnObjectUuidHasNoTrackedUuid(): void {
		$record = new HarvestedRecord(new SyncRecord(), [], 'h', new SyncRecord());

		$this->assertNull($record->trackedUuid());
	}
}
