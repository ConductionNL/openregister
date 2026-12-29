<?php

/**
 * Tests for ArchivalRelatedRecord: the record a relation property points at.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRelatedRecord;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */
final class ArchivalRelatedRecordTest extends TestCase {

	private function record(?ObjectReaderInterface $reader=null, ?LoggerInterface $logger=null): ArchivalRelatedRecord {
		return new ArchivalRelatedRecord(
			objectReader: ($reader ?? $this->createMock(ObjectReaderInterface::class)),
			logger: ($logger ?? new NullLogger())
		);
	}

	public function testAPlainReferenceIsItself(): void {
		$this->assertSame('uuid-1', $this->record()->firstReference(value: 'uuid-1'));
	}

	public function testAnIntegerReferenceIsAString(): void {
		$this->assertSame('42', $this->record()->firstReference(value: 42));
	}

	public function testAnEmptyListHasNoReference(): void {
		$this->assertNull($this->record()->firstReference(value: []));
	}

	public function testAListResolvesThroughItsFirstEntryAndSaysSo(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');

		$this->assertSame('first', $this->record(logger: $logger)->firstReference(value: ['first', 'second']));
	}

	public function testNoReferenceReadsNothing(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->never())->method('findOne');

		$this->assertNull($this->record(reader: $reader)->relatedData(reference: null));
	}

	public function testTheRelatedRecordsDataIsRead(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn(['closedAt' => '2020-01-01']);
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->expects($this->once())->method('findOne')->with('uuid-1')->willReturn($entity);

		$this->assertSame(['closedAt' => '2020-01-01'], $this->record(reader: $reader)->relatedData(reference: 'uuid-1'));
	}

	public function testAReferenceThatDoesNotResolveIsLoggedAndNull(): void {
		$reader = $this->createMock(ObjectReaderInterface::class);
		$reader->method('findOne')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertNull($this->record(reader: $reader, logger: $logger)->relatedData(reference: 'uuid-gone'));
	}
}//end class
