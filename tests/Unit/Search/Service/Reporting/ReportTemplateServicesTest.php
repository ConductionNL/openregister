<?php

/**
 * Unit tests for ReportTemplateServices.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportExportPackageRender;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateAudience;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;

/**
 * The audience check and the export package renderer a template render may use.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportTemplateServicesTest extends TestCase {

	public function testATemplateWithoutAnAudienceNeedsNoAudienceCheck(): void {
		$services = new ReportTemplateServices();

		$services->assertAudience(template: ['sections' => []]);
		$services->assertAudience(template: ['audience' => []]);
		$services->assertAudience(template: ['audience' => '']);

		$this->addToAssertionCount(count: 3);
	}

	public function testATemplateThatNamesAnAudienceIsRefusedWithoutAnAudienceCheck(): void {
		$this->expectException(exception: NotAuthorizedException::class);

		(new ReportTemplateServices())->assertAudience(template: ['audience' => ['groups' => ['controllers']]]);
	}

	public function testAMalformedAudienceIsNotTreatedAsNoAudience(): void {
		$this->expectException(exception: NotAuthorizedException::class);

		(new ReportTemplateServices())->assertAudience(template: ['audience' => false]);
	}

	public function testTheAudienceCheckDecidesForATemplateThatNamesAnAudience(): void {
		$template = ['audience' => ['groups' => ['controllers']]];
		$audience = $this->createMock(originalClassName: ReportTemplateAudience::class);
		$audience->expects($this->once())->method('assertAllowed')->with($template)
			->willThrowException(new NotAuthorizedException(message: 'no'));

		$this->expectException(exception: NotAuthorizedException::class);

		(new ReportTemplateServices(audience: $audience))->assertAudience(template: $template);
	}

	public function testAPackageFormatIsRefusedWithoutAPackageRenderer(): void {
		$this->expectException(exception: InvalidArgumentException::class);

		(new ReportTemplateServices())->packageRender(format: ReportExportPackageRender::FORMAT_JSON);
	}

	public function testEachPackageFormatPicksItsOwnRender(): void {
		$package = new ReportExportPackageRender(rows: $this->createMock(originalClassName: ReportRowReader::class));
		$services = new ReportTemplateServices(package: $package);

		$xml = new ReflectionFunction($services->packageRender(format: ReportExportPackageRender::FORMAT_XML));
		$json = new ReflectionFunction($services->packageRender(format: ReportExportPackageRender::FORMAT_JSON));

		$this->assertSame(expected: 'renderXml', actual: $xml->getName());
		$this->assertSame(expected: 'render', actual: $json->getName());
		$this->assertSame(expected: $package, actual: $xml->getClosureThis());
	}
}
