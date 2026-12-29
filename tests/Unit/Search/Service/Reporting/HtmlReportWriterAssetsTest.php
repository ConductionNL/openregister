<?php

/**
 * Pins the page and widget templates of the HTML report, read from the files beside the writer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
final class HtmlReportWriterAssetsTest extends TestCase {

	/**
	 * Each asset reads back byte for byte as the constant it replaced (length and sha256 of that constant).
	 *
	 * @return array<string, array{string, int, string}>
	 */
	public static function assets(): array {
		return [
			'page'       => ['html-report-page.html', 310, 'f6f62884e64dd982306c191871425e98ef74343bd390863ad2f8e61314db0afc'],
			'widget'     => ['html-report-widget.html', 143, 'b94edd281714b2c65ce61ee08339851672ef1f3f7428c611cb0c0f7a95e069d0'],
			'stylesheet' => ['html-report.css', 1651, '43174a1a4c5b5831637c458803b03df5a8b282e8b4ce95a29217ef1ebbf0f814'],
		];
	}//end assets()

	#[DataProvider('assets')]
	public function testAnAssetIsTheTextItReplaced(string $name, int $length, string $sha256): void {
		$asset = (new ReflectionMethod(HtmlReportWriter::class, 'asset'))->invoke(null, $name);

		$this->assertSame($length, strlen($asset));
		$this->assertSame($sha256, hash('sha256', $asset));
	}//end testAnAssetIsTheTextItReplaced()

	public function testAWidgetIsRenderedInsideThePage(): void {
		$html = (new HtmlReportWriter())->write(
			['titel' => 'Q4 <figures>'],
			[['widget' => ['type' => 'kpi', 'title' => 'Open cases'], 'data' => ['value' => 7]]]
		);

		$this->assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"nl\">", $html);
		$this->assertStringContainsString('<title>Q4 &lt;figures&gt;</title>', $html);
		$this->assertStringContainsString('<section class="widget widget-kpi">', $html);
		$this->assertStringContainsString('<h2>Open cases</h2>', $html);
		$this->assertStringEndsWith("</main>\n</body>\n</html>", $html);
	}//end testAWidgetIsRenderedInsideThePage()
}//end class
