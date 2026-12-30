<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Service\Oas\NlGovConformanceReport;
use OCA\OpenRegister\Service\Oas\NlGovConformanceService;
use OCA\OpenRegister\Service\Oas\NlGovFindings;
use OCA\OpenRegister\Service\Oas\NlGovResponseProbe;
use OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue;
use OCA\OpenRegister\Service\Oas\OasIssue;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use OCA\OpenRegister\Service\OasServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The conformance service builds its report from one generation of the document.
 */
#[CoversClass(NlGovConformanceService::class)]
#[UsesClass(NlGovConformanceReport::class)]
#[UsesClass(NlGovRuleCatalogue::class)]
#[UsesClass(NlGovFindings::class)]
#[UsesClass(OasValidationReport::class)]
#[UsesClass(OasIssue::class)]
class NlGovConformanceServiceTest extends TestCase {

	private OasServiceInterface&MockObject $oasService;

	private NlGovResponseProbe&MockObject $probe;

	private NlGovConformanceService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->oasService = $this->createMock(OasServiceInterface::class);
		$this->probe      = $this->createMock(NlGovResponseProbe::class);
		$time             = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(
			static fn (string $time = 'now', ?DateTimeZone $timezone = null): DateTime => new DateTime('2026-12-30T10:00:00', ($timezone ?? new DateTimeZone('UTC')))
		);
		$this->oasService->method('getLastValidationReport')->willReturn(new OasValidationReport());
		$this->service = new NlGovConformanceService($this->oasService, $this->probe, $time);
	}

	public function testReportOfAllRegistersGeneratesTheDocumentAndSkipsTheProbe(): void {
		$this->oasService->expects($this->once())->method('createOas')->with(null)->willReturn([]);
		$this->probe->expects($this->never())->method('lastResult');

		$report = $this->service->report();

		$this->assertSame(NlGovRuleCatalogue::RULESET_VERSION, $report['ruleset']);
		$this->assertSame('2026-12-30T10:00:00+00:00', $report['generatedAt']);
		$this->assertNull($report['probedAt']);
		$this->assertCount(count(NlGovRuleCatalogue::rules()), $report['rules']);
	}

	public function testReportOfOneRegisterReadsItsKeptProbe(): void {
		$this->oasService->expects($this->once())->method('createOas')->with('7')->willReturn([]);
		$this->probe->expects($this->once())->method('lastResult')->with('7')->willReturn(['probedAt' => '2026-12-29T08:00:00+00:00', 'rules' => []]);

		$report = $this->service->report('7');

		$this->assertSame('2026-12-29T08:00:00+00:00', $report['probedAt']);
	}

	public function testReportOfOneRegisterWithoutAKeptProbeHasNoProbeTime(): void {
		$this->oasService->method('createOas')->willReturn([]);
		$this->probe->method('lastResult')->willReturn(null);

		$this->assertNull($this->service->report('7')['probedAt']);
	}

	public function testProbeRunsOnTheGeneratedDocumentAndReportsItsResult(): void {
		$oas = ['openapi' => '3.0.0', 'paths' => []];
		$this->oasService->expects($this->once())->method('createOas')->with('7')->willReturn($oas);
		$this->probe->expects($this->once())->method('probe')->with('7', $oas)->willReturn(['probedAt' => '2026-12-30T09:59:00+00:00', 'rules' => []]);

		$report = $this->service->probe('7');

		$this->assertSame('2026-12-30T09:59:00+00:00', $report['probedAt']);
		$this->assertSame('2026-12-30T10:00:00+00:00', $report['generatedAt']);
	}

	public function testAMissingRegisterIsNotSwallowed(): void {
		$this->oasService->method('createOas')->willThrowException(new DoesNotExistException('no register'));
		$this->probe->expects($this->never())->method('probe');

		$this->expectException(DoesNotExistException::class);
		$this->service->probe('missing');
	}
}
