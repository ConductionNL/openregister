<?php

/**
 * NominationRecordTest: the nomination record writer keeps its own contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use OCA\OpenRegister\Service\Archival\NominationCause;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCA\OpenRegister\Service\Archival\NominationRecord;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\Archival\RecordState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Writes the nomination block, its history and the derived retention keys onto the object.
 */
#[CoversClass(NominationRecord::class)]
final class NominationRecordTest extends TestCase {

	/**
	 * An open block carries status, moment and trigger, and the actor and reason only when given.
	 *
	 * @return void
	 */
	public function testOpenBlockCarriesActorAndReasonOnlyWhenGiven(): void {
		$record = new NominationRecord();

		$bare = $record->openBlock('open', new NominationCause(trigger: 'cron'));
		self::assertSame(['status', 'at', 'trigger'], array_keys($bare));
		self::assertSame('cron', $bare['trigger']);

		$full = $record->openBlock('open', new NominationCause(trigger: 'manual', actor: 'jan', reason: 'checked'));
		self::assertSame('jan', $full['actor']);
		self::assertSame('checked', $full['reason']);
	}//end testOpenBlockCarriesActorAndReasonOnlyWhenGiven()

	/**
	 * The rule is copied onto the block, and the selection list row only when derived.
	 *
	 * @return void
	 */
	public function testWithRuleCopiesTheSelectionListRowOnlyWhenDerived(): void {
		$record = new NominationRecord();

		$without = $record->withRule(['status' => 'open'], ['rule' => 'R1', 'selectionListRow' => null]);
		self::assertSame('R1', $without['rule']);
		self::assertArrayNotHasKey('selectionListRow', $without);

		$with = $record->withRule(['status' => 'open'], ['rule' => 'R1', 'selectionListRow' => 'row-7']);
		self::assertSame('row-7', $with['selectionListRow']);
	}//end testWithRuleCopiesTheSelectionListRowOnlyWhenDerived()

	/**
	 * Writing appends the block to the history, keeps earlier history and maps the derived keys.
	 *
	 * @return void
	 */
	public function testWriteAppendsHistoryAndMapsTheDerivedKeys(): void {
		$object = new ObjectEntity();
		$object->setRetention(['nominationHistory' => [['status' => 'earlier']], 'kept' => 1]);
		$run          = new NominationRun($object, new Schema());
		$run->derived = [
			'appraisal' => 'vernietigen',
			'period' => 'P5Y',
			'disposalDate' => '2031-01-01',
			'classification' => null,
			'source' => 'list-1',
			'selectionListRow' => null,
		];

		(new NominationRecord())->write($run, ['status' => 'open']);

		$retention = $object->getRetention();
		self::assertSame(1, $retention['kept']);
		self::assertSame([['status' => 'earlier'], ['status' => 'open']], $retention['nominationHistory']);
		self::assertSame(['status' => 'open'], $retention['nomination']);
		self::assertSame('vernietigen', $retention['archiefnominatie']);
		self::assertSame(RecordState::SEMI_STATIC, $retention['archiefstatus']);
		self::assertSame('P5Y', $retention['bewaartermijn']);
		self::assertSame('2031-01-01', $retention['archiefactiedatum']);
		self::assertSame('list-1', $retention['selectielijstBron']);
		self::assertArrayNotHasKey('classification', $retention);
	}//end testWriteAppendsHistoryAndMapsTheDerivedKeys()

	/**
	 * Without a derivation the retention keys stay as they were.
	 *
	 * @return void
	 */
	public function testWriteWithoutADerivationLeavesTheRetentionKeys(): void {
		$object = new ObjectEntity();

		(new NominationRecord())->write(new NominationRun($object, new Schema()), ['status' => 'open']);

		self::assertArrayNotHasKey('archiefnominatie', $object->getRetention());
		self::assertSame([['status' => 'open']], $object->getRetention()['nominationHistory']);
	}//end testWriteWithoutADerivationLeavesTheRetentionKeys()

	/**
	 * Assigning a classification replaces an earlier assignment and null clears it.
	 *
	 * @return void
	 */
	public function testAssignClassificationReplacesAndClears(): void {
		$object  = new ObjectEntity();
		$request = new NominationRecompute($object, new Schema(), 'jan', 'because');
		$record  = new NominationRecord();

		$record->assignClassification($request, 'A');
		$record->assignClassification($request, 'B');
		$assignment = $object->getRetention()[ClassificationOverride::ASSIGNMENT_KEY];
		self::assertSame('B', $assignment['classification']);
		self::assertSame('jan', $assignment['actor']);
		self::assertSame('because', $assignment['reason']);

		$record->assignClassification($request, null);
		self::assertArrayNotHasKey(ClassificationOverride::ASSIGNMENT_KEY, $object->getRetention());
	}//end testAssignClassificationReplacesAndClears()
}//end class
