<?php

/**
 * Test of the report-templates register the engine's templates are validated against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\TestCase;

/**
 * An app's template may count distinct values and declare parameters, and the schema keeps both.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportTemplatesRegisterTest extends TestCase {

	/**
	 * The schema of the register.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);

		return $register['components']['schemas']['report-templates'];
	}//end schema()

	/**
	 * A section may use the count_distinct metric the engine runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testASectionMayCountDistinctValues(): void {
		$metric = $this->schema()['properties']['sections']['items']['properties']['metric'];

		$this->assertContains('count_distinct', $metric['enum']);

	}//end testASectionMayCountDistinctValues()

	/**
	 * A section may add up its expression per object (sumexpr), as the engine runs it.
	 *
	 * @return void
	 */
	public function testASectionMaySumAnExpression(): void {
		$metric = $this->schema()['properties']['sections']['items']['properties']['metric'];

		$this->assertContains(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression::SUMEXPR, $metric['enum']);
	}//end testASectionMaySumAnExpression()

	/**
	 * The schema stores the parameters the `$param` markers refer to, with the types the binder accepts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testTheSchemaStoresTheDeclaredParameters(): void {
		$parameters = $this->schema()['properties']['parameters'];

		$this->assertSame('array', $parameters['type']);
		$this->assertSame(ReportParameters::TYPES, $parameters['items']['properties']['type']['enum']);
		$this->assertSame(['name'], $parameters['items']['required']);

	}//end testTheSchemaStoresTheDeclaredParameters()

}//end class
