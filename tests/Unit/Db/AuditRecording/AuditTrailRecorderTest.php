<?php

/**
 * The Core audit recorder port answered over the audit trail mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\AuditRecording;

use OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;
use OCA\OpenRegister\Db\AuditTrail\HardeningChange;
use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each port method delegates once to the mapper, with the same arguments and failures.
 */
class AuditTrailRecorderTest extends TestCase {

	/** @var list<string|null> The stamps the mapper was given. */
	private array $stamps = [];

	public function testItIsTheAuditRecorderPort(): void {
		$this->assertInstanceOf(AuditRecorderInterface::class, new AuditTrailRecorder($this->createMock(AuditTrailMapperInterface::class)));
	}//end testItIsTheAuditRecorderPort()

	public function testRecordChangeWritesTheChangeWithTheDefaultActionAndNoCascade(): void {
		$old = new ObjectEntity();
		$new = new ObjectEntity();
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('createAuditTrail')
			->with($this->identicalTo($old), $this->identicalTo($new), null, null)
			->willReturn(new AuditTrail());

		(new AuditTrailRecorder($mapper))->recordChange($old, $new);
	}//end testRecordChangeWritesTheChangeWithTheDefaultActionAndNoCascade()

	public function testRecordChangeWritesTheNamedActionWhenOneIsGiven(): void {
		$old = new ObjectEntity();
		$new = new ObjectEntity();
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('createAuditTrail')
			->with($this->identicalTo($old), $this->identicalTo($new), 'freeze', null)
			->willReturn(new AuditTrail());

		(new AuditTrailRecorder($mapper))->recordChange($old, $new, 'freeze');
	}//end testRecordChangeWritesTheNamedActionWhenOneIsGiven()

	public function testRecordChangeAcceptsACreateAndADelete(): void {
		$object = new ObjectEntity();
		$seen = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->exactly(2))
			->method('createAuditTrail')
			->willReturnCallback(
				static function (?ObjectEntity $old, ?ObjectEntity $new) use (&$seen): AuditTrail {
					$seen[] = [$old, $new];
					return new AuditTrail();
				}
			);

		$recorder = new AuditTrailRecorder($mapper);
		$recorder->recordChange(null, $object);
		$recorder->recordChange($object, null);

