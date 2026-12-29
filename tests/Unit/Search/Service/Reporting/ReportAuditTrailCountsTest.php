<?php

/**
 * Unit tests for ReportAuditTrailCounts: a report section counted over the audit trail.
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
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A trail that holds entries per object and hands a user only the entries of the objects that user may read.
 */
final class FakeReadableAuditTrail implements ReadableAuditTrailInterface {
	/**
	 * The filters and user of the last walk.
	 *
	 * @var array<string, mixed>
	 */
	public array $asked = [];

	/**
	 * @param array<int, array<string, mixed>> $entries  Every stored entry.
	 * @param array<string, array<int, string>> $readable The objects each user may read.
	 */
	public function __construct(private readonly array $entries, private readonly array $readable) {
	}

	public function readable(string $userId, array $filters): iterable {
		$this->asked = ['user' => $userId, 'filters' => $filters];
		foreach ($this->entries as $entry) {
			if (in_array($entry['object'], ($this->readable[$userId] ?? []), true) === true) {
				yield $entry;
			}
		}
	}
}

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts
 */
class ReportAuditTrailCountsTest extends TestCase {

	private const ENTRIES = [
		['object' => 'a', 'action' => 'create', 'user' => 'ann', 'created' => '2026-01-05T10:00:00+00:00'],
		['object' => 'a', 'action' => 'update', 'user' => 'ann', 'created' => '2026-01-20T10:00:00+00:00'],
		['object' => 'b', 'action' => 'create', 'user' => 'bob', 'created' => '2026-02-02T10:00:00+00:00'],
		['object' => 'b', 'action' => 'update', 'user' => 'bob', 'created' => '2026-02-03T10:00:00+00:00'],
		['object' => 'b', 'action' => 'update', 'user' => 'ann', 'created' => '2026-03-31T23:00:00+00:00'],
		['object' => 'c', 'action' => 'delete', 'user' => 'bob', 'created' => '2026-03-01T10:00:00+00:00'],
	];

	private FakeReadableAuditTrail $trail;

	private function counts(string $user = 'auditor', array $readable = ['auditor' => ['a', 'b', 'c'], 'clerk' => ['a']], array $entries = self::ENTRIES): ReportAuditTrailCounts {
		$this->trail = new FakeReadableAuditTrail($entries, $readable);
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(12);
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveRegister')->willReturn($register);
		$lookup->method('resolveSchemaWithin')->willReturn($schema);
		$lookup->method('resolveSchema')->willReturn($schema);
		$lookup->method('resolvePair')->willReturn(['register' => $register, 'schema' => $schema]);
		$identity = $this->createMock(IUser::class);
		$identity->method('getUID')->willReturn($user);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($identity);

		return new ReportAuditTrailCounts($this->trail, new ReportAuditTrailScope($lookup), $session);
	}

