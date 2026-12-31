<?php

/**
 * The zone the calendar repair step falls back to, the report the unique
 * uuid index step writes when a table holds duplicates, the archive listing's
 * stop bookkeeping, and judging a federated share as its creator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FederatedShareInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Repair\AddUniqueUuidIndex;
use OCA\OpenRegister\Repair\FillCalendarTimeZones;
use OCA\OpenRegister\Repair\Support\CalendarTimeZoneSources;
use OCA\OpenRegister\Service\Federation\ShareCreatorCheck;
use OCA\OpenRegister\Service\Federation\ShareGrantorInterface;
use OCA\OpenRegister\Service\File\ArchiveListing;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * FillCalendarTimeZones::instanceZone, AddUniqueUuidIndex::duplicateReport, ArchiveListing and ShareCreatorCheck::asCreator.
 */
#[CoversClass(\OCA\OpenRegister\Repair\FillCalendarTimeZones::class)]
#[CoversClass(\OCA\OpenRegister\Repair\AddUniqueUuidIndex::class)]
#[CoversClass(\OCA\OpenRegister\Command\MagicTableTarget::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\ArchiveListing::class)]
#[CoversClass(\OCA\OpenRegister\Service\Federation\ShareCreatorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\WorkingCalendarStore::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\CalendarTimeZoneSources::class)]
class RepairReportsAndListingTest extends TestCase {

	private function zones(string $configured, ?IOutput $output=null, ?LoggerInterface $logger=null): string {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('default_timezone', '')->willReturn($configured);
		$step = new FillCalendarTimeZones(
			new CalendarTimeZoneSources($this->createMock(ObjectOperationsInterface::class), $config),
			$logger ?? $this->createMock(LoggerInterface::class)
		);

		return $step->instanceZone($output ?? $this->createMock(IOutput::class));
	}//end zones()

	public function testAnIanaDefaultZoneIsTheInstanceZone(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->assertSame('Europe/Amsterdam', $this->zones(' Europe/Amsterdam ', $output));
	}//end testAnIanaDefaultZoneIsTheInstanceZone()

	public function testANonIanaDefaultZoneFallsBackToUtcAndWarnsWithTheValue(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains("default_timezone 'CET+1' is not an IANA zone name"));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringStartsWith('[FillCalendarTimeZones] '));

		$this->assertSame(FillCalendarTimeZones::FALLBACK, $this->zones('CET+1', $output, $logger));
	}//end testANonIanaDefaultZoneFallsBackToUtcAndWarnsWithTheValue()

	public function testNoDefaultZoneFallsBackToUtcAndSaysNoneIsSet(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			"The instance sets no default_timezone, so working calendars without a time zone get UTC; set each calendar's zone if that is not where it works."
		);

		$this->assertSame('UTC', $this->zones('', $output));
	}//end testNoDefaultZoneFallsBackToUtcAndSaysNoneIsSet()

	public function testTheDuplicateReportNamesTheTableAndEachUuidWithItsRows(): void {
		$register = new Register();
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setSlug('zaak');

		$this->assertSame(
			'zaken/zaak (or_zaken_zaak): no unique uuid index added, resolve these duplicate uuids first: u-1 (2 rows), u-2 (3 rows)',
			AddUniqueUuidIndex::duplicateReport(new MagicTableTarget($register, $schema, 'or_zaken_zaak'), ['u-1' => 2, 'u-2' => 3])
		);
	}//end testTheDuplicateReportNamesTheTableAndEachUuidWithItsRows()

	public function testANewListingIsCompleteAndEmpty(): void {
		$listing = new ArchiveListing();

		$this->assertTrue($listing->isComplete());
		$this->assertNull($listing->stoppedAt());
		$this->assertSame('', $listing->stoppedMember());
		$this->assertSame([], $listing->members());
	}//end testANewListingIsCompleteAndEmpty()

	public function testAStoppedListingKeepsWhereAndWhyAndItsMembers(): void {
		$listing = new ArchiveListing();
		$listing->add(['name' => 'a.txt', 'status' => ArchiveListing::LISTED]);
		$listing->add(['name' => 'b.txt', 'status' => ArchiveListing::ENCRYPTED]);
		$listing->stop('members', 'c.txt');

		$this->assertFalse($listing->isComplete());
		$this->assertSame('members', $listing->stoppedAt());
		$this->assertSame('c.txt', $listing->stoppedMember());
		$this->assertSame(
			[['name' => 'a.txt', 'status' => 'listed'], ['name' => 'b.txt', 'status' => 'encrypted']],
			$listing->members()
		);
	}//end testAStoppedListingKeepsWhereAndWhyAndItsMembers()

	private function share(string $owner): FederatedShareInterface {
		$share = new FederatedShare();
		$share->setOwner($owner);

		return $share;
	}//end share()

	public function testTheCheckRunsAsTheCreatorAndRestoresTheSessionUser(): void {
		$creator  = $this->createMock(IUser::class);
		$previous = $this->createMock(IUser::class);
		$users    = $this->createMock(IUserManager::class);
		$users->method('get')->with('anna')->willReturn($creator);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($previous);
		$active = [];
		$session->method('setVolatileActiveUser')->willReturnCallback(static function (?IUser $user) use (&$active): void {
			$active[] = $user;
		});

		$check  = new ShareCreatorCheck($this->createMock(ShareGrantorInterface::class), $users, $session);
		$result = $check->asCreator($this->share('anna'), static function () use (&$active, $creator): string {
			if (end($active) === $creator) {
				return 'as anna';
			}

			return 'as someone else';
		});

		$this->assertSame('as anna', $result);
		$this->assertSame([$creator, $previous], $active);
	}//end testTheCheckRunsAsTheCreatorAndRestoresTheSessionUser()

	public function testTheSessionUserIsRestoredWhenTheCheckThrows(): void {
		$creator = $this->createMock(IUser::class);
		$users   = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($creator);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$active = [];
		$session->method('setVolatileActiveUser')->willReturnCallback(static function (?IUser $user) use (&$active): void {
			$active[] = $user;
		});

		$check = new ShareCreatorCheck($this->createMock(ShareGrantorInterface::class), $users, $session);
		try {
			$check->asCreator($this->share('anna'), static function (): never {
				throw new RuntimeException('boom');
			});
			$this->fail('The check should have thrown');
		} catch (RuntimeException $e) {
			$this->assertSame('boom', $e->getMessage());
		}

		$this->assertSame([$creator, null], $active);
	}//end testTheSessionUserIsRestoredWhenTheCheckThrows()

	public function testAShareWithoutAnOwnerCannotBeJudgedAsItsCreator(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('get');
		$check = new ShareCreatorCheck($this->createMock(ShareGrantorInterface::class), $users, $this->createMock(IUserSession::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The share has no creator to judge it as');
		$check->asCreator($this->share(''), static fn (): bool => true);
	}//end testAShareWithoutAnOwnerCannotBeJudgedAsItsCreator()

	public function testAShareWhoseCreatorIsGoneCannotBeJudged(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$check   = new ShareCreatorCheck($this->createMock(ShareGrantorInterface::class), $users, $this->createMock(IUserSession::class));
		$checked = false;

		try {
			$check->asCreator($this->share('gone'), static function () use (&$checked): bool {
				$checked = true;
				return true;
			});
			$this->fail('The check should have thrown');
		} catch (RuntimeException $e) {
			$this->assertFalse($checked);
		}
	}//end testAShareWhoseCreatorIsGoneCannotBeJudged()
}//end class