		$this->assertSame([[null, $object], [$object, null]], $seen);
	}//end testRecordChangeAcceptsACreateAndADelete()

	public function testRecordSlugBackfillPassesTheSameRun(): void {
		$backfill = new SlugBackfill(changes: [['uuid' => 'a', 'slug' => 'b']], summary: ['filled' => 1]);
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('recordSlugBackfill')
			->with($this->identicalTo($backfill))
			->willReturn(new AuditTrail());

		(new AuditTrailRecorder($mapper))->recordSlugBackfill($backfill);
	}//end testRecordSlugBackfillPassesTheSameRun()

	public function testRecordPurposeRefusalPassesTheSameRefusal(): void {
		$refusal = new PurposeRefusal(rule: 'missing', purpose: null, target: new AuditedObject(register: 1, schema: 2));
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('recordPurposeRefusal')
			->with($this->identicalTo($refusal))
			->willReturn(new AuditTrail());

		(new AuditTrailRecorder($mapper))->recordPurposeRefusal($refusal);
	}//end testRecordPurposeRefusalPassesTheSameRefusal()

	public function testAFailedPurposeRefusalWriteReachesTheCaller(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('recordPurposeRefusal')->willThrowException(new RuntimeException('trail down'));

		$this->expectException(RuntimeException::class);
		(new AuditTrailRecorder($mapper))->recordPurposeRefusal(new PurposeRefusal(rule: 'unknown', purpose: 'x', target: new AuditedObject()));
	}//end testAFailedPurposeRefusalWriteReachesTheCaller()

	public function testRecordHardeningChangePassesTheSameChangeAndVerdict(): void {
		$change = new HardeningChange(control: 'statement.published', before: '1', after: '2', refusal: '');
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('recordHardeningChange')
			->with($this->identicalTo($change), false)
			->willReturn(new AuditTrail());

		(new AuditTrailRecorder($mapper))->recordHardeningChange($change, false);
	}//end testRecordHardeningChangePassesTheSameChangeAndVerdict()

	public function testHistoryOfServesEveryEntryOfTheObjectSerialised(): void {
		$first = new AuditTrail();
		$first->setUuid('first');
		$second = new AuditTrail();
		$second->setUuid('second');
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('findByObjectUntil')
			->with('case-1')
			->willReturn([$first, $second]);

		$this->assertSame([$first->jsonSerialize(), $second->jsonSerialize()], (new AuditTrailRecorder($mapper))->historyOf('case-1'));
	}//end testHistoryOfServesEveryEntryOfTheObjectSerialised()

	public function testHistoryOfPassesAReadFailureOn(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findByObjectUntil')->willThrowException(new RuntimeException('trail down'));

		$this->expectException(RuntimeException::class);
		(new AuditTrailRecorder($mapper))->historyOf('case-1');
	}//end testHistoryOfPassesAReadFailureOn()

	public function testTrailOfServesEachRowAsItsSerialisedFieldsInOrder(): void {
		$query = new ListQuery(limit: 2, offset: 4, filters: ['action' => 'update']);
		$first = new AuditTrail();
		$first->setUuid('first');
		$first->setAction('update');
		$second = new AuditTrail();
		$second->setUuid('second');
		$second->setAction('update');

		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())
			->method('findTrail')
			->with($this->identicalTo($query))
			->willReturn([$first, $second]);

		$trail = (new AuditTrailRecorder($mapper))->trailOf($query);

		$this->assertSame([$first->jsonSerialize(), $second->jsonSerialize()], $trail);
		$this->assertSame(['first', 'second'], array_column($trail, 'uuid'));
	}//end testTrailOfServesEachRowAsItsSerialisedFieldsInOrder()

	public function testTrailOfOfAnEmptyPageIsEmpty(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findTrail')->willReturn([]);

		$this->assertSame([], (new AuditTrailRecorder($mapper))->trailOf(new ListQuery()));
	}//end testTrailOfOfAnEmptyPageIsEmpty()

	public function testSetRequestImportJobIdTagsAndClearsTheSameJob(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$seen   = [];
		$mapper->expects($this->exactly(2))->method('setRequestImportJobId')->willReturnCallback(
			static function (?string $importJobId) use (&$seen): void {
				$seen[] = $importJobId;
			}
		);

		$recorder = new AuditTrailRecorder($mapper);
		$recorder->setRequestImportJobId('job-7');
		$recorder->setRequestImportJobId(null);

		$this->assertSame(['job-7', null], $seen);
	}//end testSetRequestImportJobIdTagsAndClearsTheSameJob()

	public function testObjectUuidsOfImportJobServesOneUuidPerEntryInOrder(): void {
		$first = new AuditTrail();
		$first->setObjectUuid('u-1');
		$none = new AuditTrail();
		$last = new AuditTrail();
		$last->setObjectUuid('u-2');

		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('findByImportJobId')->with('job-7', 'create')->willReturn([$first, $none, $last]);

		$this->assertSame(['u-1', null, 'u-2'], (new AuditTrailRecorder($mapper))->objectUuidsOfImportJob('job-7'));
	}//end testObjectUuidsOfImportJobServesOneUuidPerEntryInOrder()

	public function testObjectUuidsOfImportJobPassesTheActionFilterOn(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('findByImportJobId')->with('job-7', null)->willReturn([]);

		$this->assertSame([], (new AuditTrailRecorder($mapper))->objectUuidsOfImportJob('job-7', null));
	}//end testObjectUuidsOfImportJobPassesTheActionFilterOn()

	public function testObjectUuidsByImportJobIdServesTheMappersDistinctCreates(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('objectUuidsByImportJobId')->with('job-7')->willReturn(['u-1', 'u-2']);

		$this->assertSame(['u-1', 'u-2'], (new AuditTrailRecorder($mapper))->objectUuidsByImportJobId('job-7'));
	}//end testObjectUuidsByImportJobIdServesTheMappersDistinctCreates()

	public function testRecordExportWritesOneOutcomeWithItsTargetAndPrincipal(): void {
		$seen   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('recordExport')->willReturnCallback(
			static function (ExportOutcome $export) use (&$seen): AuditTrail {
				$seen[] = $export;
				return new AuditTrail();
			}
		);

		(new AuditTrailRecorder($mapper))->recordExport(outcome: 'refused', summary: ['rule' => 'r'], register: 5, schema: 9, actorId: 'alice');

		$this->assertCount(1, $seen);
		$this->assertSame('refused', $seen[0]->outcome);
		$this->assertSame(['rule' => 'r'], $seen[0]->summary);
		$this->assertSame(5, $seen[0]->target->register);
		$this->assertSame(9, $seen[0]->target->schema);
		$this->assertNull($seen[0]->target->object);
		$this->assertSame('alice', $seen[0]->actorId);
	}//end testRecordExportWritesOneOutcomeWithItsTargetAndPrincipal()

	public function testRecordExportOfAKeyEventHasNoTarget(): void {
		$seen   = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('recordExport')->willReturnCallback(
			static function (ExportOutcome $export) use (&$seen): AuditTrail {
				$seen[] = $export;
				return new AuditTrail();
			}
		);

		(new AuditTrailRecorder($mapper))->recordExport(outcome: 'key-created', summary: ['fingerprint' => 'f']);

		$this->assertNull($seen[0]->target->register);
		$this->assertNull($seen[0]->target->schema);
		$this->assertNull($seen[0]->actorId);
	}//end testRecordExportOfAKeyEventHasNoTarget()

	public function testAFailedWriteReachesTheCaller(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('createAuditTrail')->willThrowException(new RuntimeException('database down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('database down');

		(new AuditTrailRecorder($mapper))->recordChange(null, new ObjectEntity());
	}//end testAFailedWriteReachesTheCaller()

	public function testAFailedReadReachesTheCaller(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findTrail')->willThrowException(new RuntimeException('database down'));

		$this->expectException(RuntimeException::class);

		(new AuditTrailRecorder($mapper))->trailOf(new ListQuery());
	}//end testAFailedReadReachesTheCaller()

	public function testTheImportJobStampIsSetAndReadOnTheMapper(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->exactly(2))->method('setRequestImportJobId')->willReturnCallback(
			function (?string $importJobId): void {
				$this->stamps[] = $importJobId;
			}
		);
		$mapper->method('getRequestImportJobId')->willReturn('job-1');

		$recorder = new AuditTrailRecorder($mapper);
		$recorder->setRequestImportJobId('job-1');
		$this->assertSame('job-1', $recorder->getRequestImportJobId());
		$recorder->setRequestImportJobId(null);

		$this->assertSame(['job-1', null], $this->stamps);
	}//end testTheImportJobStampIsSetAndReadOnTheMapper()

	public function testCountByImportJobIdPassesTheActionAndItsDefault(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->exactly(3))->method('countByImportJobId')->willReturnCallback(
			fn (string $importJobId, ?string $action): int => match ($action) {
				'create' => 3,
				'update' => 2,
				null => 7,
			}
		);

		$recorder = new AuditTrailRecorder($mapper);

		$this->assertSame(3, $recorder->countByImportJobId('job-1'));
		$this->assertSame(2, $recorder->countByImportJobId('job-1', 'update'));
		$this->assertSame(7, $recorder->countByImportJobId('job-1', null));
	}//end testCountByImportJobIdPassesTheActionAndItsDefault()
}//end class
