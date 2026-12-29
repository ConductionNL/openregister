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

		$this->assertSame('nominated', $block['status']);
		$this->assertSame('recompute', $block['trigger']);
		$this->assertSame('alice', $block['actor']);
		$this->assertArrayNotHasKey('reason', $block);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $block['at']));
	}

	public function testTheRuleIsNamedAndTheRowOnlyWhenOneDecided(): void {
		$withRow    = $this->writer->withRule(block: [], derived: ['rule' => 'selection_list', 'selectionListRow' => '11.1']);
		$withoutRow = $this->writer->withRule(block: [], derived: ['rule' => 'schema_default', 'selectionListRow' => null]);

		$this->assertSame(['rule' => 'selection_list', 'selectionListRow' => '11.1'], $withRow);
		$this->assertSame(['rule' => 'schema_default'], $withoutRow);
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

		$this->assertSame('vernietigen', $retention['archiefnominatie']);
		$this->assertSame(RecordState::SEMI_STATIC, $retention['archiefstatus']);
		$this->assertSame('P5Y', $retention['bewaartermijn']);
		$this->assertSame('2031-01-01', $retention['archiefactiedatum']);
		$this->assertArrayNotHasKey('selectielijstBron', $retention);
		$this->assertSame(['status' => 'nominated'], $retention['nomination']);
		$this->assertSame([['status' => 'unnominatable'], ['status' => 'nominated']], $retention['nominationHistory']);
	}

	public function testAnUnnominatableWriteLeavesTheDerivedFactsAlone(): void {
		$object = new ObjectEntity();
		$this->writer->write(run: new NominationRun(object: $object, schema: new Schema()), block: ['status' => 'unnominatable']);

		$this->assertArrayNotHasKey('archiefnominatie', $object->getRetention());
		$this->assertSame(['status' => 'unnominatable'], $object->getRetention()['nomination']);
	}

	public function testACategoryIsAssignedWithWhoAndWhyAndNullTakesItAway(): void {
		$object  = new ObjectEntity();
		$request = new NominationRecompute(object: $object, schema: new Schema(), actor: 'bob', reason: 'wrong row');

		$this->writer->assignClassification(request: $request, classification: '5.1');
		$assigned = $object->getRetention()[ClassificationOverride::ASSIGNMENT_KEY];
		$this->assertSame('5.1', $assigned['classification']);
		$this->assertSame('bob', $assigned['actor']);
		$this->assertSame('wrong row', $assigned['reason']);

		$this->writer->assignClassification(request: $request, classification: null);
		$this->assertArrayNotHasKey(ClassificationOverride::ASSIGNMENT_KEY, $object->getRetention());
	}
}
