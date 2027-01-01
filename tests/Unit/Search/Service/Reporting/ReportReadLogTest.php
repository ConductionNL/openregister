<?php

/**
 * A template's read trail: one read entry per counted object, only when asked for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\ReadRecorderInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailUse;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportExportPackageRender;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadLog;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices;
use OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources;
use PHPUnit\Framework\TestCase;

/**
 * The three scenarios of report-read-logging, and the option's check.
 */
class ReportReadLogTest extends TestCase {

	/**
	 * The read entries the recorder built, per object uuid.
	 *
	 * @var array<int, AuditTrail>
	 */
	private array $entries = [];

	/**
	 * A template on register `zaken`, schema `zaak`, with two sections.
	 *
	 * @param array<string, mixed> $extra Options added to the template.
	 *
	 * @return array<string, mixed>
	 */
	private function template(array $extra = []): array {
		return $extra + [
			'id' => 'tpl-1',
			'dataSource' => ['register' => 'zaken', 'schema' => 'zaak'],
			'sections' => [
				['key' => 'total', 'type' => 'total'],
				['key' => 'per-status', 'type' => 'grouped', 'groupBy' => 'status'],
			],
		];
	}//end template()

	/**
	 * An object with a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}//end object()

	/**
	 * A row reader that finds the given objects for every section.
	 *
	 * @param array<int, ObjectEntity> $objects The objects every section matches.
	 *
	 * @return ReportRowReader
	 */
	private function rows(array $objects): ReportRowReader {
		$rows = $this->createMock(ReportRowReader::class);
		$rows->method('pair')->willReturn([new Register(), new Schema()]);
		$rows->method('entities')->willReturnCallback(
			static function () use ($objects): \Generator {
				yield from $objects;
			}
		);
		return $rows;
	}//end rows()

	/**
	 * A recorder that keeps every deferred read entry.
	 *
	 * @return ReadRecorderInterface
	 */
	private function recorder(): ReadRecorderInterface {
		$reads = $this->createMock(ReadRecorderInterface::class);
		$reads->expects($this->never())->method('recordRead');
		$reads->method('deferRead')->willReturnCallback(
			function (ObjectEntity $object): AuditTrail {
				$entry = new AuditTrail();
				$entry->setObjectUuid($object->getUuid());
				$entry->setAction('read');
				$this->entries[] = $entry;
				return $entry;
			}
		);
		return $reads;
	}//end recorder()

