<?php

/**
 * Unit tests for QualityEnvelopeBackfillSweep.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfillRun;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfillSweep;
use OCA\OpenRegister\Service\Quality\QualityScopeMappers;
use PHPUnit\Framework\TestCase;

/**
 * Every register's schemas reach the pair backfill, read across organisations.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfillSweepTest extends TestCase {
	/**
	 * Each register's schemas are backfilled and the written envelopes are summed.
	 *
	 * @return void
	 */
	public function testBackfillsEveryRegistersSchemasAndSumsTheWrites(): void {
		$first = new Register();
		$first->setId(1);
		$first->setSchemas([10, 11]);
		$empty = new Register();
		$empty->setId(2);
		$empty->setSchemas([]);
		$schemas = [10 => new Schema(), 11 => new Schema()];
		$schemas[10]->setId(10);
		$schemas[11]->setId(11);

		$registerMapper = $this->createMock(originalClassName: RegisterMapper::class);
		$registerMapper->expects($this->once())->method('findAll')->with([], false)->willReturn([$first, $empty]);
		$schemaMapper = $this->createMock(originalClassName: SchemaMapper::class);
		$schemaMapper->expects($this->once())->method('findMultiple')->with([10, 11], false, false)->willReturn(array_values($schemas));

		$pairs = [];
		$run = $this->createMock(originalClassName: QualityEnvelopeBackfillRun::class);
		$run->method('pair')->willReturnCallback(static function (Register $register, Schema $schema) use (&$pairs): int {
			$pairs[] = [$register->getId(), $schema->getId()];
			return $schema->getId() === 10 ? 2 : 1;
		});

		$written = (new QualityEnvelopeBackfillSweep(mappers: new QualityScopeMappers(schemaMapper: $schemaMapper, registerMapper: $registerMapper), run: $run))->all(new DateTimeImmutable('2026-12-29'));

		$this->assertSame(expected: 3, actual: $written);
		$this->assertSame(expected: [[1, 10], [1, 11]], actual: $pairs);
	}//end testBackfillsEveryRegistersSchemasAndSumsTheWrites()
}//end class
