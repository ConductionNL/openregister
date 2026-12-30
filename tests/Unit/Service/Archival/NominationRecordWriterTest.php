<?php

/**
 * Tests for NominationRecordWriter: what lands on the record's retention block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use OCA\OpenRegister\Service\Archival\NominationCause;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCA\OpenRegister\Service\Archival\NominationRecordWriter;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\Archival\RecordState;
use PHPUnit\Framework\TestCase;

/**
 * Tests for NominationRecordWriter.
 */
class NominationRecordWriterTest extends TestCase {

	private NominationRecordWriter $writer;

	protected function setUp(): void {
		parent::setUp();
		$this->writer = new NominationRecordWriter();
	}

	public function testABlockNamesTheCauseAndOnlyTheActorAndReasonGiven(): void {
		$block = $this->writer->openBlock(status: 'nominated', cause: new NominationCause(trigger: 'recompute', actor: 'alice'));

		$this->assertSame(expected: 'nominated', actual: $block['status']);
		$this->assertSame(expected: 'recompute', actual: $block['trigger']);
		$this->assertSame(expected: 'alice', actual: $block['actor']);
		$this->assertArrayNotHasKey(key: 'reason', array: $block);
		$this->assertNotFalse(condition: \DateTimeImmutable::createFromFormat(\DATE_ATOM, $block['at']));
	}

	public function testTheRuleIsNamedAndTheRowOnlyWhenOneDecided(): void {
		$withRow    = $this->writer->withRule(block: [], derived: ['rule' => 'selection_list', 'selectionListRow' => '11.1']);
		$withoutRow = $this->writer->withRule(block: [], derived: ['rule' => 'schema_default', 'selectionListRow' => null]);

		$this->assertSame(expected: ['rule' => 'selection_list', 'selectionListRow' => '11.1'], actual: $withRow);
		$this->assertSame(expected: ['rule' => 'schema_default'], actual: $withoutRow);
	}

	public function testWritingKeepsTheHistoryAndWritesTheKnownDerivedFacts(): void {
		$object = new ObjectEntity();
		$object->setRetention(['nominationHistory' => [['status' => 'unnominatable']]]);
		$run          = new NominationRun(object: $object, schema: new Schema());
		$run->derived = [
			'appraisal' => 'vernietigen', 'period' => 'P5Y', 'disposalDate' => '2031-01-01',
			'classification' => '11.1', 'source' => null, 'selectionListRow' => null,
		];

		$this->writer->write(run: $run, block: ['status' => 'nominated']);
		$retention = $object->getRetention();

		$this->assertSame(expected: 'vernietigen', actual: $retention['archiefnominatie']);
		$this->assertSame(expected: RecordState::SEMI_STATIC, actual: $retention['archiefstatus']);
		$this->assertSame(expected: 'P5Y', actual: $retention['bewaartermijn']);
		$this->assertSame(expected: '2031-01-01', actual: $retention['archiefactiedatum']);
		$this->assertArrayNotHasKey(key: 'selectielijstBron', array: $retention);
		$this->assertSame(expected: ['status' => 'nominated'], actual: $retention['nomination']);
		$this->assertSame(expected: [['status' => 'unnominatable'], ['status' => 'nominated']], actual: $retention['nominationHistory']);
	}

	public function testAnUnnominatableWriteLeavesTheDerivedFactsAlone(): void {
		$object = new ObjectEntity();
		$this->writer->write(run: new NominationRun(object: $object, schema: new Schema()), block: ['status' => 'unnominatable']);

		$this->assertArrayNotHasKey(key: 'archiefnominatie', array: $object->getRetention());
		$this->assertSame(expected: ['status' => 'unnominatable'], actual: $object->getRetention()['nomination']);
	}

	public function testACategoryIsAssignedWithWhoAndWhyAndNullTakesItAway(): void {
		$object  = new ObjectEntity();
		$request = new NominationRecompute(object: $object, schema: new Schema(), actor: 'bob', reason: 'wrong row');

		$this->writer->assignClassification(request: $request, classification: '5.1');
		$assigned = $object->getRetention()[ClassificationOverride::ASSIGNMENT_KEY];
		$this->assertSame(expected: '5.1', actual: $assigned['classification']);
		$this->assertSame(expected: 'bob', actual: $assigned['actor']);
		$this->assertSame(expected: 'wrong row', actual: $assigned['reason']);

		$this->writer->assignClassification(request: $request, classification: null);
		$this->assertArrayNotHasKey(key: ClassificationOverride::ASSIGNMENT_KEY, array: $object->getRetention());
	}
}
