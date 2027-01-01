<?php

/**
 * Unit tests for the `purpose` grouping of an audit trail report section: the processing purpose report.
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
 * @spec openspec/changes/report-processing-purpose-template/specs/rapportage-bi-export/spec.md#requirement-the-processing-purpose-report-is-a-report-template
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The processing purpose report counts the entries per purpose, the unattributed ones under `null`.
 */
#[CoversClass(ReportAuditTrailCounts::class)]
#[UsesClass(ReportAuditTrailReader::class)]
#[UsesClass(ReportAuditTrailScope::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ReportSectionRun::class)]
#[UsesClass(ReportSectionSource::class)]
class ReportAuditTrailPurposeTest extends TestCase {

	/**
	 * A fixture of entries and the figures the retired purpose report code (`countByPurpose`) gave for it.
	 */
	private const FIXTURE = [
		['created' => '2026-01-05T10:00:00+00:00', 'resultSummary' => ['purpose' => 'brp']],
		['created' => '2026-01-06T10:00:00+00:00', 'resultSummary' => ['purpose' => 'brp']],
		['created' => '2026-01-07T10:00:00+00:00', 'resultSummary' => ['purpose' => 'hr', 'token' => 't']],
		['created' => '2026-02-01T10:00:00+00:00', 'resultSummary' => ['rule' => 'x']],
		['created' => '2026-02-02T10:00:00+00:00', 'resultSummary' => null],
		['created' => '2026-02-03T10:00:00+00:00', 'resultSummary' => ['purpose' => '']],
		['created' => '2026-03-03T10:00:00+00:00', 'purpose' => 'hr'],
	];

	private function counts(): ReportAuditTrailCounts {
		$trail = new class (self::FIXTURE) implements ReadableAuditTrailInterface {
			public function __construct(private readonly array $entries) {
			}

			public function readable(string $userId, array $filters): iterable {
				yield from $this->entries;
			}
		};
		$identity = $this->createMock(IUser::class);
		$identity->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($identity);

		return new ReportAuditTrailCounts(
			new ReportAuditTrailReader($trail, $session),
			new ReportAuditTrailScope($this->createMock(SchemaLookupInterface::class))
		);
	}

	private function groupsOf(array $section, string $from = '2026-01-01', string $to = '2026-03-31'): array {
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail']], section: []);

		return $this->counts()->data(new ReportSectionRun($source, $section, new ReportPeriod($from, $to)))['groups'];
	}

	public function testEntriesAreCountedPerPurposeAndTheUnattributedUnderNull(): void {
		$groups = $this->groupsOf(['type' => 'grouped', 'groupBy' => 'purpose']);

		$this->assertSame(
			[['key' => 'null', 'value' => 3], ['key' => 'brp', 'value' => 2], ['key' => 'hr', 'value' => 2]],
			$groups
		);
	}

	public function testTheTotalOfThePurposeGroupsIsEveryEntryOfThePeriod(): void {
		$groups = $this->groupsOf(['type' => 'grouped', 'groupBy' => 'purpose']);
		$total  = $this->groupsOf(['type' => 'total', 'title' => 'Entries']);

		$this->assertSame($total[0]['value'], array_sum(array_column($groups, 'value')));
	}

	/**
	 * The template OpenRegister ships, read from its register file.
	 *
	 * @return array<string, mixed> The processing-purpose-report object.
	 */
	private function shippedTemplate(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../../../lib/Settings/report_templates_register.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);
		foreach ($register['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === 'processing-purpose-report') {
				return $object;
			}
		}

		$this->fail('report_templates_register.json does not ship processing-purpose-report');
	}

	public function testTheShippedTemplateCountsTheTrailPerPurposeForAdminsOnly(): void {
		$template = $this->shippedTemplate();

		$this->assertSame('auditTrail', $template['dataSource']['type']);
		$this->assertSame(['admin'], $template['audience']['groups']);

		$figures = [];
		foreach ($template['sections'] as $section) {
			$run = new ReportSectionRun(
				new ReportSectionSource(template: $template, section: $section),
				$section,
				new ReportPeriod('2026-01-01', '2026-03-31')
			);
			$figures[$section['key']] = $this->counts()->data($run)['groups'];
		}

		$this->assertSame(
			[
				'entries-per-purpose' => [['key' => 'null', 'value' => 3], ['key' => 'brp', 'value' => 2], ['key' => 'hr', 'value' => 2]],
				'total'               => [['key' => 'All entries', 'value' => 7]],
			],
			$figures
		);
	}
}//end class
