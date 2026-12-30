<?php

/**
 * The report-templates schema declares every member a template needs to render.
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

use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * An import keeps only the properties the schema declares, so a member that
 * `ReportParameters` reads from a template must be declared here.
 */
#[CoversNothing]
final class ReportTemplatesRegisterTest extends TestCase {

	/**
	 * The schema declares `parameters` with the types ReportParameters accepts.
	 *
	 * @return void
	 */
	public function testTheSchemaDeclaresRunTimeParameters(): void {
		$register   = json_decode((string) file_get_contents(dirname(__DIR__, 5) . '/lib/Settings/report_templates_register.json'), true);
		$properties = $register['components']['schemas']['report-templates']['properties'];

		$this->assertArrayHasKey('parameters', $properties);
		$this->assertSame('array', $properties['parameters']['type']);
		$item = $properties['parameters']['items'];
		$this->assertSame(['name'], $item['required']);
		$this->assertSame(ReportParameters::TYPES, $item['properties']['type']['enum']);
		$this->assertSame('boolean', $item['properties']['required']['type']);
	}//end testTheSchemaDeclaresRunTimeParameters()
}//end class
