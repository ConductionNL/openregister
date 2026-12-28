<?php

/**
 * Parity test: the old AuditReport against the engine template `audit` on one fixture.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-report-engine-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailPageQueryInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNamesByUuidInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailEntries;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Audit\AuditReport;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Both sides read the same entries: the old report as entities, the engine as the
 * readable list serialises them (without the address, session and request it withholds).
 *
 * @covers \OCA\OpenRegister\Service\Audit\AuditReport
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailEntries
 */
class AuditReportEngineParityTest extends TestCase {

	private const NAMES = ['o-1' => 'Melding 1', 'o-2' => 'Melding 2', 'o-3' => 'Melding 3'];

	/**
	 * The fixture: twelve objects so the top ten is a real cut, ties on count and on moment.
	 *
	 * @return array<int, AuditTrail>
	 */
	private static function fixture(): array {
		$rows = [
			[1, '2026-01-05 10:00:00', 'create', 'o-1', 'ann', ['title' => 1]],
			[2, '2026-01-05 10:00:00', 'update', 'o-1', 'ann', ['title' => 1, 'status' => 1]],
			[3, '2026-01-20 08:30:00', 'update', 'o-2', 'bob', ['status' => 1]],
			[4, '2026-02-02 09:00:00', 'create', 'o-2', 'bob', null],
			[5, '2026-02-03 09:00:00', 'delete', 'o-3', 'ann', []],
			[6, '2026-03-31 23:00:00', 'update', 'o-1', 'bob', ['title' => 1]],
		];
		for ($i = 4; $i <= 12; $i++) {
			$rows[] = [(10 + $i), sprintf('2026-03-%02d 12:00:00', $i), 'read', sprintf('o-%d', $i), 'cas', null];
		}

		$entries = [];
		foreach ($rows as [$id, $created, $action, $object, $user, $changed]) {
			$entry = new AuditTrail();
			$entry->setId($id);
			$entry->setCreated(new DateTime($created));
			$entry->setAction($action);
			$entry->setObjectUuid($object);
			$entry->setUser($user);
			$entry->setIpAddress('10.0.0.'.$id);
			$entry->setChanged($changed);
			$entries[] = $entry;
		}

		return $entries;
	}

	private function names(): ObjectNamesByUuidInterface {
		$names = $this->createMock(ObjectNamesByUuidInterface::class);
		$names->method('namesByUuid')->willReturnCallback(
			static fn (array $uuids): array => array_combine($uuids, array_map(static fn (string $uuid): string => (self::NAMES[$uuid] ?? ''), $uuids))
		);

		return $names;
	}

	/**
	 * The old report over the fixture, as an administrator gets it.
	 *
	 * @return array<string, mixed>
	 */
	private function old(): array {
		$trail = $this->createMock(AuditTrailPageQueryInterface::class);
		$trail->method('collect')->willReturn(['results' => array_reverse(self::fixture()), 'truncated' => false]);

		$report = new AuditReport($trail, $this->createMock(ObjectOperationsInterface::class), $this->names());

		return $report->build(null, null, '2026-01-01', '2026-03-31');
	}

	/**
	 * The shipped template `audit`, read from the register configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		$register = json_decode((string)file_get_contents(__DIR__.'/../../../../lib/Settings/report_templates_register.json'), true);
		foreach ($register['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === 'audit') {
				// Rendered without the optional `user` parameter: no actor filter, as the old report without userId.
				return (new ReportParameters())->bind(template: $object, values: []);
			}
		}

		self::fail('The register configuration ships no template `audit`');
	}

	/**
	 * Every section of the template, rendered through the engine over the fixture.
	 *
	 * @return array<string, array<string, mixed>> Section data by key.
	 */
	private function engine(): array {
		$readable = new class(self::fixture()) implements ReadableAuditTrailInterface {
			/**
			 * @param array<int, AuditTrail> $entries The entries.
			 */
			public function __construct(private readonly array $entries) {
			}

			public function readable(string $userId, array $filters): iterable {
				foreach (array_reverse($this->entries) as $entry) {
					$row = $entry->jsonSerialize();
					unset($row['ipAddress'], $row['session'], $row['request']);
					yield $row;
				}
			}
		};
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$counts = new ReportAuditTrailCounts(
			$readable,
			new ReportAuditTrailScope($this->createMock(SchemaLookupInterface::class)),
			$session,
			new ReportAuditTrailEntries($this->names())
		);

		$template = self::template();
		$data = [];
		foreach ($template['sections'] as $section) {
			$source = new ReportSectionSource(template: $template, section: $section);
			$run    = new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31'));
			$data[$section['key']] = $counts->data($run);
		}

		return $data;
	}

	public function testWithoutTheUserParameterTheTrailIsNotNarrowedToAnActor(): void {
		$this->assertSame([], self::template()['dataSource']['filters']);
	}

	public function testTheTotalEqualsTheOldReport(): void {
		$this->assertSame($this->old()['summary']['total'], $this->engine()['entries']['groups'][0]['value']);
	}

	public function testTheCountPerActionEqualsTheOldReportInTheSameOrder(): void {
		$engine = array_column($this->engine()['actions']['groups'], 'value', 'key');

		$this->assertSame($this->old()['summary']['actions'], $engine);
	}

	public function testTheMostActiveObjectsAreTheOldTopTenInTheSameOrder(): void {
		$old = array_map(
			static fn (array $object): array => ['key' => $object['objectUuid'], 'value' => $object['count']],
			$this->old()['summary']['mostActiveObjects']
		);

		$this->assertCount(10, $old);
		$this->assertSame($old, $this->engine()['objects']['groups']);
	}

	public function testEveryEntryRowEqualsTheOldRowExceptTheWithheldAddress(): void {
		$old = array_map(
			static fn (array $row): array => [$row['timestamp'], $row['action'], $row['objectUuid'], $row['objectName'], $row['userId'], $row['changes']],
			$this->old()['entries']
		);
		$table = $this->engine()['log']['table'];

		$this->assertSame(['created', 'action', 'objectUuid', 'objectName', 'user', 'changed'], $table['columns']);
		$this->assertSame($old, $table['rows']);
	}
}
