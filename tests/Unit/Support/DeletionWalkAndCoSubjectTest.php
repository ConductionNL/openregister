<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: DeletionGraphWalk (visits, targets
 * per kind, blockers decide deletable) and CoSubjectProbe::otherSubjectsOn
 * (nothing to probe without types or uuid; an unreadable index assumes the
 * record is shared, and says so).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\Erasure\CoSubjectProbe;
use OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter;
use OCA\OpenRegister\Service\Gdpr\SubjectMatch;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphWalk;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphWalk::class)]
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\CoSubjectProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionAnalysis::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionEffects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\SubjectMatch::class)]
final class DeletionWalkAndCoSubjectTest extends TestCase {

	public function testWalkCollectsTargetsAndStaysDeletableWithoutBlockers(): void {
		$walk = new DeletionGraphWalk();

		$this->assertFalse($walk->hasVisited('u-1'));
		$walk->markVisited('u-1');
		$walk->markVisited(null);
		$this->assertTrue($walk->hasVisited('u-1'));
		$this->assertTrue($walk->hasVisited(null));
		$this->assertFalse($walk->hasVisited('u-2'));
		$this->assertFalse($walk->hasVisited(''));

		$walk->addCascadeTarget(['uuid' => 'c']);
		$walk->addNullifyTarget(['uuid' => 'n']);
		$walk->addDefaultTarget(['uuid' => 'd']);

		$this->assertSame(
			[
				'deletable' => true,
				'cascadeTargets' => [['uuid' => 'c']],
				'nullifyTargets' => [['uuid' => 'n']],
				'defaultTargets' => [['uuid' => 'd']],
				'blockers' => [],
				'chainPaths' => [],
			],
			$walk->toAnalysis()->toArray()
		);
	}//end testWalkCollectsTargetsAndStaysDeletableWithoutBlockers()

	public function testBlockersMakeItUndeletable(): void {
		$walk = new DeletionGraphWalk();
		$walk->addBlocker(['uuid' => 'b1']);
		$walk->addBlockers([['uuid' => 'b2'], ['uuid' => 'b3']]);

		$analysis = $walk->toAnalysis();

		$this->assertFalse($analysis->deletable);
		$this->assertSame([['uuid' => 'b1'], ['uuid' => 'b2'], ['uuid' => 'b3']], $analysis->blockers);
	}//end testBlockersMakeItUndeletable()

	private function probe(IDBConnection $db, LoggerInterface $logger): CoSubjectProbe {
		return new CoSubjectProbe($db, $this->createStub(SubjectPartyCounter::class), $logger);
	}//end probe()

	public function testNothingToProbeWithoutTypesOrUuid(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$probe = $this->probe($db, $this->createStub(LoggerInterface::class));

		$withUuid = new ObjectEntity();
		$withUuid->setUuid('u-1');

		$this->assertSame([], $probe->otherSubjectsOn(new SubjectMatch(object: $withUuid, matched: [['value' => 'x']]), 'anna'));
		$this->assertSame([], $probe->otherSubjectsOn(new SubjectMatch(object: $withUuid, matched: [['type' => '']]), 'anna'));
		$this->assertSame([], $probe->otherSubjectsOn(new SubjectMatch(object: new ObjectEntity(), matched: [['type' => 'EMAIL']]), 'anna'));
	}//end testNothingToProbeWithoutTypesOrUuid()

	public function testAnUnreadableIndexAssumesTheRecordIsShared(): void {
		$db = $this->createStub(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('no index table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ErasurePreview] Could not read the PII index for co-subjects, assuming the record is shared',
			['uuid' => 'u-1', 'error' => 'no index table']
		);

		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$match = new SubjectMatch(object: $object, matched: [['type' => 'EMAIL'], ['type' => 'BSN'], ['type' => 'EMAIL']]);

		$this->assertSame(['EMAIL', 'BSN'], $this->probe($db, $logger)->otherSubjectsOn($match, 'anna'));
	}//end testAnUnreadableIndexAssumesTheRecordIsShared()
}//end class
