<?php

/**
 * NominationDerivationTest: the nomination derivation keeps its own contract.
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
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\NominationDerivation;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Derives the appraisal, period and disposal date from the selection list, the schema default and the override.
 */
#[CoversClass(NominationDerivation::class)]
final class NominationDerivationTest extends TestCase {

	/**
	 * @var RetentionServiceInterface&MockObject
	 */
	private RetentionServiceInterface $retention;

	/**
	 * Builds the retention service mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->retention = $this->createMock(RetentionServiceInterface::class);
	}//end setUp()

	/**
	 * Builds a run over an archive block.
	 *
	 * @param array $archive The schema's archive block.
	 *
	 * @return NominationRun The run.
	 */
	private function runOver(array $archive): NominationRun {
		$run          = new NominationRun(new ObjectEntity(), new Schema());
		$run->archive = $archive;

		return $run;
	}//end runOver()

	/**
	 * A selection-list row wins over the schema default and names its row and source.
	 *
	 * @return void
	 */
	public function testASelectionListRowWinsOverTheSchemaDefault(): void {
		$this->retention->method('lookupSelectielijstEntry')->with('B1')->willReturn(
			['archiefnominatie' => 'vernietigen', 'bewaartermijn' => 'P5Y', 'categorie' => 'B1-row', 'bron' => 'list-1']
		);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2031-01-01');

		$derived = (new NominationDerivation($this->retention))->derive(
			$this->runOver(['classification' => 'B1', 'defaultNominatie' => 'bewaren', 'defaultBewaartermijn' => 'P1Y'])
		);

		self::assertSame(ArchivalNominationServiceInterface::STATUS_NOMINATED, $derived['status']);
		self::assertSame('vernietigen', $derived['appraisal']);
		self::assertSame('P5Y', $derived['period']);
		self::assertSame(ArchivalNominationService::RULE_SELECTION_LIST, $derived['rule']);
		self::assertSame('B1-row', $derived['selectionListRow']);
		self::assertSame('2031-01-01', $derived['disposalDate']);
		self::assertSame('B1', $derived['classification']);
	}//end testASelectionListRowWinsOverTheSchemaDefault()

	/**
	 * Without a row the schema default applies, and a local override replaces its period.
	 *
	 * @return void
	 */
	public function testTheSchemaDefaultAppliesAndALocalOverrideReplacesThePeriod(): void {
		$this->retention->method('calculateArchiveActionDate')->willReturn('2030-06-01');
		$derivation = new NominationDerivation($this->retention);

		$default = $derivation->derive($this->runOver(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P1Y']));
		self::assertSame(ArchivalNominationService::RULE_SCHEMA_DEFAULT, $default['rule']);
		self::assertSame('P1Y', $default['period']);

		$override = $derivation->derive(
			$this->runOver(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P1Y', 'bewaartermijnOverride' => 'P9Y'])
		);
		self::assertSame(ArchivalNominationService::RULE_LOCAL_OVERRIDE, $override['rule']);
		self::assertSame('P9Y', $override['period']);
	}//end testTheSchemaDefaultAppliesAndALocalOverrideReplacesThePeriod()

	/**
	 * With no source at all the record is unnominatable and the reason names the category.
	 *
	 * @return void
	 */
	public function testNoSourceMakesTheRecordUnnominatable(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$derivation = new NominationDerivation($this->retention);

		$named = $derivation->derive($this->runOver(['classification' => 'ZZ']));
		self::assertSame(ArchivalNominationServiceInterface::STATUS_UNNOMINATABLE, $named['status']);
		self::assertStringContainsString('category ZZ', $named['reason']);

		$unnamed = $derivation->derive($this->runOver([]));
		self::assertStringContainsString('names no selectielijst category', $unnamed['reason']);
	}//end testNoSourceMakesTheRecordUnnominatable()

	/**
	 * A period that cannot be counted is unnominatable unless the appraisal retains permanently.
	 *
	 * @return void
	 */
	public function testAPeriodThatCannotBeCountedIsUnnominatable(): void {
		$this->retention->method('calculateArchiveActionDate')->willReturn(null);
		$derivation = new NominationDerivation($this->retention);

		$lost = $derivation->derive($this->runOver(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P1Y']));
		self::assertSame(ArchivalNominationServiceInterface::STATUS_UNNOMINATABLE, $lost['status']);
		self::assertStringContainsString('could not be counted', $lost['reason']);

		$kept = $derivation->derive($this->runOver(['defaultNominatie' => 'retain_permanently', 'defaultBewaartermijn' => 'P1Y']));
		self::assertSame(ArchivalNominationServiceInterface::STATUS_NOMINATED, $kept['status']);
		self::assertNull($kept['disposalDate']);
	}//end testAPeriodThatCannotBeCountedIsUnnominatable()

	/**
	 * An unknown category is refused with a validation error and a null one passes.
	 *
	 * @return void
	 */
	public function testAnUnknownCategoryIsRefused(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturnMap([['B1', ['categorie' => 'B1']], ['ZZ', null]]);
		$derivation = new NominationDerivation($this->retention);

		$derivation->assertKnownCategory(null);
		$derivation->assertKnownCategory('B1');

		$this->expectException(ValidationException::class);
		$derivation->assertKnownCategory('ZZ');
	}//end testAnUnknownCategoryIsRefused()

	/**
	 * The final declaration is the explicit one, the graph's, or null.
	 *
	 * @return void
	 */
	public function testFinalDeclarationReadsTheExplicitOrTheGraphForm(): void {
		$derivation = new NominationDerivation($this->retention);
		$schema     = new Schema();

		self::assertNull($derivation->finalDeclaration($schema));

		$schema->setConfiguration(['x-openregister-lifecycle' => ['final' => ['from' => 'closed', 'field' => 'status']]]);
		self::assertSame(['from' => 'closed', 'field' => 'status'], $derivation->finalDeclaration($schema));

		$schema->setConfiguration(['x-openregister-lifecycle' => ['graph' => ['schema' => 'closed', 'finalField' => 'status']]]);
		self::assertSame(['from' => 'closed', 'field' => 'status'], $derivation->finalDeclaration($schema));

		$schema->setConfiguration(['x-openregister-lifecycle' => ['graph' => ['schema' => 'closed']]]);
		self::assertNull($derivation->finalDeclaration($schema));
	}//end testFinalDeclarationReadsTheExplicitOrTheGraphForm()
}//end class
