<?php

/**
 * Tests the run-time parameters of a report template: declaration, typing,
 * and binding into the filters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportParametersTest extends TestCase {

	/**
	 * A template with a required `caseType` and an optional `year`.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		return [
			'parameters' => [
				['name' => 'caseType', 'type' => 'string', 'required' => true],
				['name' => 'year', 'type' => 'integer', 'default' => 2026],
			],
			'dataSource' => ['register' => 'r', 'schema' => 's', 'filters' => ['type' => ['$param' => 'caseType'], 'open' => true]],
			'sections' => [
				['type' => 'total', 'filters' => ['yr' => ['$param' => 'year'], 'nested' => ['kind' => ['$param' => 'caseType']]]],
				['type' => 'total'],
			],
		];
	}

	public function testAParameterIsBoundIntoTheDataSourceAndSectionFilters(): void {
		$bound = (new ReportParameters())->bind(template: $this->template(), values: ['caseType' => 'X']);

		$this->assertSame(['type' => 'X', 'open' => true], $bound['dataSource']['filters']);
		$this->assertSame(['yr' => 2026, 'nested' => ['kind' => 'X']], $bound['sections'][0]['filters']);
		$this->assertArrayNotHasKey('filters', $bound['sections'][1]);
	}

	public function testASuppliedValueIsTypedAndOverridesTheDefault(): void {
		$bound = (new ReportParameters())->bind(template: $this->template(), values: ['caseType' => 'X', 'year' => '2025']);

		$this->assertSame(2025, $bound['sections'][0]['filters']['yr']);
	}

	public function testAValueIsNeverSplicedIntoTheFilterShape(): void {
		$bound = (new ReportParameters())->bind(template: $this->template(), values: ['caseType' => '{"$ne":"x"}']);

		$this->assertSame('{"$ne":"x"}', $bound['dataSource']['filters']['type']);
	}

	public function testAnOptionalUserFilterWithoutAValueLeavesTheAuditTrailFilterOut(): void {
		$template = [
			'parameters' => [['name' => 'user', 'type' => 'string', 'required' => false]],
			'dataSource' => ['type' => 'auditTrail', 'filters' => ['user' => ['$param' => 'user'], 'action' => 'update']],
			'sections'   => [['type' => 'total', 'filters' => ['nested' => ['by' => ['$param' => 'user']]]]],
		];

		$unset = (new ReportParameters())->bind(template: $template, values: []);
		$this->assertSame(['action' => 'update'], $unset['dataSource']['filters']);
		$this->assertSame(['nested' => []], $unset['sections'][0]['filters']);

		$empty = (new ReportParameters())->bind(template: $template, values: ['user' => '']);
		$this->assertSame(['action' => 'update'], $empty['dataSource']['filters']);

		$set = (new ReportParameters())->bind(template: $template, values: ['user' => 'ann']);
		$this->assertSame(['user' => 'ann', 'action' => 'update'], $set['dataSource']['filters']);
	}

	public function testATemplateWithoutParametersIsReturnedAsIs(): void {
		$template = ['sections' => [['type' => 'total', 'filters' => ['a' => 1]]]];

		$this->assertSame($template, (new ReportParameters())->bind(template: $template, values: []));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'required missing'  => [[], 'Parameter `caseType` is required'],
			'wrong type'        => [['caseType' => 'X', 'year' => 'abc'], 'Parameter `year` MUST be of type integer'],
			'array for string'  => [['caseType' => ['X']], 'Parameter `caseType` MUST be of type string'],
			'undeclared'        => [['caseType' => 'X', 'other' => 1], 'Parameter `other` is not declared'],
		];
	}

	/**
	 * @param array<string, mixed> $values  The supplied values.
	 * @param string               $message The message part naming the parameter.
	 */
	#[DataProvider('refusals')]
	public function testABadRenderIsRefusedWithTheParameterNamed(array $values, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new ReportParameters())->bind(template: $this->template(), values: $values);
	}

	public function testAParameterIsBoundIntoALookupsOwnFilters(): void {
		$template               = $this->template();
		$template['sections'][] = [
			'type'    => 'grouped',
			'lookups' => ['spend' => ['schema' => 'ledger-line', 'filters' => ['administration' => ['$param' => 'caseType'], 'booked' => true]]],
		];

		$bound = (new ReportParameters())->bind(template: $template, values: ['caseType' => 'A']);

		$this->assertSame(['administration' => 'A', 'booked' => true], $bound['sections'][2]['lookups']['spend']['filters']);
		$this->assertSame('ledger-line', $bound['sections'][2]['lookups']['spend']['schema']);
	}

	public function testAParameterIsBoundIntoARollUpsFilters(): void {
		$template               = $this->template();
		$template['sections'][] = [
			'type'   => 'grouped',
			'rollUp' => ['schema' => 'account', 'key' => 'code', 'filters' => ['administrationId' => ['$param' => 'caseType'], 'active' => true]],
		];

		$bound = (new ReportParameters())->bind(template: $template, values: ['caseType' => 'A']);

		$this->assertSame(['administrationId' => 'A', 'active' => true], $bound['sections'][2]['rollUp']['filters']);
		$this->assertSame(['schema' => 'account', 'key' => 'code'], array_diff_key($bound['sections'][2]['rollUp'], ['filters' => true]));
	}

	public function testAMarkerForAnUndeclaredParameterInARollUpIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Parameter `ghost`');

		(new ReportParameters())->bind(
			template: ['sections' => [['type' => 'grouped', 'rollUp' => ['key' => 'code', 'filters' => ['a' => ['$param' => 'ghost']]]]]],
			values: []
		);
	}

	public function testAMarkerForAnUndeclaredParameterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Parameter `ghost`');

		(new ReportParameters())->bind(
			template: ['dataSource' => ['filters' => ['a' => ['$param' => 'ghost']]]],
			values: []
		);
	}

	public function testADeclarationWithAnUnknownTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('MUST have a type of');

		(new ReportParameters())->declared(template: ['parameters' => [['name' => 'a', 'type' => 'blob']]]);
	}

	public function testBooleanDateAndNumberTypesAreAccepted(): void {
		$template = [
			'parameters' => [
				['name' => 'b', 'type' => 'boolean'],
				['name' => 'd', 'type' => 'date'],
				['name' => 'n', 'type' => 'number'],
			],
			'dataSource' => ['filters' => ['b' => ['$param' => 'b'], 'd' => ['$param' => 'd'], 'n' => ['$param' => 'n']]],
		];

		$bound = (new ReportParameters())->bind(template: $template, values: ['b' => 'true', 'd' => '2026-01-31', 'n' => '1.5']);

		$this->assertSame(['b' => true, 'd' => '2026-01-31', 'n' => 1.5], $bound['dataSource']['filters']);
	}

	/**
	 * A template with an optional `pipeline` (no default) used in a section filter and a roll-up filter.
	 *
	 * @param bool $required Whether `pipeline` is required.
	 *
	 * @return array<string, mixed>
	 */
	private function pipelineTemplate(bool $required = false): array {
		return [
			'parameters' => [['name' => 'pipeline', 'type' => 'string', 'required' => $required]],
			'sections'   => [
				[
					'type'    => 'total',
					'filters' => ['pipeline' => ['$param' => 'pipeline'], 'open' => true],
					'rollUp'  => ['key' => 'code', 'filters' => ['pipeline' => ['$param' => 'pipeline']]],
				],
			],
		];
	}

	/**
	 * An optional parameter without a value leaves its filter out, in the section and the roll-up.
	 *
	 * @return void
	 */
	public function testAnOptionalParameterWithoutAValueLeavesItsFilterOut(): void {
		$bound = (new ReportParameters())->bind(template: $this->pipelineTemplate(), values: []);

		$this->assertSame(expected: ['open' => true], actual: $bound['sections'][0]['filters']);
		$this->assertSame(expected: [], actual: $bound['sections'][0]['rollUp']['filters']);
	}

	/**
	 * An optional parameter with a value filters on it.
	 *
	 * @return void
	 */
	public function testAnOptionalParameterWithAValueFiltersOnIt(): void {
		$bound = (new ReportParameters())->bind(template: $this->pipelineTemplate(), values: ['pipeline' => 'sales']);

		$this->assertSame(expected: ['pipeline' => 'sales', 'open' => true], actual: $bound['sections'][0]['filters']);
		$this->assertSame(expected: ['pipeline' => 'sales'], actual: $bound['sections'][0]['rollUp']['filters']);
	}

	/**
	 * A required parameter without a value is refused as before.
	 *
	 * @return void
	 */
	public function testARequiredParameterWithoutAValueIsStillRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Parameter `pipeline` is required');

		(new ReportParameters())->bind(template: $this->pipelineTemplate(required: true), values: []);
	}
}
