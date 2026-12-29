<?php

/**
 * BaseImportRollbackStamp: the record a base-import rollback leaves in the job report.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Service\Import\BaseImportRollbackStamp;
use PHPUnit\Framework\TestCase;

/**
 * The `report.rolledBack` entry of a base-import rollback (REQ-WBB-001).
 */
final class BaseImportRollbackStampTest extends TestCase {

	public function testTheRecordNamesWhoAndWhenAndCountsTheResult(): void {
		$stamp = new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-05T10:00:00+01:00'));

		$record = $stamp->record(['deleted_uuids' => ['a', 'b', 'c'], 'skipped_uuids' => ['d']]);

		$this->assertSame(['at' => '2026-12-05T10:00:00+01:00', 'by' => 'beheer', 'deleted' => 3, 'skipped' => 1], $record);
	}

	public function testAResultWithoutListsCountsZero(): void {
		$stamp = new BaseImportRollbackStamp('admin', new DateTimeImmutable('2026-12-02T08:30:00+00:00'));

		$this->assertSame(['at' => '2026-12-02T08:30:00+00:00', 'by' => 'admin', 'deleted' => 0, 'skipped' => 0], $stamp->record([]));
	}
}
