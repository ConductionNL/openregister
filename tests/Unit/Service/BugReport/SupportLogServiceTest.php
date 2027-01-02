<?php

/**
 * Tests for SupportLogService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BugReport
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BugReport;

use OCA\OpenRegister\Service\BugReport\LogMessageRedactor;
use OCA\OpenRegister\Service\BugReport\LogQuery;
use OCA\OpenRegister\Service\BugReport\NextcloudLogReader;
use OCA\OpenRegister\Service\BugReport\RedactionTerms;
use OCA\OpenRegister\Service\BugReport\ServerTermSource;
use OCA\OpenRegister\Service\BugReport\SupportLogService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SupportLogService::class)]
#[UsesClass(LogMessageRedactor::class)]
#[UsesClass(LogQuery::class)]
#[UsesClass(RedactionTerms::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\BugReport\ServerTermSource::class)]
final class SupportLogServiceTest extends TestCase {

	private const NOW = 1767225600;

	/**
	 * @var NextcloudLogReader&MockObject
	 */
	private NextcloudLogReader $reader;

	/**
	 * Build the reader double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reader = $this->createMock(type: NextcloudLogReader::class);
	}//end setUp()

	/**
	 * The service over the given entries, with alice and bob as known users.
	 *
	 * @param list<array<string, mixed>> $entries The log entries, newest first
	 *
	 * @return SupportLogService The service
	 */
	private function service(array $entries): SupportLogService {
		$this->reader->method('newestEntries')->willReturn($entries);
		$users = $this->createMock(type: IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['alice', 'Alice Admin'], ['bob', 'Bob Builder']]);
		$config = $this->createMock(type: IConfig::class);
		$config->method('getSystemValueString')->willReturn('/srv/data');
		$clock = $this->createMock(type: ITimeFactory::class);
		$clock->method('getTime')->willReturn(self::NOW);

		return new SupportLogService(
			reader: $this->reader,
			redactor: new LogMessageRedactor(),
			terms: new ServerTermSource(userManager: $users, config: $config),
			timeFactory: $clock
		);
	}//end service()

	/**
	 * One log entry.
	 *
	 * @param string $reqId   The request id
	 * @param int    $ageSecs Seconds before NOW
	 * @param string $message The message
	 *
	 * @return array<string, mixed> The entry
	 */
	private static function entry(string $reqId, int $ageSecs, string $message): array {
		return [
			'reqId' => $reqId, 'level' => 3, 'time' => date(DATE_ATOM, self::NOW - $ageSecs), 'app' => 'openregister',
			'user' => 'bob', 'remoteAddr' => '10.0.0.1', 'url' => '/secret', 'message' => $message,
			'exception' => ['Trace' => [['args' => ['hunter2']]]],
		];
	}//end entry()

	/**
	 * Only the entries of the requested ids are returned, in the contract's shape.
	 *
	 * @return void
	 */
	public function testLinesFiltersByRequestIdAndReturnsOnlyTheContractFields(): void {
		$lines = $this->service(entries: [self::entry(reqId: 'aaa', ageSecs: 10, message: 'first'), self::entry(reqId: 'bbb', ageSecs: 20, message: 'second')])
			->lines(query: new LogQuery(requestIds: ['bbb'], minutes: null, limit: 50), requesterUid: 'alice');

		$this->assertSame(expected: [['time' => date(DATE_ATOM, self::NOW - 20), 'level' => 3, 'app' => 'openregister', 'message' => 'second', 'reqId' => 'bbb']], actual: $lines);
	}//end testLinesFiltersByRequestIdAndReturnsOnlyTheContractFields()

	/**
	 * The minutes window drops older and unreadable times; the limit caps the count.
	 *
	 * @return void
	 */
	public function testLinesAppliesTheTimeWindowAndTheLimit(): void {
		$old     = self::entry(reqId: 'ccc', ageSecs: 3600, message: 'old');
		$noTime  = array_merge(self::entry(reqId: 'ddd', ageSecs: 0, message: 'no time'), ['time' => 'garbage']);
		$entries = [self::entry(reqId: 'aaa', ageSecs: 30, message: 'new'), self::entry(reqId: 'bbb', ageSecs: 60, message: 'newer'), $noTime, $old];

		$lines = $this->service(entries: $entries)->lines(query: new LogQuery(requestIds: [], minutes: 5, limit: 1), requesterUid: 'alice');

		$this->assertSame(expected: ['new'], actual: array_column($lines, 'message'));
	}//end testLinesAppliesTheTimeWindowAndTheLimit()

	/**
	 * The requester and the entry user are redacted, and a long message is cut at 500.
	 *
	 * @return void
	 */
	public function testLinesRedactsUsersAndTruncatesTheMessage(): void {
		$message = 'alice (Alice Admin) saw Bob Builder at /srv/data/bob/x '.str_repeat('z ', 400);

		$lines = $this->service(entries: [self::entry(reqId: 'aaa', ageSecs: 1, message: $message)])
			->lines(query: new LogQuery(requestIds: [], minutes: 15, limit: 50), requesterUid: 'alice');

		$this->assertStringStartsWith(prefix: '[user] ([user]) saw [user] at [datadir] z', string: $lines[0]['message']);
		$this->assertSame(expected: 500, actual: mb_strlen($lines[0]['message']));
	}//end testLinesRedactsUsersAndTruncatesTheMessage()

	/**
	 * A structured (non-string) message is returned empty, never encoded.
	 *
	 * @return void
	 */
	public function testLinesDropsAStructuredMessage(): void {
		$entry = array_merge(self::entry(reqId: 'aaa', ageSecs: 1, message: ''), ['message' => ['password' => 'x']]);

		$lines = $this->service(entries: [$entry])->lines(query: new LogQuery(requestIds: ['aaa'], minutes: null, limit: 5), requesterUid: '');

		$this->assertSame(expected: '', actual: $lines[0]['message']);
	}//end testLinesDropsAStructuredMessage()
}//end class
