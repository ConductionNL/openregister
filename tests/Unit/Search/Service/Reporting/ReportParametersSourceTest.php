<?php

/**
 * A template's data source and sections may take their register and schema from
 * parameters, so one template (quality statistics) counts in any register and schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class ReportParametersSourceTest extends TestCase {
	/**
	 * A template whose data source and one section name their register and schema by parameter.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'parameters' => [
				['name' => 'register', 'type' => 'string', 'required' => true],
				['name' => 'schema', 'type' => 'string', 'required' => true],
				['name' => 'archive', 'type' => 'integer', 'default' => 7],
			],
			'dataSource' => ['register' => ['$param' => 'register'], 'schema' => ['$param' => 'schema'], 'filters' => []],
			'sections' => [
				['key' => 'own', 'type' => 'total', 'register' => ['$param' => 'archive'], 'schema' => 'fixed'],
				['key' => 'plain', 'type' => 'total'],
			],
		];
	}//end template()

	public function testTheDataSourceTakesItsRegisterAndSchemaFromParameters(): void {
		$bound = (new ReportParameters())->bind(template: self::template(), values: ['register' => 'catalogue', 'schema' => 'product']);

		self::assertSame('catalogue', $bound['dataSource']['register']);
		self::assertSame('product', $bound['dataSource']['schema']);
		self::assertSame(7, $bound['sections'][0]['register']);
		self::assertSame('fixed', $bound['sections'][0]['schema']);
		self::assertSame(['key' => 'plain', 'type' => 'total'], $bound['sections'][1]);
	}//end testTheDataSourceTakesItsRegisterAndSchemaFromParameters()

	public function testAMissingRequiredRegisterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportParameters())->bind(template: self::template(), values: ['schema' => 'product']);
	}//end testAMissingRequiredRegisterIsRefused()

	public function testARegisterThatIsNotAMarkerOrTextIsRefused(): void {
		$template = self::template();
		$template['dataSource']['register'] = ['nested' => ['$param' => 'register']];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('slug, uuid or id');

		(new ReportParameters())->bind(template: $template, values: ['register' => 'catalogue', 'schema' => 'product']);
	}//end testARegisterThatIsNotAMarkerOrTextIsRefused()
}//end class
