<?php

declare(strict_types=1);

/**
 * Tail tests for ArchiveActionDateCalculator: the `termijn` method without a process term.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/retention-management/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\RecordDating;
use OCA\OpenRegister\Service\RetentionClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a process term, `termijn` counts the period from the source date itself.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ArchiveActionDateCalculator::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(RecordDating::class)]
#[UsesClass(RetentionClock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DateSource::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class ArchiveActionDateCalculatorTailTest extends TestCase {

	/**
	 * No procestermijn: the date is the closure date plus the period, and nothing is logged.
	 *
	 * @return void
	 */
	public function testTermijnWithoutAProcessTermCountsFromTheSourceDate(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$calculator = new ArchiveActionDateCalculator($this->createMock(ObjectReaderInterface::class), $logger);
		$schema = new Schema();
		$schema->setArchive(['afleidingswijze' => 'termijn', 'closureField' => 'c']);
		$object = new ObjectEntity();
		$object->setUuid('00000000-0000-4000-8000-000000000003');
		$object->setObject(['c' => '2022-01-31']);
		$object->setCreated(new DateTime('2020-02-29T10:00:00+00:00'));

		$this->assertStringStartsWith('2023-01-31', (string)$calculator->calculate(new RetentionClock(object: $object, schema: $schema, retentionPeriod: 'P1Y')));
	}//end testTermijnWithoutAProcessTermCountsFromTheSourceDate()
}//end class
