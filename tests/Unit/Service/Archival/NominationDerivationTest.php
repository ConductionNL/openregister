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
		$this->retention = $this->getMockBuilder(className: RetentionService::class)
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

		$this->assertSame(expected: ArchivalNominationService::STATUS_NOMINATED, actual: $derived['status']);
		$this->assertSame(expected: ArchivalNominationService::RULE_SELECTION_LIST, actual: $derived['rule']);
		$this->assertSame(expected: 'vernietigen', actual: $derived['appraisal']);
		$this->assertSame(expected: 'P10Y', actual: $derived['period']);
		$this->assertSame(expected: '2036-01-01', actual: $derived['disposalDate']);
		$this->assertSame(expected: '11.1', actual: $derived['selectionListRow']);
		$this->assertSame(expected: 'Selectielijst 2020', actual: $derived['source']);
		$this->assertSame(expected: '11.1', actual: $run->classification);
	}

	public function testALocalOverrideTakesThePeriodFromTheSchemaDefault(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn('2027-01-01');

		$derived = $this->derivation->derive(
			run: $this->runFor(archive: ['classification' => '9.9', 'defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y', 'bewaartermijnOverride' => 'P1Y'])
		);

		$this->assertSame(expected: ArchivalNominationService::RULE_LOCAL_OVERRIDE, actual: $derived['rule']);
		$this->assertSame(expected: 'P1Y', actual: $derived['period']);
		$this->assertSame(expected: 'vernietigen', actual: $derived['appraisal']);
	}

	public function testNoSourceAtAllIsUnnominatableAndSaysWhichCategory(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);

		$derived = $this->derivation->derive(run: $this->runFor(archive: ['classification' => '4.2']));

		$this->assertSame(expected: ArchivalNominationService::STATUS_UNNOMINATABLE, actual: $derived['status']);
		$this->assertStringContainsString(needle: 'category 4.2', haystack: $derived['reason']);
	}

	public function testAPeriodThatCannotBeCountedIsUnnominatable(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);
		$this->retention->method('calculateArchiveActionDate')->willReturn(null);

		$derived = $this->derivation->derive(
			run: $this->runFor(archive: ['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y'])
		);

		$this->assertSame(expected: ArchivalNominationService::STATUS_UNNOMINATABLE, actual: $derived['status']);
		$this->assertStringContainsString(needle: 'P5Y could not be counted', haystack: $derived['reason']);
	}

	public function testAnUnknownCategoryIsRefusedAndNullIsAccepted(): void {
		$this->retention->method('lookupSelectielijstEntry')->willReturn(null);

		$this->derivation->assertKnownCategory(classification: null);

		$this->expectException(exception: ValidationException::class);
		$this->derivation->assertKnownCategory(classification: '99.99');
	}
}
