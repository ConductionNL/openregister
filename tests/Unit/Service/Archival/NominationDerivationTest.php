<?php

/**
 * Tests for NominationDerivation: which source decides the nomination, and when it cannot.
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
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\NominationDerivation;
use OCA\OpenRegister\Service\Archival\NominationRun;
use OCA\OpenRegister\Service\RetentionService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for NominationDerivation.
 */
class NominationDerivationTest extends TestCase {

	private RetentionService&MockObject $retention;
	private NominationDerivation $derivation;

	protected function setUp(): void {
		parent::setUp();
		$this->retention = $this->getMockBuilder(RetentionService::class)
			->disableOriginalConstructor()
			->onlyMethods(['lookupSelectielijstEntry', 'calculateArchiveActionDate'])
			->getMock();
		$this->derivation = new NominationDerivation(retentionService: $this->retention);
	}

	/**
	 * A run for a fresh record under the given archive block.
	 *
	 * @param array<string, mixed> $archive The archive block, as the declaration reader would hand it over.
	 *
	 * @return NominationRun The run.
	 */
	private function runFor(array $archive): NominationRun {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$run          = new NominationRun(object: $object, schema: new Schema());
		$run->archive = $archive;

		return $run;
	}

	public function testTheSelectielijstRowDecidesAndIsNamed(): void {
		$this->retention->method('lookupSelectielijstEntry')->with('11.1')->willReturn(
			['archiefnominatie' => 'vernietigen', 'bewaartermijn' => 'P10Y', 'categorie' => '11.1', 'bron' => 'Selectielijst 2020']
		);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2036-01-01');

		$run     = $this->runFor(archive: ['classification' => '11.1']);
		$derived = $this->derivation->derive(run: $run);

		$this->assertSame(ArchivalNominationService::STATUS_NOMINATED, $derived['status']);
		$this->assertSame(ArchivalNominationService::RULE_SELECTION_LIST, $derived['rule']);
		$this->assertSame('vernietigen', $derived['appraisal']);
		$this->assertSame('P10Y', $derived['period']);
		$this->assertSame('2036-01-01', $derived['disposalDate']);
		$this->assertSame('11.1', $derived['selectionListRow']);
		$this->assertSame('Selectielijst 2020', $derived['source']);
		$this->assertSame('11.1', $run->classification);
	}

	public function testALocalOverrideTakesThePeriodFromTheSchemaDefault(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2027-01-01');

		$derived = $this->derivation->derive(
			run: $this->runFor(archive: ['classification' => '9.9', 'defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y', 'bewaartermijnOverride' => 'P1Y'])
		);

		$this->assertSame(ArchivalNominationService::RULE_LOCAL_OVERRIDE, $derived['rule']);
		$this->assertSame('P1Y', $derived['period']);
		$this->assertSame('vernietigen', $derived['appraisal']);
	}

	public function testNoSourceAtAllIsUnnominatableAndSaysWhichCategory(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);

		$derived = $this->derivation->derive(run: $this->runFor(archive: ['classification' => '4.2']));

		$this->assertSame(ArchivalNominationService::STATUS_UNNOMINATABLE, $derived['status']);
		$this->assertStringContainsString('category 4.2', $derived['reason']);
	}

	public function testAPeriodThatCannotBeCountedIsUnnominatable(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn(null);

		$derived = $this->derivation->derive(
			run: $this->runFor(archive: ['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y'])
		);

		$this->assertSame(ArchivalNominationService::STATUS_UNNOMINATABLE, $derived['status']);
		$this->assertStringContainsString('P5Y could not be counted', $derived['reason']);
	}

	public function testAnUnknownCategoryIsRefusedAndNullIsAccepted(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);

		$this->derivation->assertKnownCategory(classification: null);

		$this->expectException(ValidationException::class);
		$this->derivation->assertKnownCategory(classification: '99.99');
	}
}
