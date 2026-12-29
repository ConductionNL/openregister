<?php

/**
 * The NominationRecord's own contract: the block that is written, the history it keeps, the category assignment.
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use OCA\OpenRegister\Service\Archival\NominationCause;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCA\OpenRegister\Service\Archival\NominationRecord;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\Archival\RecordState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NominationRecord::class)]
#[UsesClass(NominationRun::class)]
#[UsesClass(NominationCause::class)]
#[UsesClass(NominationRecompute::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class NominationRecordTest extends TestCase {
	private NominationRecord $record;

	protected function setUp(): void {
		parent::setUp();
		$this->record = new NominationRecord();
	}//end setUp()

	public function testAnOpenBlockCarriesStatusTriggerAMomentAndOnlyTheActorAndReasonThatWereGiven(): void {
		$bare = $this->record->openBlock(status: 'nominated', cause: new NominationCause(trigger: 'closure'));
		$full = $this->record->openBlock(status: 'nominated', cause: new NominationCause(trigger: 'recompute', actor: 'ruben', reason: 'checked'));

		$this->assertSame(['status', 'at', 'trigger'], array_keys($bare));
		$this->assertSame('closure', $bare['trigger']);
		$this->assertNotFalse(DateTimeImmutable::createFromFormat(DATE_ATOM, $bare['at']), 'The moment is an ISO-8601 stamp.');
		$this->assertSame('ruben', $full['actor']);
		$this->assertSame('checked', $full['reason']);
	}//end testAnOpenBlockCarriesStatusTriggerAMomentAndOnlyTheActorAndReasonThatWereGiven()

	public function testTheRuleIsAddedAndTheSelectionRowOnlyWhenThereIsOne(): void {
		$withRow = $this->record->withRule(block: ['status' => 'nominated'], derived: ['rule' => 'selection_list', 'selectionListRow' => 'B1']);
		$withoutRow = $this->record->withRule(block: ['status' => 'nominated'], derived: ['rule' => 'schema_default', 'selectionListRow' => null]);

		$this->assertSame(['status' => 'nominated', 'rule' => 'selection_list', 'selectionListRow' => 'B1'], $withRow);
		$this->assertSame(['status' => 'nominated', 'rule' => 'schema_default'], $withoutRow);
	}//end testTheRuleIsAddedAndTheSelectionRowOnlyWhenThereIsOne()

	public function testWriteStoresTheDerivationTheBlockAndAppendsToTheHistory(): void {
		$object = new ObjectEntity();
		$object->setRetention(['nominationHistory' => [['status' => 'earlier']], 'keep' => 'me']);
		$run = new NominationRun(object: $object, schema: new Schema());
		$run->derived = [
			'appraisal' => 'vernietigen', 'period' => 'P5Y', 'disposalDate' => '2031-01-01',
			'classification' => 'B1', 'source' => 'Selectielijst', 'selectionListRow' => null,
		];
		$block = ['status' => 'nominated'];

		$this->record->write(run: $run, block: $block);

		$retention = $object->getRetention();
		$this->assertSame('vernietigen', $retention['archiefnominatie']);
		$this->assertSame(RecordState::SEMI_STATIC, $retention['archiefstatus']);
		$this->assertSame('P5Y', $retention['bewaartermijn']);
		$this->assertSame('2031-01-01', $retention['archiefactiedatum']);
		$this->assertArrayNotHasKey('selectielijstRow', $retention, 'A null derived value is not written.');
		$this->assertSame($block, $retention['nomination']);
		$this->assertSame([['status' => 'earlier'], $block], $retention['nominationHistory']);
		$this->assertSame('me', $retention['keep'], 'Unrelated retention data stays.');
	}//end testWriteStoresTheDerivationTheBlockAndAppendsToTheHistory()

	public function testWithoutADerivationOnlyTheBlockAndHistoryAreWritten(): void {
		$object = new ObjectEntity();
		$run = new NominationRun(object: $object, schema: new Schema());

		$this->record->write(run: $run, block: ['status' => 'unnominatable']);

		$retention = $object->getRetention();
		$this->assertArrayNotHasKey('archiefnominatie', $retention);
		$this->assertSame([['status' => 'unnominatable']], $retention['nominationHistory']);
	}//end testWithoutADerivationOnlyTheBlockAndHistoryAreWritten()

	public function testAssigningACategoryStoresItWithWhoAndWhyAndClearingRemovesIt(): void {
		$object = new ObjectEntity();
		$object->setRetention(['keep' => 'me']);
		$request = new NominationRecompute(object: $object, schema: new Schema(), actor: 'ruben', reason: 'misfiled');

		$this->record->assignClassification(request: $request, classification: 'B2');
		$assigned = $object->getRetention()[ClassificationOverride::ASSIGNMENT_KEY];

		$this->assertSame('B2', $assigned['classification']);
		$this->assertSame('ruben', $assigned['actor']);
		$this->assertSame('misfiled', $assigned['reason']);
		$this->assertSame('me', $object->getRetention()['keep']);

		$this->record->assignClassification(request: $request, classification: null);

		$this->assertArrayNotHasKey(ClassificationOverride::ASSIGNMENT_KEY, $object->getRetention());
		$this->assertSame('me', $object->getRetention()['keep']);
	}//end testAssigningACategoryStoresItWithWhoAndWhyAndClearingRemovesIt()
}//end class
