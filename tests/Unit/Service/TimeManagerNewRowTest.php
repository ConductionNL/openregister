<?php

/**
 * Unit tests for TimeManagerNewRow.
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

use OCA\OpenRegister\Service\TimeManagerNewRow;
use OCA\OpenRegister\Service\TimeManagerRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\TimeManagerNewRow::class)]
class TimeManagerNewRowTest extends TestCase {

	public function testItCarriesTheTableAndTheRowsOwnColumnsUnchanged(): void {
		$row = new TimeManagerNewRow(
			table: TimeManagerRows::PROJECTS,
			values: ['name' => 'Pipelinq', 'client_uuid' => 'client-1', 'billable' => true]
		);

		$this->assertSame('timemanager_project', $row->table);
		$this->assertSame(['name' => 'Pipelinq', 'client_uuid' => 'client-1', 'billable' => true], $row->values);
	}

	public function testABooleanColumnStaysABoolean(): void {
		$row = new TimeManagerNewRow(TimeManagerRows::TASKS, ['billable' => false]);

		$this->assertFalse($row->values['billable']);
	}
}