	private static function source(array $dataSource = ['register' => 'zaken', 'schema' => 'meldingen']): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail'] + $dataSource], section: []);
	}

	private static function quarter(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-03-31');
	}

	public function testGroupedByActionTheCountsEqualTheEntriesInTheTrail(): void {
		$data = $this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'action'], self::quarter()));

		$this->assertSame(
			[['key' => 'update', 'value' => 3], ['key' => 'create', 'value' => 2], ['key' => 'delete', 'value' => 1]],
			$data['groups']
		);
	}

	public function testASeriesByMonthCountsTheEntriesOfEachMonth(): void {
		$data = $this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'series', 'interval' => 'month'], self::quarter()));

		$this->assertSame(['2026-01', '2026-02', '2026-03'], array_column($data['groups'], 'key'));
		$this->assertSame([2, 2, 2], array_column($data['groups'], 'value'));
	}

	public function testATotalCountsEveryEntryUnderItsTitle(): void {
		$data = $this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'total', 'title' => 'Changes'], self::quarter()));

		$this->assertSame([['key' => 'Changes', 'value' => 6]], $data['groups']);
	}

	public function testEntriesOfObjectsTheUserMayNotReadAreNotCounted(): void {
		$data = $this->counts(user: 'clerk')->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'action'], self::quarter()));

		$this->assertSame('clerk', $this->trail->asked['user']);
		$this->assertSame([['key' => 'create', 'value' => 1], ['key' => 'update', 'value' => 1]], $data['groups']);
	}

	public function testTheWalkIsNarrowedToTheRegisterSchemaFiltersAndPeriod(): void {
		$source = self::source(['register' => 'zaken', 'schema' => 'meldingen', 'filters' => ['action' => 'update', 'user' => 'ann']]);
		$this->counts()->data(new ReportSectionRun($source, ['type' => 'total'], self::quarter()));

		$this->assertSame(
			[
				'action' => 'update',
				'user' => 'ann',
				'register' => 7,
				'schema' => 12,
				'created' => ['gte' => '2026-01-01 00:00:00', 'lt' => '2026-04-01 00:00:00'],
			],
			$this->trail->asked['filters']
		);
	}

	public function testWithoutRegisterTheSchemaIsLookedUpOnItsOwnAndWithNeitherTheWholeTrailIsRead(): void {
		$counts = $this->counts();
		$counts->data(new ReportSectionRun(self::source(['schema' => 'meldingen']), ['type' => 'total'], self::quarter()));
		$this->assertSame(12, $this->trail->asked['filters']['schema']);
		$this->assertArrayNotHasKey('register', $this->trail->asked['filters']);

		$counts->data(new ReportSectionRun(self::source([]), ['type' => 'total'], self::quarter()));
		$this->assertSame(['created'], array_keys($this->trail->asked['filters']));
	}

	public function testListedRowsStayWithZeroAndUnknownGroupFieldsAreRefused(): void {
		$data = $this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'action', 'rows' => ['restore']], self::quarter()));
		$this->assertSame(['key' => 'restore', 'value' => 0], $data['groups'][0]);

		$this->expectException(InvalidArgumentException::class);
		$this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'changed'], self::quarter()));
	}

	public function testAMetricSectionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'metric', 'expression' => 'COUNT()'], self::quarter()));
	}

	public function testAFilterOnAFieldTheTrailCannotFilterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('ipAddress');
		$this->counts()->data(new ReportSectionRun(self::source(['filters' => ['ipAddress' => '10.0.0.1']]), ['type' => 'total'], self::quarter()));
	}

	public function testAnUnknownRegisterIsNotFound(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolvePair')->willThrowException(new \Exception('Register "zaken" not found.'));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->signedIn());
		$counts = new ReportAuditTrailCounts(new FakeReadableAuditTrail([], []), new ReportAuditTrailScope($lookup), $session);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Register "zaken" not found.');
		$counts->data(new ReportSectionRun(self::source(), ['type' => 'total'], self::quarter()));
	}

	public function testNobodySignedInIsRefusedBeforeTheTrailIsRead(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$trail = new FakeReadableAuditTrail(self::ENTRIES, []);
		$counts = new ReportAuditTrailCounts($trail, new ReportAuditTrailScope($this->createMock(SchemaLookupInterface::class)), $session);

		try {
			$counts->data(new ReportSectionRun(self::source([]), ['type' => 'total'], self::quarter()));
			$this->fail('An anonymous render must be refused.');
		} catch (NotAuthorizedException) {
			$this->assertSame([], $trail->asked);
		}
	}

	public function testATrailTooLongToCountIsABadRequestNotAServerError(): void {
		$trail = $this->createMock(ReadableAuditTrailInterface::class);
		$trail->method('readable')->willThrowException(new \LengthException('narrow the period'));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->signedIn());
		$counts = new ReportAuditTrailCounts($trail, new ReportAuditTrailScope($this->createMock(SchemaLookupInterface::class)), $session);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('narrow the period');
		$counts->data(new ReportSectionRun(self::source([]), ['type' => 'total'], self::quarter()));
	}

	private function signedIn(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ann');
		return $user;
	}

	/**
	 * Run entries that record their agent, status, duration, dry-run flag and token usage.
	 */
	private const RUNS = [
		['object' => 'a', 'action' => 'run', 'user' => 'ann', 'created' => '2026-01-05T10:00:00+00:00', 'changed' => ['agentId' => 'ag-1', 'status' => 'ok', 'durationMs' => 1200, 'usage' => ['promptTokens' => 10]]],
		['object' => 'a', 'action' => 'run', 'user' => 'ann', 'created' => '2026-01-06T10:00:00+00:00', 'changed' => ['agentId' => 'ag-1', 'status' => 'error', 'durationMs' => 300]],
		['object' => 'b', 'action' => 'agent-run', 'user' => 'bob', 'created' => '2026-02-02T10:00:00+00:00', 'changed' => ['agentId' => 'ag-2', 'status' => 'ok', 'dryRun' => false]],
		['object' => 'b', 'action' => 'agent-run', 'user' => 'bob', 'created' => '2026-02-03T10:00:00+00:00', 'changed' => ['agentId' => 'ag-2', 'status' => 'ok', 'dryRun' => true]],
		['object' => 'c', 'action' => 'update', 'user' => 'bob', 'created' => '2026-03-01T10:00:00+00:00', 'changed' => ['title' => 'x']],
	];

	public function testARecordedFieldFilterLeavesOutTheEntriesThatDoNotMeetIt(): void {
		$source = self::source(['filters' => ['changed.dryRun' => ['ne' => true], 'changed.status' => ['ok', 'error']]]);
		$data = $this->counts(entries: self::RUNS)->data(new ReportSectionRun($source, ['type' => 'total', 'title' => 'Runs'], self::quarter()));

		$this->assertSame([['key' => 'Runs', 'value' => 3]], $data['groups']);
		$this->assertArrayNotHasKey('changed.dryRun', $this->trail->asked['filters']);
		$this->assertArrayNotHasKey('changed.status', $this->trail->asked['filters']);
	}

	public function testAColumnFilterStillGoesToTheTrailBesideARecordedOne(): void {
		$source = self::source(['filters' => ['action' => 'run', 'changed.status' => 'ok']]);
		$data = $this->counts(entries: self::RUNS)->data(new ReportSectionRun($source, ['type' => 'total'], self::quarter()));

		$this->assertSame('run', $this->trail->asked['filters']['action']);
		// The fake trail does not filter on columns, so only the recorded filter narrowed this count.
		$this->assertSame(3, $data['groups'][0]['value']);
	}

	public function testASectionGroupsByARecordedField(): void {
		$runs = $this->counts(entries: self::RUNS);
		$byStatus = $runs->data(new ReportSectionRun(self::source(['filters' => ['changed.dryRun' => ['ne' => true]]]), ['type' => 'grouped', 'groupBy' => 'changed.status'], self::quarter()));
		$this->assertSame([['key' => 'ok', 'value' => 2], ['key' => '', 'value' => 1], ['key' => 'error', 'value' => 1]], $byStatus['groups']);

		$byAgent = $runs->data(new ReportSectionRun(self::source(['filters' => ['changed.agentId' => ['ag-1', 'ag-2']]]), ['type' => 'grouped', 'groupBy' => 'changed.agentId'], self::quarter()));
		$this->assertSame([['key' => 'ag-1', 'value' => 2], ['key' => 'ag-2', 'value' => 2]], $byAgent['groups']);
	}

	public function testATotalSumsARecordedNumberAndLeavesOutEntriesWithoutIt(): void {
		$runs = $this->counts(entries: self::RUNS);
		$source = self::source(['filters' => ['changed.dryRun' => ['ne' => true]]]);

		$sum = $runs->data(new ReportSectionRun($source, ['type' => 'total', 'title' => 'Prompt tokens', 'metric' => 'sum', 'field' => 'changed.usage.promptTokens'], self::quarter()));
		$this->assertSame([['key' => 'Prompt tokens', 'value' => 10.0]], $sum['groups']);

		$mean = $runs->data(new ReportSectionRun($source, ['type' => 'total', 'metric' => 'avg', 'field' => 'changed.durationMs'], self::quarter()));
		$this->assertSame(750.0, $mean['groups'][0]['value']);

		$median = $runs->data(new ReportSectionRun($source, ['type' => 'total', 'metric' => 'MEDIAN', 'field' => 'changed.durationMs'], self::quarter()));
		$this->assertSame(750.0, $median['groups'][0]['value']);

		$p95 = $runs->data(new ReportSectionRun($source, ['type' => 'total', 'metric' => 'p95', 'field' => 'changed.durationMs'], self::quarter()));
		$this->assertEqualsWithDelta(1155.0, $p95['groups'][0]['value'], 0.0001);
	}

	public function testAGroupedMetricGivesAFigurePerGroupAndNullWhereNoEntryRecordedTheNumber(): void {
		$source = self::source(['filters' => ['changed.agentId' => ['ag-1', 'ag-2']]]);
		$data = $this->counts(entries: self::RUNS)->data(new ReportSectionRun($source, ['type' => 'grouped', 'groupBy' => 'changed.agentId', 'metric' => 'avg', 'field' => 'changed.durationMs'], self::quarter()));

		$this->assertSame([['key' => 'ag-1', 'value' => 750.0], ['key' => 'ag-2', 'value' => null]], $data['groups']);
	}

	public function testAMetricWithoutARecordedFieldOrOnASeriesIsRefused(): void {
		$runs = $this->counts(entries: self::RUNS);
		try {
			$runs->data(new ReportSectionRun(self::source(), ['type' => 'total', 'metric' => 'sum', 'field' => 'object'], self::quarter()));
			$this->fail('A metric over a column must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('changed.<path>', $e->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$runs->data(new ReportSectionRun(self::source(), ['type' => 'series', 'interval' => 'month', 'metric' => 'sum', 'field' => 'changed.durationMs'], self::quarter()));
	}

}
