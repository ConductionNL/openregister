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
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A trail that holds entries per object and hands a user only the entries of the objects that user may read.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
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

	private function counts(string $user = 'auditor', array $readable = ['auditor' => ['a', 'b', 'c'], 'clerk' => ['a']]): ReportAuditTrailCounts {
		$this->trail = new FakeReadableAuditTrail(self::ENTRIES, $readable);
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

		return new ReportAuditTrailCounts(new ReportAuditTrailReader($this->trail, $session), new ReportAuditTrailScope($lookup));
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

	public function testAGroupedSectionIsOrderedAndCutAsItAsks(): void {
		$section = ['type' => 'grouped', 'groupBy' => 'action', 'orderBy' => 'key', 'direction' => 'asc', 'limit' => 2, 'other' => 'Rest'];
		$data = $this->counts()->data(new ReportSectionRun(self::source(), $section, self::quarter()));

		$this->assertSame(
			[['key' => 'create', 'value' => 2], ['key' => 'delete', 'value' => 1], ['key' => 'Rest', 'value' => 3, 'other' => true]],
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

	public function testAnEntriesSectionListsTheReadableEntriesNewestFirst(): void {
		$section = ['type' => 'entries', 'columns' => ['created', 'action', 'user']];

		$all = $this->counts()->data(new ReportSectionRun(self::source(), $section, self::quarter()));
		$this->assertSame(['created', 'action', 'user'], $all['table']['columns']);
		$this->assertSame(['2026-03-31T23:00:00+00:00', 'update', 'ann'], $all['table']['rows'][0]);
		$this->assertSame(['2026-01-05T10:00:00+00:00', 'create', 'ann'], $all['table']['rows'][5]);

		$clerk = $this->counts(user: 'clerk')->data(new ReportSectionRun(self::source(), $section, self::quarter()));
		$this->assertSame([['2026-01-20T10:00:00+00:00', 'update', 'ann'], ['2026-01-05T10:00:00+00:00', 'create', 'ann']], $clerk['table']['rows']);
		$this->assertSame('clerk', $this->trail->asked['user']);
	}

	public function testAnEntriesColumnTheTrailDoesNotCarryIsRefusedBeforeTheTrailIsRead(): void {
		$counts = $this->counts();

		try {
			$counts->data(new ReportSectionRun(self::source(), ['type' => 'entries', 'columns' => ['action', 'ipAddress']], self::quarter()));
			$this->fail('An ipAddress column must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('ipAddress', $e->getMessage());
		}

		$this->assertSame([], $this->trail->asked);
	}

	public function testAGroupedSectionWithALimitKeepsItsLargestGroups(): void {
		$data = $this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'action', 'limit' => 2], self::quarter()));

		$this->assertSame([['key' => 'update', 'value' => 3], ['key' => 'create', 'value' => 2]], $data['groups']);
	}

	public function testALimitOnATieKeepsTheFirstKeyAndAMalformedLimitIsRefused(): void {
		$data = $this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'user', 'limit' => 1], self::quarter()));
		$this->assertSame([['key' => 'ann', 'value' => 3]], $data['groups']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('limit');
		$this->counts()->data(new ReportSectionRun(self::source(), ['type' => 'grouped', 'groupBy' => 'action', 'limit' => 0], self::quarter()));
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
		$counts = new ReportAuditTrailCounts(new ReportAuditTrailReader(new FakeReadableAuditTrail([], []), $session), new ReportAuditTrailScope($lookup));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Register "zaken" not found.');
		$counts->data(new ReportSectionRun(self::source(), ['type' => 'total'], self::quarter()));
	}

	public function testNobodySignedInIsRefusedBeforeTheTrailIsRead(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$trail = new FakeReadableAuditTrail(self::ENTRIES, []);
		$scope  = new ReportAuditTrailScope($this->createMock(SchemaLookupInterface::class));
		$counts = new ReportAuditTrailCounts(new ReportAuditTrailReader($trail, $session), $scope);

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
		$scope  = new ReportAuditTrailScope($this->createMock(SchemaLookupInterface::class));
		$counts = new ReportAuditTrailCounts(new ReportAuditTrailReader($trail, $session), $scope);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('narrow the period');
		$counts->data(new ReportSectionRun(self::source([]), ['type' => 'total'], self::quarter()));
	}

	private function signedIn(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ann');
		return $user;
	}
}
