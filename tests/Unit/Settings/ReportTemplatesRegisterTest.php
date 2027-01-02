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

use OCA\OpenRegister\Search\Service\Reporting\ReportClassifier;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Service\Hardening\ReportHardeningControls;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowList;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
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

	/**
	 * The section properties of the schema.
	 *
	 * @return array<string, mixed>
	 */
	private function sectionProperties(): array {
		return $this->schema()['properties']['sections']['items']['properties'];

	}//end sectionProperties()

	/**
	 * The section types the schema lists are types the engine renders, classify and rows included.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testAClassifyAndARowsSectionAreAdmitted(): void {
		$types = $this->sectionProperties()['type']['enum'];

		$this->assertContains('classify', $types);
		$this->assertContains('rows', $types);
		$this->assertSame([], array_values(array_diff($types, ReportTemplateGenerator::SECTION_TYPES)));

	}//end testAClassifyAndARowsSectionAreAdmitted()

	/**
	 * The schema lists every section type the engine renders, so a template with one saves and imports.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testEverySectionTypeTheEngineRendersIsAdmitted(): void {
		$types = $this->sectionProperties()['type']['enum'];

		$this->assertContains('histogram', $types);
		$this->assertSame([], array_values(array_diff(ReportTemplateGenerator::SECTION_TYPES, $types)));

	}//end testEverySectionTypeTheEngineRendersIsAdmitted()

	/**
	 * The keys of a classify section are described, in the shape the classifier reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testTheKeysOfAClassifySectionAreDescribed(): void {
		$properties = $this->sectionProperties();

		$this->assertSame('array', $properties['rules']['type']);
		$this->assertSame(['label', 'condition'], $properties['rules']['items']['required']);
		$this->assertSame('string', $properties['otherwise']['type']);

		$rule = ['label' => 'On time', 'condition' => 'publishedAt <= wooDeadline'];
		$section = ['type' => 'classify', 'groupBy' => 'wooCategory', 'otherwise' => 'Without deadline', 'rules' => [$rule]];
		$classifier = new ReportClassifier(section: $section);

		$this->assertSame(['On time', 'Without deadline'], $classifier->labels());

	}//end testTheKeysOfAClassifySectionAreDescribed()

	/**
	 * The keys of a rows section are described, with the limit the engine allows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testTheKeysOfARowsSectionAreDescribed(): void {
		$properties = $this->sectionProperties();

		$this->assertSame('array', $properties['columns']['type']);
		$this->assertSame(['asc', 'desc'], $properties['sort']['oneOf'][1]['properties']['direction']['enum']);
		$this->assertSame('integer', $properties['limit']['type']);
		$this->assertSame(1, $properties['limit']['minimum']);

		$section = ['type' => 'rows', 'columns' => ['title', ['field' => 'wooDeadline', 'title' => 'Deadline']], 'limit' => 50000];
		$section['sort'] = ['field' => 'wooDeadline', 'direction' => 'desc'];
		$list = new ReportRowList(section: $section);

		$this->assertSame(50000, $list->limit);

	}//end testTheKeysOfARowsSectionAreDescribed()

	/**
	 * A metric or grouped section may carry a condition, and the example the schema gives parses.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testAConditionOnASectionIsDescribed(): void {
		$condition = $this->sectionProperties()['condition'];

		$this->assertSame('string', $condition['type']);
		$this->assertStringContainsString('doneAt IS NULL AND deadline < TODAY', $condition['description']);
		$this->assertSame(['doneAt', 'deadline'], (new ReportCondition(condition: 'doneAt IS NULL AND deadline < TODAY'))->fields());

	}//end testAConditionOnASectionIsDescribed()

	/**
	 * The schema carries the version this change bumped it to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testTheSchemaVersionIsBumped(): void {
		$this->assertSame('1.6.0', $this->schema()['version']);

	}//end testTheSchemaVersionIsBumped()

	/**
	 * The seeded hardening-report template reads the controls and asks only for what that source answers.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function testTheHardeningReportTemplateIsSeededOverTheControls(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($register['x-openregister']['seedData']['objects']['report-templates'], null, 'slug');
		$this->assertArrayHasKey('hardening-report', $templates);

		$template = $templates['hardening-report'];
		$this->assertSame('hardeningControls', $template['dataSource']['type']);
		$this->assertContains('hardeningControls', ReportSectionSource::TYPES);
		$this->assertContains('hardeningControls', $this->schema()['properties']['dataSource']['properties']['type']['enum']);
		foreach ($template['sections'] as $section) {
			$this->assertContains($section['type'], ReportHardeningControls::SECTION_TYPES, $section['key']);
			$this->assertSame([], array_diff(array_keys($section['filters'] ?? []), ReportHardeningControls::FILTER_FIELDS), $section['key']);
		}

		$this->assertSame(['controls', 'failing', 'failingCount'], array_column($template['sections'], 'key'));
	}//end testTheHardeningReportTemplateIsSeededOverTheControls()

	/**
	 * The seeded connection-health-report template reads integriq's rows and its attention
	 * conditions pick the same connections and runs as the old ConnectionAttentionRules did.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md
	 */
	public function testTheConnectionHealthTemplateIsSeededWithTheAttentionRules(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($register['x-openregister']['seedData']['objects']['report-templates'], null, 'slug');
		$this->assertArrayHasKey('connection-health-report', $templates);

		$template = $templates['connection-health-report'];
		$this->assertSame(['register' => 'integriq', 'schema' => 'synchronization_run'], $template['dataSource']);
		$this->assertSame('startedAt', $template['dateField']);
		$sections = array_column($template['sections'], null, 'key');
		$this->assertSame(
			['attention-connections', 'attention-failed', 'attention-stopped', 'attention-stuck', 'runs-per-source', 'runs-succeeded', 'connections'],
			array_keys($sections)
		);
		$this->assertTrue($sections['attention-stopped']['compareWithPreviousPeriod']);
		$this->assertTrue($sections['attention-stopped']['missingFromPeriod']);

		$now = new \DateTimeImmutable('2026-12-29T12:00:00+00:00');
		$connection = new ReportCondition($sections['attention-connections']['condition']);
		$this->assertTrue($connection->matches(['status' => 'error'], $now));
		$this->assertTrue($connection->matches(['status' => 'limited'], $now));
		$this->assertTrue($connection->matches(['status' => 'simulated'], $now));
		$this->assertFalse($connection->matches(['status' => 'ok'], $now));
		$this->assertFalse($connection->matches(['status' => 'simulated', 'reportedOnly' => true], $now));

		$stuck = new ReportCondition($sections['attention-stuck']['condition']);
		$this->assertTrue($stuck->matches(['status' => 'running', 'startedAt' => '2026-12-29T05:00:00+00:00'], $now));
		$this->assertFalse($stuck->matches(['status' => 'running', 'startedAt' => '2026-12-29T07:00:00+00:00'], $now));
		$this->assertFalse($stuck->matches(['status' => 'succeeded', 'startedAt' => '2026-12-29T05:00:00+00:00'], $now));

		$failed = new ReportCondition($sections['attention-failed']['condition']);
		$this->assertTrue($failed->matches(['status' => 'failed'], $now));
		$this->assertFalse($failed->matches(['status' => 'succeeded'], $now));
	}//end testTheConnectionHealthTemplateIsSeededWithTheAttentionRules()

}//end class
