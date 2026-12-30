<?php

/**
 * Unit tests for QualityEnvelopeBackfillRun.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicQualityEnvelopeWrite;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePresenceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfillRun;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * A pair's objects with only a body score get their envelope written to their own row.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfillRunTest extends TestCase {
	/**
	 * An object with a UUID, a body and an envelope.
	 *
	 * @param string                    $uuid    The UUID.
	 * @param array<string, mixed>      $body    The body.
	 * @param array<string, mixed>|null $quality The envelope.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $uuid, array $body, ?array $quality = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($body);
		$object->setQuality($quality);
		return $object;
	}//end object()

	/**
	 * Runs the backfill over the given pages; records the reads and the writes.
	 *
	 * @param array<string, mixed>           $configuration The schema's configuration.
	 * @param list<list<ObjectEntity>>       $pages         The pages findAll answers, in order.
	 * @param array<string, mixed>           $calls         Filled with the queries and the written UUIDs.
	 *
	 * @return int The envelopes written.
	 */
	private function backfillPair(array $configuration, array $pages, array &$calls): int {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setConfiguration($configuration);

		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(static function (array $query) use (&$pages, &$calls): array {
			$calls['queries'][] = $query;
			return (array_shift($pages) ?? []);
		});
		$tables = $this->createMock(originalClassName: MagicTablePresenceInterface::class);
		$tables->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$write = $this->getMockBuilder(className: MagicQualityEnvelopeWrite::class)
			->setConstructorArgs([$this->createMock(originalClassName: IDBConnection::class)])
			->onlyMethods(['fillEmpty'])
			->getMock();
		$write->method('fillEmpty')->willReturnCallback(static function (string $table, string $uuid, array $envelope) use (&$calls): bool {
			$calls['written'][] = [$table, $uuid, $envelope['score']];
			return true;
		});

		return (new QualityEnvelopeBackfillRun(objects: $objects, tables: $tables, write: $write))->pair($register, $schema, new DateTimeImmutable('2026-12-29'));
	}//end backfillPair()

	/**
	 * Only objects with a body score and no envelope score are written, to the pair's table.
	 *
	 * @return void
	 */
	public function testWritesOnlyTheObjectsThatHaveABodyScoreAndNoEnvelope(): void {
		$calls = [];
		$written = $this->backfillPair(
			configuration: ['x-openregister-quality' => ['rules' => []]],
			pages: [[
				self::object(uuid: 'a', body: ['qualityScore' => 0.7]),
				self::object(uuid: 'b', body: ['qualityScore' => 0.9], quality: ['score' => 0.2, 'status' => 'poor']),
				self::object(uuid: 'c', body: []),
			]],
			calls: $calls
		);

		$this->assertSame(expected: 1, actual: $written);
		$this->assertSame(expected: [['openregister_table_3_7', 'a', 0.7]], actual: $calls['written']);
		$this->assertSame(expected: ['register' => 3, 'schema' => 7], actual: $calls['queries'][0]['filters']);
	}//end testWritesOnlyTheObjectsThatHaveABodyScoreAndNoEnvelope()

	/**
	 * A full page asks for the next one; a short page ends the run.
	 *
	 * @return void
	 */
	public function testReadsPageAfterPageUntilAShortOne(): void {
		$full = array_map(static fn (int $i): ObjectEntity => self::object(uuid: 'u'.$i, body: []), range(1, QualityEnvelopeBackfillRun::PAGE));
		$calls = [];
		$written = $this->backfillPair(
			configuration: ['x-openregister-quality' => []],
			pages: [$full, [self::object(uuid: 'last', body: ['qualityScore' => 0.3])]],
			calls: $calls
		);

		$this->assertSame(expected: 1, actual: $written);
		$this->assertCount(expectedCount: 2, haystack: $calls['queries']);
		$this->assertSame(expected: QualityEnvelopeBackfillRun::PAGE, actual: $calls['queries'][1]['offset']);
	}//end testReadsPageAfterPageUntilAShortOne()

	/**
	 * A schema without a quality annotation is not read at all.
	 *
	 * @return void
	 */
	public function testSkipsASchemaWithoutAQualityAnnotation(): void {
		$calls = [];
		$this->assertSame(expected: 0, actual: $this->backfillPair(configuration: [], pages: [[self::object(uuid: 'a', body: ['qualityScore' => 0.7])]], calls: $calls));
		$this->assertArrayNotHasKey(key: 'queries', array: $calls);
	}//end testSkipsASchemaWithoutAQualityAnnotation()
}//end class