	/**
	 * A generator whose sections count nothing and whose render returns an empty file.
	 *
	 * @param ReportReadLog $log The read log.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function generator(ReportReadLog $log): ReportTemplateGenerator {
		$query = $this->createMock(ReportSectionQuery::class);
		$query->method('data')->willReturn(['groups' => []]);
		$render = $this->createMock(ReportRenderService::class);
		$render->method('renderContent')->willReturn(['mime' => 'text/csv', 'filename' => 'r.csv', 'bytes' => '']);
		return new ReportTemplateGenerator(new ReportRowSections($query), $render, trail: new ReportAuditTrailUse(reads: $log));
	}//end generator()

	public function testReadsAreLoggedPerCountedObjectNamingTheTemplate(): void {
		$log = new ReportReadLog($this->rows([$this->object('a'), $this->object('b')]), $this->recorder());

		$this->generator($log)->generate($this->template(['logReads' => true]), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');

		$this->assertSame(['a', 'b'], array_map(static fn (AuditTrail $e): ?string => $e->getObjectUuid(), $this->entries));
		foreach ($this->entries as $entry) {
			$this->assertSame('read', $entry->getAction());
			$this->assertSame(['reportTemplate' => 'tpl-1'], $entry->getResultSummary());
		}
	}//end testReadsAreLoggedPerCountedObjectNamingTheTemplate()

	/**
	 * The template name joins what the attributions already sealed in the entry's result summary
	 * (purpose, token, organisation, acting agent); it never replaces it.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testTheTemplateNameKeepsTheSealedAttributions(): void {
		$reads = $this->createMock(ReadRecorderInterface::class);
		$reads->method('deferRead')->willReturnCallback(
			function (ObjectEntity $object): AuditTrail {
				$entry = new AuditTrail();
				$entry->setObjectUuid($object->getUuid());
				$entry->setResultSummary(['purpose' => 'case-handling', 'token' => ['consumer' => 'koppeling-1']]);
				$this->entries[] = $entry;
				return $entry;
			}
		);
		$log = new ReportReadLog($this->rows([$this->object('a')]), $reads);

		$this->generator($log)->generate($this->template(['logReads' => true]), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');

		$this->assertCount(1, $this->entries);
		$this->assertSame(
			['purpose' => 'case-handling', 'token' => ['consumer' => 'koppeling-1'], 'reportTemplate' => 'tpl-1'],
			$this->entries[0]->getResultSummary()
		);
	}//end testTheTemplateNameKeepsTheSealedAttributions()

	public function testATemplateWithoutTheOptionWritesNoReadEntries(): void {
		$rows = $this->createMock(ReportRowReader::class);
		$rows->expects($this->never())->method('entities');
		$reads = $this->createMock(ReadRecorderInterface::class);
		$reads->expects($this->never())->method('deferRead');

		$this->generator(new ReportReadLog($rows, $reads))->generate($this->template(), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
		$this->generator(new ReportReadLog($rows, $reads))->generate($this->template(['logReads' => false]), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testATemplateWithoutTheOptionWritesNoReadEntries()

	public function testAnObjectTwoSectionsCountIsLoggedOncePerRender(): void {
		$shared = $this->object('a');
		$log = new ReportReadLog($this->rows([$shared, $this->object('b')]), $this->recorder());
		$period = new ReportPeriod('2026-01-01', '2026-12-31');
		$template = $this->template(['logReads' => true]);
		$counted = [];
		foreach ($template['sections'] as $section) {
			$counted[] = [new ReportSectionSource($template, $section), $period];
		}

		$this->assertSame(2, $log->record($template, $counted));
		$this->assertCount(2, $this->entries);
	}//end testAnObjectTwoSectionsCountIsLoggedOncePerRender()

	public function testAComparedYearCountsAsWellAndNarrowsItsOwnPeriod(): void {
		$filters = [];
		$rows = $this->createMock(ReportRowReader::class);
		$rows->method('pair')->willReturn([new Register(), new Schema()]);
		$rows->method('entities')->willReturnCallback(
			static function (array $pair, array $filter) use (&$filters): \Generator {
				$filters[] = $filter;
				yield from [];
			}
		);
		$template = $this->template(['logReads' => true]);
		$template['sections'] = [['key' => 'total', 'type' => 'total', 'compareWithPreviousYear' => true]];

		$this->generator(new ReportReadLog($rows, $this->recorder()))->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');

		$this->assertCount(2, $filters);
		$this->assertNotEquals($filters[0], $filters[1]);
	}//end testAComparedYearCountsAsWellAndNarrowsItsOwnPeriod()

	public function testEveryPeriodBlockOfASectionCountsOnceEach(): void {
		$filters = [];
		$rows = $this->createMock(ReportRowReader::class);
		$rows->method('pair')->willReturn([new Register(), new Schema()]);
		$rows->method('entities')->willReturnCallback(
			static function (array $pair, array $filter) use (&$filters): \Generator {
				$filters[] = $filter;
				yield from [];
			}
		);
		$template = $this->template(['logReads' => true]);
		$template['sections'] = [['key' => 'total', 'type' => 'total', 'years' => 3, 'compareWithPreviousPeriod' => true]];

		$this->generator(new ReportReadLog($rows, $this->recorder()))->generate($template, new ReportPeriod('2026-01-01', '2026-06-30'), 'csv');

		// Two earlier years, the requested half year and the half year before it: four reads, each over its own period.
		$this->assertCount(4, $filters);
		$this->assertCount(4, array_unique(array_map('serialize', $filters)));
	}//end testEveryPeriodBlockOfASectionCountsOnceEach()

	public function testANonBooleanOptionIsRefusedBeforeAnythingIsRead(): void {
		$query = $this->createMock(ReportSectionQuery::class);
		$query->expects($this->never())->method('data');
		$rows  = $this->createMock(ReportRowReader::class);
		$rows->expects($this->never())->method('entities');
		$generator = new ReportTemplateGenerator(new ReportRowSections($query), $this->createMock(ReportRenderService::class), trail: new ReportAuditTrailUse(reads: new ReportReadLog($rows, $this->recorder())));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`logReads` MUST be true or false');
		$generator->generate($this->template(['logReads' => 'yes']), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testANonBooleanOptionIsRefusedBeforeAnythingIsRead()

	/**
	 * An audit-trail section counts trail entries, not objects, so a render with read logging on
	 * asks the row reader for nothing and writes no read entries.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testAnAuditTrailSectionLogsNoObjectReads(): void {
		$rows = $this->createMock(ReportRowReader::class);
		$rows->expects($this->never())->method('pair');
		$rows->expects($this->never())->method('entities');
		$trail = $this->createMock(ReportAuditTrailCounts::class);
		$trail->expects($this->once())->method('data')->willReturn(['groups' => []]);
		$render = $this->createMock(ReportRenderService::class);
		$render->method('renderContent')->willReturn(['mime' => 'text/csv', 'filename' => 'r.csv', 'bytes' => '']);
		$generator = new ReportTemplateGenerator(
			new ReportRowSections($this->createMock(ReportSectionQuery::class)),
			$render,
			trails: new ReportTrailSources(auditTrail: $trail),
			trail: new ReportAuditTrailUse(reads: new ReportReadLog($rows, $this->recorder()))
		);

		$template = ['id' => 'tpl-trail', 'logReads' => true, 'dataSource' => ['type' => 'auditTrail'], 'sections' => [['type' => 'grouped', 'groupBy' => 'action']]];
		$generator->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');

		$this->assertSame([], $this->entries);
	}//end testAnAuditTrailSectionLogsNoObjectReads()

	/**
	 * An export package hands over the data source's objects, so a `logReads: true` template exported as a
	 * package logs a read of each of them, once, naming the template.
	 *
	 * @spec openspec/changes/report-read-logging/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testAPackageExportLogsTheReadsOfItsDataSource(): void {
		$rows = $this->rows(objects: [$this->object(uuid: 'a'), $this->object(uuid: 'b'), $this->object(uuid: 'a')]);
		$rows->method('rows')->willReturnCallback(
			static function (): \Generator {
				yield ['title' => 'Besluit A'];
			}
		);
		$generator = new ReportTemplateGenerator(
			sectionQuery: new ReportRowSections(sections: $this->createMock(type: ReportSectionQuery::class)),
			renderService: $this->createMock(type: ReportRenderService::class),
			services: new ReportTemplateServices(package: new ReportExportPackageRender(rows: $rows)),
			trail: new ReportAuditTrailUse(reads: new ReportReadLog(rows: $rows, reads: $this->recorder()))
		);
		$template = $this->template(extra: ['logReads' => true, 'export' => ['elements' => ['title' => ['from' => 'title']]]]);

		$rendered = $generator->generate(template: $template, period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'), format: ReportExportPackageRender::FORMAT_JSON);

		$this->assertSame(expected: 'application/json', actual: $rendered['mime']);
		$this->assertSame(expected: ['a', 'b'], actual: array_map(static fn (AuditTrail $e): ?string => $e->getObjectUuid(), $this->entries));
		foreach ($this->entries as $entry) {
			$this->assertSame(expected: ['reportTemplate' => 'tpl-1'], actual: $entry->getResultSummary());
		}
	}//end testAPackageExportLogsTheReadsOfItsDataSource()
}//end class
