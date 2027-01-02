<?php

/**
 * Unit tests for ReportSectionSource: where a report section counts, and under which filter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
class ReportSectionSourceTest extends TestCase {

	public function testASectionInheritsTheTemplatesSourceAndFiltersAndAddsItsOwn(): void {
		$source = new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'filters' => ['status' => 'open']], 'dateField' => 'ontvangen'],
			section: ['filters' => ['type' => 'klacht']]
		);

		$this->assertSame(['zaken', 'meldingen', 'ontvangen'], [$source->register, $source->schema, $source->dateField]);
		$this->assertSame(['status' => 'open', 'type' => 'klacht'], $source->filter);
	}

	public function testAnEmptySectionDateFieldFallsBackToTheTemplateLikeTheValidator(): void {
		$template = ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen'], 'dateField' => 'none'];
		$section  = ['dateField' => ''];

		$source = new ReportSectionSource(template: $template, section: $section);

		$this->assertSame('none', $source->dateField);
		$this->assertTrue(\OCA\OpenRegister\Search\Service\Reporting\ReportDateWindow::hasNoWindow(template: $template, section: $section));
	}

	public function testASectionNamingItsOwnSchemaDropsTheTemplatesFilters(): void {
		$source = new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'filters' => ['status' => 'open']]],
			section: ['schema' => 'klachten']
		);

		$this->assertSame(['zaken', 'klachten'], [$source->register, $source->schema]);
		$this->assertSame([], $source->filter);
	}

	public function testADataSourceOrFiltersThatAreNotMapsCountAsNone(): void {
		$source = new ReportSectionSource(
			template: ['dataSource' => 'zaken/meldingen'],
			section: ['register' => 'zaken', 'schema' => 'meldingen', 'filters' => 'status=open']
		);

		$this->assertSame([], $source->filter);
		$this->assertSame('_created', $source->dateField);

		$this->expectException(InvalidArgumentException::class);
		new ReportSectionSource(template: ['dataSource' => 'zaken/meldingen'], section: []);
	}

	/**
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function testAnAuditTrailSourceNeedsNoRegisterOrSchemaAndObjectsIsTheDefault(): void {
		$trail = new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail', 'filters' => ['action' => 'delete']]], section: []);
		$this->assertSame(['auditTrail', '', '', ['action' => 'delete']], [$trail->type, $trail->register, $trail->schema, $trail->filter]);

		$objects = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []);
		$this->assertSame('objects', $objects->type);
	}

	/**
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function testAnUnknownDataSourceTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('dataSource.type');
		new ReportSectionSource(template: ['dataSource' => ['type' => 'logins', 'register' => 'zaken', 'schema' => 'meldingen']], section: []);
	}
	public function testAnInstanceWideSectionNamesNoRegisterOrSchema(): void {
		$fromTemplate = new ReportSectionSource(template: ['dataSource' => ['scope' => 'instance']], section: []);
		$fromSection = new ReportSectionSource(template: [], section: ['scope' => 'instance']);

		$this->assertTrue($fromTemplate->instance);
		$this->assertTrue($fromSection->instance);
		$this->assertSame(['', ''], [$fromTemplate->register, $fromTemplate->schema]);
		$this->assertFalse((new ReportSectionSource(template: ['dataSource' => ['register' => 'r', 'schema' => 's']], section: []))->instance);
	}

	public function testASectionWithoutAScopeIsStillRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A report section MUST have a register and a schema, its own or the template\'s `dataSource`.');
		new ReportSectionSource(template: ['dataSource' => []], section: []);
	}

	public function testAnInstanceWideSectionThatAlsoNamesASchemaIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`scope: instance` MUST count `objects` and name no register or schema');
		new ReportSectionSource(template: ['dataSource' => ['scope' => 'instance']], section: ['schema' => 'case']);
	}

	public function testAnUnknownScopeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`scope` MUST be `instance`');
		new ReportSectionSource(template: ['dataSource' => ['register' => 'r', 'schema' => 's', 'scope' => 'register']], section: []);
	}
}
