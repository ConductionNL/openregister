<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Archival\ArchivalDefaults}.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Service\Archival\ArchivalDefaults;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\RecordState;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCA\OpenRegister\Service\RetentionRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArchivalDefaults::class)]
class ArchivalDefaultsTest extends TestCase {

	private SelectielijstResolver&MockObject $listResolver;

	private ArchiveActionDateCalculator&MockObject $calculator;

	private ArchivalDefaults $defaults;

	protected function setUp(): void {
		parent::setUp();

		$this->listResolver = $this->createMock(SelectielijstResolver::class);
		$this->calculator   = $this->createMock(ArchiveActionDateCalculator::class);
		$this->defaults     = new ArchivalDefaults(
			rules: new RetentionRules(
				$this->createMock(ArchivalSettingsInterface::class),
				$this->createMock(RetentionRowScanner::class),
				$this->calculator,
				$this->listResolver,
			)
		);
	}//end setUp()

	public function testTheSchemaDefaultsApplyWithoutACategory(): void {
		$this->listResolver->expects($this->never())->method('entryFor');

		$applied = $this->defaults->resolveArchivalDefaults(
			archiveConfig: ['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y'],
			classification: null
		);

		$this->assertSame('vernietigen', $applied['archiefnominatie']);
		$this->assertSame('P5Y', $applied['bewaartermijn']);
		$this->assertNull($applied['selectielijstBron']);
		$this->assertSame([], $applied['provenance']);
	}//end testTheSchemaDefaultsApplyWithoutACategory()

	public function testWithoutAnyDefaultTheNominationIsStillOpen(): void {
		$applied = $this->defaults->resolveArchivalDefaults(archiveConfig: [], classification: null);

		$this->assertSame('nog_niet_bepaald', $applied['archiefnominatie']);
		$this->assertNull($applied['bewaartermijn']);
	}//end testWithoutAnyDefaultTheNominationIsStillOpen()

	public function testTheSelectionListEntryOverridesTheSchemaDefaultsAndTheOverrideWinsForThePeriod(): void {
		$entry = new ObjectEntity();
		$entry->setObject(['archiefnominatie' => 'blijvend_bewaren', 'bewaartermijn' => 'P10Y', 'bron' => 'Lijst 2020']);
		$this->listResolver->method('entryFor')->with('B1')->willReturn($entry);
		$this->listResolver->method('provenanceOf')->willReturn(['selectionListVersion' => '2020']);

		$applied = $this->defaults->resolveArchivalDefaults(
			archiveConfig: ['defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y', 'bewaartermijnOverride' => 'P20Y'],
			classification: 'B1'
		);

		$this->assertSame('blijvend_bewaren', $applied['archiefnominatie']);
		$this->assertSame('P20Y', $applied['bewaartermijn']);
		$this->assertSame('Lijst 2020', $applied['selectielijstBron']);
		$this->assertSame(['selectionListVersion' => '2020'], $applied['provenance']);
	}//end testTheSelectionListEntryOverridesTheSchemaDefaultsAndTheOverrideWinsForThePeriod()

	public function testTheDecisionIsWrittenIntoTheRetentionBlockWithItsProvenance(): void {
		$retention = $this->defaults->withArchivalDefaults(
			retention: ['legalHold' => ['active' => false]],
			applied: [
				'archiefnominatie' => 'vernietigen',
				'bewaartermijn' => 'P5Y',
				'selectielijstBron' => 'Lijst',
				'classification' => 'B1',
				'provenance' => ['selectionListVersion' => '2020'],
			]
		);

		$this->assertSame('vernietigen', $retention['archiefnominatie']);
		$this->assertSame(RecordState::ACTIVE, $retention['archiefstatus']);
		$this->assertSame('B1', $retention['classification']);
		$this->assertSame('2020', $retention['selectionListVersion']);
		$this->assertSame(['active' => false], $retention['legalHold']);
	}//end testTheDecisionIsWrittenIntoTheRetentionBlockWithItsProvenance()

	public function testTheActionDateIsCalculatedOnlyWhenARetentionPeriodApplies(): void {
		$schema = new Schema();
		$schema->setArchive(['enabled' => true, 'defaultNominatie' => 'vernietigen', 'defaultBewaartermijn' => 'P5Y']);
		$object = new ObjectEntity();
		$object->setRetention([]);
		$this->calculator->expects($this->once())->method('calculate')->willReturn('2031-01-01');

		$retention = $this->defaults->retentionFor(object: $object, schema: $schema);

		$this->assertSame('2031-01-01', $retention['archiefactiedatum']);
		$this->assertSame('vernietigen', $retention['archiefnominatie']);
	}//end testTheActionDateIsCalculatedOnlyWhenARetentionPeriodApplies()

	public function testNoRetentionPeriodMeansNoActionDate(): void {
		$schema = new Schema();
		$schema->setArchive(['enabled' => true, 'defaultNominatie' => 'vernietigen']);
		$object = new ObjectEntity();
		$object->setRetention([]);
		$this->calculator->expects($this->never())->method('calculate');

		$retention = $this->defaults->retentionFor(object: $object, schema: $schema);

		$this->assertArrayNotHasKey('archiefactiedatum', $retention);
	}//end testNoRetentionPeriodMeansNoActionDate()
}//end class
