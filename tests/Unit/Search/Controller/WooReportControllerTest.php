<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Search\Controller\WooReportController;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\WooComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\WooReportFields;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The Woo compliance endpoint: its required parameters, the json answer, the plooi package and the rendered report formats.
 */
class WooReportControllerTest extends TestCase {
	/**
	 * The report service.
	 *
	 * @var WooComplianceReport&MockObject
	 */
	private WooComplianceReport $report;

	/**
	 * The renderer.
	 *
	 * @var ReportRenderService&MockObject
	 */
	private ReportRenderService $render;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->report = $this->createMock(originalClassName: WooComplianceReport::class);
		$this->render = $this->createMock(originalClassName: ReportRenderService::class);
	}//end setUp()

	/**
	 * A controller over a request with the given parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return WooReportController
	 */
	private function controller(array $params): WooReportController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($params): mixed {
				return ($params[$key] ?? $default);
			}
		);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static function (string $route, array $args): string {
				return 'https://nc.example/'.$route.'/'.implode('/', $args);
			}
		);

		return new WooReportController(
			request: $request,
			report: $this->report,
			render: $this->render,
			urls: $urls,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * Parameter sets that are refused before anything is read.
	 *
	 * @return array<string, array{0: array}>
	 */
	public static function refused(): array {
		return [
			'no register' => [['year' => '2026']],
			'a blank register' => [['register' => '  ', 'year' => '2026']],
			'no year' => [['register' => 'woo']],
			'a two-digit year' => [['register' => 'woo', 'year' => '26']],
			'a field that is not a property name' => [['register' => 'woo', 'year' => '2026', 'titleField' => 'a-b']],
			'an unknown format' => [['register' => 'woo', 'year' => '2026', 'format' => 'docx']],
		];
	}//end refused()

	/**
	 * A missing register, a bad year, a bad field name or an unknown format is a 400 and reads nothing.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testBadParametersAreA400(array $params): void {
		$this->report->expects($this->never())->method('compliance');
		$this->report->expects($this->never())->method('annualContent');

		$response = $this->controller(params: $params)->compliance();

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertArrayHasKey(key: 'error', array: $response->getData());
	}//end testBadParametersAreA400()

	/**
	 * Without a format the answer is the compliance json for the trimmed register, schema and year.
	 *
	 * @return void
	 */
	public function testTheDefaultFormatIsTheComplianceJson(): void {
		$this->report->expects($this->once())->method('compliance')
			->with('woo', 'besluit', 2026, $this->isInstanceOf(className: WooReportFields::class))
			->willReturn(['year' => 2026, 'total' => 3]);

		$response = $this->controller(params: ['register' => ' woo ', 'schema' => ' besluit ', 'year' => ' 2026 '])->compliance();

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['year' => 2026, 'total' => 3], actual: $response->getData());
	}//end testTheDefaultFormatIsTheComplianceJson()

	/**
	 * The plooi format downloads the publication package, its references pointing at the object pages.
	 *
	 * @return void
	 */
	public function testPlooiDownloadsThePublicationPackage(): void {
		$this->report->expects($this->once())->method('publicationPackage')->willReturnCallback(
			static function (string $registerRef, string $schemaRef, int $year, WooReportFields $fields, $today, callable $reference): array {
				return ['register' => 'woo', 'documents' => [['ref' => $reference('woo', 'besluit', 'u-1')]]];
			}
		);

		$response = $this->controller(params: ['register' => 'woo', 'year' => '2026', 'format' => 'PLOOI'])->compliance();

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$package = json_decode(json: $response->render(), associative: true);
		$this->assertSame(expected: 'https://nc.example/openregister.objects.show/woo/besluit/u-1', actual: $package['documents'][0]['ref']);
	}//end testPlooiDownloadsThePublicationPackage()

	/**
	 * A report format renders the annual content and downloads what the renderer made.
	 *
	 * @return void
	 */
	public function testAReportFormatRendersTheAnnualContent(): void {
		$content = new ReportContent(dashboard: [], resolvedWidgets: []);
		$this->report->expects($this->once())->method('annualContent')->willReturn($content);
		$this->render->expects($this->once())->method('renderContent')->with($content, 'csv')
			->willReturn(['bytes' => "a;b\n", 'filename' => 'woo-jaarverslag_2026.csv', 'mime' => 'text/csv']);

		$response = $this->controller(params: ['register' => 'woo', 'year' => '2026', 'format' => 'csv'])->compliance();

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: "a;b\n", actual: $response->render());
	}//end testAReportFormatRendersTheAnnualContent()

	/**
	 * An unknown register (the service's not-found) is a 404 with its message.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterIsA404(): void {
		$this->report->method('compliance')->willThrowException(new RuntimeException(message: 'Register not found: nope'));

		$response = $this->controller(params: ['register' => 'nope', 'year' => '2026'])->compliance();

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Register not found: nope'], actual: $response->getData());
	}//end testAnUnknownRegisterIsA404()
}//end class
