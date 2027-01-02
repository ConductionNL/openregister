<?php

/**
 * SchemaChangelogRecorder unit tests: what a recorded change writes, how a breaking change is acknowledged or
 * warned about, and that a failed write is logged rather than thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaChangelogRecorder;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(SchemaChangelogRecorder::class)]
#[UsesClass(SchemaChangeRecord::class)]
#[UsesClass(SchemaChangeSet::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaChangelog::class)]
final class SchemaChangelogRecorderTest extends TestCase {

	/**
	 * A session signed in as the given user, or signed out for null.
	 *
	 * @param string|null $uid The user id.
	 *
	 * @return IUserSession
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * A change record of the given classification.
	 *
	 * @param string $classification The classification.
	 * @param bool   $acknowledged   Whether the caller acknowledged it.
	 *
	 * @return SchemaChangeRecord
	 */
	private static function record(string $classification, bool $acknowledged): SchemaChangeRecord {
		return new SchemaChangeRecord(new SchemaChangeSet([['path' => 'name']], $classification, 'major'), $acknowledged, '2.0.0', 'import');
	}//end record()

	public function testANonBreakingChangeIsWrittenWithTheSignedInActor(): void {
		$written = null;
		$mapper = $this->createMock(SchemaChangelogMapperInterface::class);
		$mapper->method('createFromArray')->willReturnCallback(static function (array $data) use (&$written): SchemaChangelog {
			$written = $data;
			return new SchemaChangelog();
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$saved = (new SchemaChangelogRecorder($mapper, $this->session('alice'), $logger))->record(5, self::record('additive', false));

		self::assertInstanceOf(SchemaChangelog::class, $saved);
		self::assertSame(
			['schemaId' => 5, 'version' => '2.0.0', 'classification' => 'additive', 'changes' => [['path' => 'name']], 'actor' => 'alice'],
			$written
		);
	}//end testANonBreakingChangeIsWrittenWithTheSignedInActor()

	public function testAnAcknowledgedBreakingChangeRecordsWhoAcknowledgedIt(): void {
		$written = null;
		$mapper = $this->createMock(SchemaChangelogMapperInterface::class);
		$mapper->method('createFromArray')->willReturnCallback(static function (array $data) use (&$written): SchemaChangelog {
			$written = $data;
			return new SchemaChangelog();
		});

		(new SchemaChangelogRecorder($mapper, $this->session(null), $this->createMock(LoggerInterface::class)))
			->record(5, self::record(SchemaChangeSet::CLASS_BREAKING, true));

		self::assertSame('system', $written['actor']);
		self::assertSame('system', $written['acknowledgedBy']);
		self::assertInstanceOf(DateTime::class, $written['acknowledgedAt']);
	}//end testAnAcknowledgedBreakingChangeRecordsWhoAcknowledgedIt()

	public function testAnUnacknowledgedBreakingChangeIsWrittenAndWarnedAbout(): void {
		$written = null;
		$mapper = $this->createMock(SchemaChangelogMapperInterface::class);
		$mapper->method('createFromArray')->willReturnCallback(static function (array $data) use (&$written): SchemaChangelog {
			$written = $data;
			return new SchemaChangelog();
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('unacknowledged breaking'),
			$this->callback(static fn (array $context): bool => $context['schema_id'] === 5 && $context['origin'] === 'import')
		);

		(new SchemaChangelogRecorder($mapper, $this->session('alice'), $logger))->record(5, self::record(SchemaChangeSet::CLASS_BREAKING, false));

		self::assertArrayNotHasKey('acknowledgedBy', $written);
	}//end testAnUnacknowledgedBreakingChangeIsWrittenAndWarnedAbout()

	public function testAFailedWriteIsLoggedAndReturnsNull(): void {
		$mapper = $this->createMock(SchemaChangelogMapperInterface::class);
		$mapper->method('createFromArray')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to record changelog'),
			['schema_id' => 5, 'error' => 'db down']
		);

		self::assertNull((new SchemaChangelogRecorder($mapper, $this->session('alice'), $logger))->record(5, self::record('additive', false)));
	}//end testAFailedWriteIsLoggedAndReturnsNull()

	public function testLatestBreakingSinceAsksTheMapper(): void {
		$since = new DateTime('2026-12-01');
		$entry = new SchemaChangelog();
		$mapper = $this->createMock(SchemaChangelogMapperInterface::class);
		$mapper->expects($this->once())->method('findLatestBreakingSince')->with(5, $since)->willReturn($entry);

		self::assertSame($entry, (new SchemaChangelogRecorder($mapper, $this->session(null), $this->createMock(LoggerInterface::class)))->latestBreakingSince(5, $since));
	}//end testLatestBreakingSinceAsksTheMapper()
}//end class
