<?php

/**
 * The NominationDerivation's own contract: which source decides, in which order, and when nothing can be nominated.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\NominationDerivation;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(NominationDerivation::class)]
#[UsesClass(NominationRun::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\CategoryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ClassificationOverride::class)]
#[UsesClass(\OCA\OpenRegister\Service\RetentionClock::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class NominationDerivationTest extends TestCase {
	private RetentionServiceInterface&MockObject $retention;
	private NominationDerivation $derivation;

	protected function setUp(): void {
		parent::setUp();
		$this->retention  = $this->createMock(RetentionServiceInterface::class);
		$this->derivation = new NominationDerivation(retentionService: $this->retention);
	}//end setUp()

	private static function nominationRun(array $archive): NominationRun {
		$run = new NominationRun(object: new ObjectEntity(), schema: new Schema());
		$run->archive = $archive;

		return $run;
	}//end nominationRun()

	public function testASelectionListRowDecidesAppraisalPeriodAndSource(): void {
		$this->retention->method('lookupSelectielijstEntry')->with('B1')->willReturn(
			['archiefnominatie' => 'vernietigen', 'bewaartermijn' => 'P5Y', 'categorie' => 'B1', 'bron' => 'Selectielijst 2020']
		);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2031-01-01');

		$derived = $this->derivation->derive(run: self::nominationRun(['classification' => 'B1', 'defaultNominatie' => 'bewaren']));

		$this->assertSame(ArchivalNominationService::STATUS_NOMINATED, $derived['status']);
		$this->assertSame('vernietigen', $derived['appraisal'], 'The row wins over the schema default.');
		$this->assertSame('P5Y', $derived['period']);
		$this->assertSame(ArchivalNominationService::RULE_SELECTION_LIST, $derived['rule']);
		$this->assertSame('B1', $derived['selectionListRow']);
		$this->assertSame('Selectielijst 2020', $derived['source']);
		$this->assertSame('2031-01-01', $derived['disposalDate']);
		$this->assertSame('B1', $derived['classification']);
	}//end testASelectionListRowDecidesAppraisalPeriodAndSource()

	public function testWithoutARowTheSchemaDefaultDecidesAndALocalOverrideChangesThePeriod(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2030-06-01');

		$derived = $this->derivation->derive(
			run: self::nominationRun(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P7Y', 'bewaartermijnOverride' => 'P2Y'])
		);

		$this->assertSame('vernietigen', $derived['appraisal']);
		$this->assertSame('P2Y', $derived['period'], 'The local override replaces the default period.');
		$this->assertSame(ArchivalNominationService::RULE_LOCAL_OVERRIDE, $derived['rule']);
	}//end testWithoutARowTheSchemaDefaultDecidesAndALocalOverrideChangesThePeriod()

	public function testASchemaDefaultNamesItsOwnRuleWhenTheDeclarationDoesSo(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2030-06-01');

		$plain = $this->derivation->derive(run: self::nominationRun(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P7Y']));
		$annotated = $this->derivation->derive(
			run: self::nominationRun(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P7Y', 'defaultRule' => ArchivalNominationService::RULE_ARCHIVAL_ANNOTATION])
		);

		$this->assertSame(ArchivalNominationService::RULE_SCHEMA_DEFAULT, $plain['rule']);
		$this->assertSame(ArchivalNominationService::RULE_ARCHIVAL_ANNOTATION, $annotated['rule']);
	}//end testASchemaDefaultNamesItsOwnRuleWhenTheDeclarationDoesSo()

	public function testNothingToGoOnIsUnnominatableAndSaysWhy(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);

		$withCategory = $this->derivation->derive(run: self::nominationRun(['classification' => 'ZZ']));
		$withoutCategory = $this->derivation->derive(run: self::nominationRun([]));

		$this->assertSame(ArchivalNominationService::STATUS_UNNOMINATABLE, $withCategory['status']);
		$this->assertStringContainsString('no selectielijst row matches category ZZ', $withCategory['reason']);
		$this->assertStringContainsString('names no selectielijst category', $withoutCategory['reason']);
	}//end testNothingToGoOnIsUnnominatableAndSaysWhy()

	public function testAPeriodThatCannotBeCountedIsUnnominatableUnlessKeptForever(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn(null);

		$counted = $this->derivation->derive(run: self::nominationRun(['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P7Y']));
		$forever = $this->derivation->derive(run: self::nominationRun(['defaultNominatie' => 'bewaren', 'defaultBewaartermijn' => 'P7Y']));

		$this->assertSame(ArchivalNominationService::STATUS_UNNOMINATABLE, $counted['status']);
		$this->assertStringContainsString('P7Y could not be counted', $counted['reason']);
		$this->assertSame(ArchivalNominationService::STATUS_NOMINATED, $forever['status'], 'A record kept for ever needs no disposal date.');
	}//end testAPeriodThatCannotBeCountedIsUnnominatableUnlessKeptForever()

	public function testAnUnknownCategoryIsRefusedAndAKnownOrClearedOneIsNot(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturnCallback(static fn (string $c): ?array => $c === 'B1' ? ['categorie' => 'B1'] : null);

		$this->derivation->assertKnownCategory(classification: 'B1');
		$this->derivation->assertKnownCategory(classification: null);

		$this->expectException(ValidationException::class);
		$this->derivation->assertKnownCategory(classification: 'NOPE');
	}//end testAnUnknownCategoryIsRefusedAndAKnownOrClearedOneIsNot()

	public function testTheFinalDeclarationIsTheExplicitOneElseTheGraphBlocksElseNone(): void {
		$explicit = new Schema();
		$explicit->setConfiguration(['x-openregister-lifecycle' => ['final' => ['closed'], 'graph' => ['schema' => 'status', 'finalField' => 'isFinal']]]);
		$graph = new Schema();
		$graph->setConfiguration(['x-openregister-lifecycle' => ['graph' => ['schema' => 'status', 'finalField' => 'isFinal']]]);
		$none = new Schema();
		$none->setConfiguration(['x-openregister-lifecycle' => ['graph' => 'case']]);

		$this->assertSame(['closed'], $this->derivation->finalDeclaration(schema: $explicit));
		$this->assertSame(['from' => 'status', 'field' => 'isFinal'], $this->derivation->finalDeclaration(schema: $graph));
		$this->assertNull($this->derivation->finalDeclaration(schema: $none));
		$this->assertNull($this->derivation->finalDeclaration(schema: new Schema()));
	}//end testTheFinalDeclarationIsTheExplicitOneElseTheGraphBlocksElseNone()
}//end class
