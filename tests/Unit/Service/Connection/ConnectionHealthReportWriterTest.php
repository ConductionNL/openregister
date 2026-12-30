<?php

/**
 * ConnectionHealthReportWriter unit tests.
 *
 * The subject, the mail lines in their three parts and the formula-safe CSV.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Connection\ConnectionHealthParts;
use OCA\OpenRegister\Service\Connection\ConnectionHealthReportWriter;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The subject, lines and CSV of a connection health report.
 */
#[CoversClass(\OCA\OpenRegister\Service\Connection\ConnectionHealthReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Connection\ConnectionHealthParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Connection\ConnectionHealthReport::class)]
final class ConnectionHealthReportWriterTest extends TestCase {

	/**
	 * The writer, with sentences filled in as given.
	 *
	 * @return ConnectionHealthReportWriter
	 */
	private function writer(): ConnectionHealthReportWriter {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ConnectionHealthReportWriter(l10n: $l10n);
	}//end writer()

	/**
	 * Nothing to report: an all-clear subject and the empty-part sentences.
	 *
	 * @return void
	 */
	public function testAnEmptyReportIsAllClear(): void {
		$report = $this->writer()->report(
			parts: new ConnectionHealthParts(attention: [], sources: [], all: [], notes: ['capped']),
			now: new DateTimeImmutable('2026-11-13T07:00:00+00:00')
		);

		$this->assertSame(0, $report->attention);
		$this->assertSame('Connection report 2026-11-13: all clear', $report->subject);
		$this->assertSame(
			['Needs attention', 'Nothing needs attention.', 'Runs per source system', 'No scheduled pulls ran in this period.', 'All connections', 'capped'],
			$report->lines
		);
	}//end testAnEmptyReportIsAllClear()

	/**
	 * The lines label each row with its app, and the CSV puts every part in its section, formula-safe.
	 *
	 * @return void
	 */
	public function testLinesAndCsvCarryEveryPart(): void {
		$attention = [['app' => '', 'name' => 'Mail', 'status' => 'error', 'message' => '=cmd', 'since' => 't1', 'link' => '/s']];
		$sources = [
			's1' => [
				'source' => 'BRP', 'name' => 'Pull', 'runs' => 2, 'succeeded' => 1, 'failed' => 1, 'found' => 5,
				'created' => 3, 'updated' => 1, 'invalid' => 1, 'last' => 't2', 'message' => 'x',
			],
		];
		$all = [['app' => 'mail', 'name' => 'Mail', 'status' => 'error']];

		$report = $this->writer()->report(
			parts: new ConnectionHealthParts(attention: $attention, sources: $sources, all: $all, notes: []),
			now: new DateTimeImmutable('2026-11-13T07:00:00+00:00')
		);

		$this->assertSame('Connection report 2026-11-13: 1 need attention', $report->subject);
		$this->assertContains('Mail: error. =cmd t1 /s', $report->lines);
		$this->assertContains('BRP / Pull: 2 runs, 1 succeeded, 1 failed, 5 found, 3 created, 1 updated, 1 invalid, last finished t2.', $report->lines);
		$this->assertContains('mail: Mail (error)', $report->lines);

		$this->assertStringStartsWith("\xEF\xBB\xBF" . 'section,app,source,name,status,', $report->csv);
		$this->assertStringContainsString("attention,,,Mail,error,,,,,,,,t1,'=cmd\n", $report->csv);
		$this->assertStringContainsString("runs,,BRP,Pull,,2,1,1,5,3,1,1,t2,x\n", $report->csv);
		$this->assertStringContainsString("connections,mail,,Mail,error,", $report->csv);
	}//end testLinesAndCsvCarryEveryPart()
}//end class
