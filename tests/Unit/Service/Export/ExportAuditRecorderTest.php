<?php

/**
 * Unit tests for ExportAuditRecorder — an export is the moment data leaves.
 *
 * Two facts are asserted: a completed export writes one entry naming the actor,
 * the profile and the row count, and a refusal writes one naming the verb and
 * the reason. The third is the one that would otherwise bite in production: a
 * ledger that throws must not fail the export.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;
use OCA\OpenRegister\Service\Export\ExportAuditRecorder;
use OCA\OpenRegister\Service\Export\ExportRefusal;
use OCA\OpenRegister\Service\Export\ExportScope;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ExportAuditRecorderTest extends TestCase {
	public function testACompletedExportIsOneEntryNamingActorProfileAndRowCount(): void {
		$mapper = $this->createMock(AuditTrailMapper::class);
		$mapper->expects(self::once())
			->method('recordExport')
			->with(
				self::callback(
					static function (ExportOutcome $export): bool {
						$summary = $export->summary;
						return $export->outcome === ExportAuditRecorder::OUTCOME_COMPLETED
							&& $summary['profile'] === 'Maandelijkse aanlevering'
							&& $summary['rowCount'] === 412
							&& $summary['format'] === 'csv'
							&& $summary['valueMode'] === 'rendered'
							&& $export->target->register === 7
							&& $export->target->schema === 19
							&& $export->actorId === 'eigenaar-1';
					}
				)
			)
			->willReturn(new AuditTrail());

		(new ExportAuditRecorder(new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($mapper), new NullLogger()))->recordCompleted(
			'Maandelijkse aanlevering',
			412,
			'csv',
			'rendered',
			7,
			19,
			'eigenaar-1'
		);
	}//end testACompletedExportIsOneEntryNamingActorProfileAndRowCount()

	public function testARefusalIsRecordedWithItsReason(): void {
		$captured = [];
		$mapper = $this->createMock(AuditTrailMapper::class);
		$mapper->expects(self::once())
			->method('recordExport')
			->willReturnCallback(
				function (ExportOutcome $export) use (&$captured): AuditTrail {
					$captured = ['outcome' => $export->outcome, 'summary' => $export->summary];

					return new AuditTrail();
				}
			);

		(new ExportAuditRecorder(new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($mapper), new NullLogger()))->recordRefused(
			'Maandelijkse aanlevering',
			'export-right-missing',
			'User behandelaar-1 does not hold the export right on schema zaken.',
			7,
			19,
			'behandelaar-1'
		);

		self::assertSame(ExportAuditRecorder::OUTCOME_REFUSED, $captured['outcome']);
		self::assertSame('export', $captured['summary']['verb']);
		self::assertSame('export-right-missing', $captured['summary']['rule']);
		self::assertSame(0, $captured['summary']['rowCount']);
		self::assertStringContainsString('export right', $captured['summary']['reason']);
	}//end testARefusalIsRecordedWithItsReason()

	public function testALedgerThatThrowsDoesNotFailTheExport(): void {
		$mapper = $this->createMock(AuditTrailMapper::class);
		$mapper->expects(self::once())->method('recordExport')->willThrowException(new \RuntimeException('chain busy'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')
			->with('[ExportAudit] Could not record the export', self::callback(static fn (array $context): bool => $context['error'] === 'chain busy'));

		// A hash-chain hiccup must not turn a delivered aanlevering into a failure.
		(new ExportAuditRecorder(new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($mapper), $logger))->recordCompleted('p', 1, 'csv');
	}//end testALedgerThatThrowsDoesNotFailTheExport()

	/**
	 * A refusal for a named object carries that object's uuid in its summary; one without names none.
	 *
	 * @return void
	 */
	public function testARefusalNamesTheObjectItWasAskedFor(): void {
		$summaries = [];
		$mapper    = $this->createMock(AuditTrailMapper::class);
		$mapper->method('recordExport')->willReturnCallback(
			function (ExportOutcome $export) use (&$summaries): AuditTrail {
				$summaries[] = $export->summary;

				return new AuditTrail();
			}
		);
		$recorder = new ExportAuditRecorder(new \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder($mapper), new NullLogger());
		$refusal  = new ExportRefusal(profile: 'planninq-project-export', rule: 'export-right-missing', reason: 'Read but not export.');

		$recorder->recordRefusal($refusal, new ExportScope(register: 3, schema: 7, actorId: null, object: '33333333-3333-4333-8333-333333333333'));
		$recorder->recordRefusal($refusal, new ExportScope(register: 3, schema: 7, actorId: null));

		self::assertSame('33333333-3333-4333-8333-333333333333', $summaries[0]['object']);
		self::assertArrayNotHasKey('object', $summaries[1]);
	}
}
