<?php

/**
 * The label a magic-table command prints for a target: register and schema
 * by slug, falling back to their ids, and the table name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Repair\AddUniqueUuidIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * MagicTableTarget.
 */
#[CoversClass(\OCA\OpenRegister\Command\MagicTableTarget::class)]
#[CoversClass(\OCA\OpenRegister\Repair\AddUniqueUuidIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class MagicTableTargetTest extends TestCase {

	private function target(?string $registerSlug, ?string $schemaSlug): MagicTableTarget {
		$register = new Register();
		$register->setId(3);
		$register->setSlug($registerSlug);
		$schema = new Schema();
		$schema->setId(8);
		$schema->setSlug($schemaSlug);

		return new MagicTableTarget(register: $register, schema: $schema, tableName: 'oc_openregister_table_3_8');
	}//end target()

	public function testTheLabelNamesRegisterAndSchemaBySlug(): void {
		$this->assertSame('zaken/case (oc_openregister_table_3_8)', $this->target('zaken', 'case')->label());
	}//end testTheLabelNamesRegisterAndSchemaBySlug()

	public function testIdsStandInForMissingSlugs(): void {
		$this->assertSame('3/8 (oc_openregister_table_3_8)', $this->target(null, null)->label());
		$this->assertSame('zaken/8 (oc_openregister_table_3_8)', $this->target('zaken', null)->label());
	}//end testIdsStandInForMissingSlugs()

	public function testTheDuplicateUuidReportListsEachUuidWithItsRows(): void {
		$this->assertSame(
			'zaken/case (oc_openregister_table_3_8): no unique uuid index added, resolve these duplicate uuids first: u-1 (2 rows), u-2 (3 rows)',
			$this->target('zaken', 'case')->duplicateUuidReport(duplicates: ['u-1' => 2, 'u-2' => 3])
		);
	}//end testTheDuplicateUuidReportListsEachUuidWithItsRows()

	public function testTheRepairStepReportsTheSameLine(): void {
		$target = $this->target('zaken', 'case');

		$this->assertSame(
			$target->duplicateUuidReport(duplicates: ['u-1' => 2]),
			AddUniqueUuidIndex::duplicateReport(target: $target, duplicates: ['u-1' => 2])
		);
	}//end testTheRepairStepReportsTheSameLine()
}//end class
