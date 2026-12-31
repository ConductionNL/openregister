<?php

/**
 * Unit tests for TimeManagerOwnedRow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\TimeManagerOwnedRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\TimeManagerOwnedRow::class)]
class TimeManagerOwnedRowTest extends TestCase {

	public function testItCarriesTheRowsUuidAndItsOwner(): void {
		$row = new TimeManagerOwnedRow(uuid: 'task-1', uid: 'anna');

		$this->assertSame('task-1', $row->uuid);
		$this->assertSame('anna', $row->uid);
	}

	public function testTheUuidAndTheOwnerAreNotSwapped(): void {
		$row = new TimeManagerOwnedRow('client-1', 'bob');

		$this->assertNotSame($row->uid, $row->uuid);
		$this->assertSame('bob', $row->uid);
	}
}
