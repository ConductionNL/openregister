<?php

/**
 * RetentionBlockRules decides, from a record's retention block alone, whether it is due, live, held or nominated.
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
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\Appraisal;
use OCA\OpenRegister\Service\Archival\RecordState;
use OCA\OpenRegister\Service\Archival\RetentionBlockRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RetentionBlockRules::class)]
class RetentionBlockRulesTest extends TestCase {

	private const TODAY = '2026-12-21';

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function actionDates(): array {
		return [
			'no date means not due' => [[], false],
			'future date' => [['archiefactiedatum' => '2027-01-01'], false],
			'today is due' => [['archiefactiedatum' => '2026-12-21'], true],
			'past date' => [['archiefactiedatum' => '2020-05-05'], true],
		];
	}

	/**
	 * @param array<string, mixed> $retention The retention block.
	 */
	#[DataProvider('actionDates')]
	public function testTheActionDateHasPassedOnTheDayItFalls(array $retention, bool $expected): void {
		$this->assertSame($expected, (new RetentionBlockRules())->actionDateHasPassed($retention, self::TODAY));
	}

	public function testALegalHoldKeepsADueRecordOutOfTheSweep(): void {
		$rules = new RetentionBlockRules();
		$due = ['archiefactiedatum' => '2020-01-01'];

		$this->assertTrue($rules->isDueAndNotHeld($due, self::TODAY));
		$this->assertFalse($rules->isDueAndNotHeld($due + ['legalHold' => ['active' => true]], self::TODAY));
		$this->assertTrue($rules->isDueAndNotHeld($due + ['legalHold' => ['active' => false]], self::TODAY), 'a released hold no longer holds');
		$this->assertFalse($rules->isDueAndNotHeld(['archiefactiedatum' => '2030-01-01'], self::TODAY));
	}

	public function testARecordWithoutAStateOrWithABlankOneIsLiveAndOtherStatesNeedTheirAlias(): void {
		$rules = new RetentionBlockRules();

		$this->assertTrue($rules->isLive([]));
		$this->assertTrue($rules->isLive(['archiefstatus' => '  ']));
		$this->assertTrue($rules->isLive(['archiefstatus' => RecordState::ACTIVE_ALIASES[0]]));
		$this->assertFalse($rules->isLive(['archiefstatus' => 'overgebracht']));
		$this->assertFalse($rules->isLive(['archiefstatus' => 'vernietigd']));
	}

	public function testOnlyARecordNominatedForDestructionInEitherSpellingIsASweepCandidate(): void {
		$rules = new RetentionBlockRules();
		$due = ['archiefactiedatum' => '2020-01-01'];

		foreach (Appraisal::DESTROY_ALIASES as $spelling) {
			$this->assertNull($rules->destructionRefusal($due + ['archiefnominatie' => $spelling], self::TODAY), $spelling);
		}

		$this->assertSame(RetentionBlockRules::REFUSAL_NOT_NOMINATED, $rules->destructionRefusal($due + ['archiefnominatie' => 'bewaren'], self::TODAY));
		$this->assertSame(RetentionBlockRules::REFUSAL_NOT_NOMINATED, $rules->destructionRefusal($due, self::TODAY));
	}

	public function testTheRefusalNamesWhyADestroyNominatedRecordIsNotSweptYet(): void {
		$rules = new RetentionBlockRules();
		$nominated = ['archiefnominatie' => 'vernietigen'];

		$this->assertSame(RetentionBlockRules::REFUSAL_NOT_LIVE, $rules->destructionRefusal($nominated + ['archiefstatus' => 'overgebracht', 'archiefactiedatum' => '2020-01-01'], self::TODAY));
		$this->assertSame(RetentionBlockRules::REFUSAL_NOT_DUE, $rules->destructionRefusal($nominated + ['archiefactiedatum' => '2031-01-01'], self::TODAY));
		$this->assertSame(RetentionBlockRules::REFUSAL_NOT_DUE, $rules->dueAndLiveRefusal([], self::TODAY));
	}

	public function testExtendingKeepsTheFirstOriginalAcrossRepeatedExtensions(): void {
		$rules = new RetentionBlockRules();

		$once = $rules->withExtendedActionDate(['archiefactiedatum' => '2026-03-01'], 'P1Y');
		$twice = $rules->withExtendedActionDate($once, 'P6M');

		$this->assertSame(['archiefactiedatum' => '2027-03-01', 'originalArchiefactiedatum' => '2026-03-01'], $once);
		$this->assertSame(['archiefactiedatum' => '2027-09-01', 'originalArchiefactiedatum' => '2026-03-01'], $twice);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function transferCandidates(): array {
		$due = '2020-01-01';

		return [
			'kept forever and due' => [['archiefnominatie' => 'blijvend_bewaren', 'archiefactiedatum' => $due], true],
			'the ZGW spelling counts too' => [['archiefnominatie' => 'bewaren', 'archiefactiedatum' => $due], true],
			'an absent state is not frozen' => [['archiefnominatie' => 'blijvend_bewaren', 'archiefactiedatum' => $due, 'archiefstatus' => ''], true],
			'destroy nominated' => [['archiefnominatie' => 'vernietigen', 'archiefactiedatum' => $due], false],
			'already transferred' => [['archiefnominatie' => 'blijvend_bewaren', 'archiefactiedatum' => $due, 'archiefstatus' => 'overgebracht'], false],
			'not yet due' => [['archiefnominatie' => 'blijvend_bewaren', 'archiefactiedatum' => '2027-01-01'], false],
			'legal hold' => [['archiefnominatie' => 'blijvend_bewaren', 'archiefactiedatum' => $due, 'legalHold' => ['active' => true]], false],
		];
	}

	/**
	 * @param array<string, mixed> $retention The retention block.
	 */
	#[DataProvider('transferCandidates')]
	public function testOnlyAFrozenFreeDueKeepForeverRecordIsTransferable(array $retention, bool $expected): void {
		$this->assertSame($expected, (new RetentionBlockRules())->isTransferable($retention, self::TODAY));
	}
}
