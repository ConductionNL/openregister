<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Search\Controller\Support\TransparencyReportAnswers;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportTarget;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The Woo transparency report answer per format.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
#[CoversClass(TransparencyReportAnswers::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest::class)]
final class TransparencyReportAnswersTest extends TestCase {
	/**
	 * The report service.
	 *
	 * @var TransparencyComplianceReport&MockObject
	 */
	private TransparencyComplianceReport $report;

	/**
	 * The renderer.
	 *
	 * @var ReportRenderService&MockObject
	 */
	private ReportRenderService $render;

	/**
	 * The answers under test.
	 *
	 * @var TransparencyReportAnswers
	 */
	private TransparencyReportAnswers $answers;

	/**
	 * The request every answer is built for.
	 *
	 * @var TransparencyReportRequest
	 */
	private TransparencyReportRequest $request;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->report = $this->createMock(TransparencyComplianceReport::class);
		$this->render = $this->createMock(ReportRenderService::class);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static function (string $route, array $args): string {
				return 'https://nc.example/'.$route.'/'.implode('/', $args);
			}
		);
		$this->answers = new TransparencyReportAnswers(report: $this->report, render: $this->render, urls: $urls);
		$this->request = new TransparencyReportRequest(target: new TransparencyReportTarget(registerRef: 'woo', schemaRef: 'besluit'), year: 2026, fields: new TransparencyReportFields());
	}//end setUp()

	/**
	 * The json format is the compliance figures, and nothing is rendered.
	 *
	 * @return void
	 */
	public function testJsonIsTheComplianceFigures(): void {
		$this->report->expects($this->once())->method('compliance')->with($this->request)->willReturn(['year' => 2026, 'total' => 3]);
		$this->render->expects($this->never())->method('renderContent');

		$response = $this->answers->answer(request: $this->request, format: 'json');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(['year' => 2026, 'total' => 3], $response->getData());
	}//end testJsonIsTheComplianceFigures()

	/**
	 * The plooi format is a JSON download named after the register and year, each document referenced by its object page.
	 *
	 * @return void
	 */
	public function testPlooiIsThePublicationPackageDownload(): void {
		$this->report->expects($this->once())->method('publicationPackage')->willReturnCallback(
			static function (TransparencyReportRequest $request, callable $reference): array {
				return ['register' => 'woo', 'documents' => [['ref' => $reference('woo', 'besluit', 'u-1')]]];
			}
		);

		$response = $this->answers->answer(request: $this->request, format: 'plooi');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertStringContainsString('woo-publicatie_woo_2026.json', (string)$response->getHeaders()['Content-Disposition']);
		$package = json_decode(json: $response->render(), associative: true);
		$this->assertSame('https://nc.example/openregister.objects.show/woo/besluit/u-1', $package['documents'][0]['ref']);
	}//end testPlooiIsThePublicationPackageDownload()

	/**
	 * A report format renders the annual content and downloads the bytes, name and type the renderer made.
	 *
	 * @return void
	 */
	public function testAReportFormatDownloadsTheRenderedAnnualReport(): void {
		$content = new ReportContent(dashboard: [], resolvedWidgets: []);
		$this->report->expects($this->once())->method('annualContent')->with($this->request)->willReturn($content);
		$this->report->expects($this->never())->method('compliance');
		$this->render->expects($this->once())->method('renderContent')->with($content, 'xlsx')
			->willReturn(['bytes' => 'XLSX', 'filename' => 'woo-jaarverslag_2026.xlsx', 'mime' => 'application/vnd.ms-excel']);

		$response = $this->answers->answer(request: $this->request, format: 'xlsx');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('XLSX', $response->render());
		$this->assertStringContainsString('woo-jaarverslag_2026.xlsx', (string)$response->getHeaders()['Content-Disposition']);
		$this->assertSame('application/vnd.ms-excel', $response->getHeaders()['Content-Type']);
	}//end testAReportFormatDownloadsTheRenderedAnnualReport()
}//end class
