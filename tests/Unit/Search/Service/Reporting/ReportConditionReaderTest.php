<?php

/**
 * Unit test of counting a report section's objects that meet a condition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);
namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Generator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The `ME` operand stands for the user who renders the report.
 *
 * @spec openspec/changes/report-reader-conditions/specs/rapportage-bi-export/spec.md
 */
class ReportConditionReaderTest extends TestCase {

	/**
	 * Participants of three users.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['user' => 'alice', 'title' => 'one'],
		['user' => 'bob', 'title' => 'two'],
		['user' => 'alice', 'title' => 'three'],
	];

	/**
	 * A counter over the rows, for a session with or without a signed-in user.
	 *
	 * @param IUserSession|null $session The session.
	 *
	 * @return ReportConditionCount
	 */
	private function counter(?IUserSession $session): ReportConditionCount {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(
			static function (): Generator {
				yield from self::ROWS;
			}
		);

		return new ReportConditionCount(reader: $reader, config: null, userSession: $session);
	}//end counter()

	/**
	 * A session whose signed-in user has the id, or none.
	 *
	 * @param string|null $uid The user id.
	 *
	 * @return IUserSession
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * The scope of the test rows.
	 *
	 * @return ReportReadScope
	 */
	private static function scope(): ReportReadScope {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);
		$window = new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), new DateTimeImmutable('2026-12-25'));

		return new ReportReadScope($source, $window);
	}//end scope()

	/**
	 * A section counts only the reader's own objects.
	 *
	 * @return void
	 */
	public function testCountsOnlyTheReadersOwnObjects(): void {
		$count = $this->counter(session: $this->session(uid: 'alice'))->count(self::scope(), new ReportCondition('user = ME'));

		$this->assertSame(2, $count);
	}//end testCountsOnlyTheReadersOwnObjects()

	/**
	 * Another reader counts their own objects.
	 *
	 * @return void
	 */
	public function testAnotherReaderCountsTheirOwn(): void {
		$count = $this->counter(session: $this->session(uid: 'bob'))->count(self::scope(), new ReportCondition('user = ME'));

		$this->assertSame(1, $count);
	}//end testAnotherReaderCountsTheirOwn()

	/**
	 * Without a signed-in user the condition matches nothing and the render does not fail.
	 *
	 * @return void
	 */
	public function testWithoutASignedInUserMeMatchesNothing(): void {
		$scope = self::scope();
		$none  = new ReportCondition('user = ME');

		$this->assertSame(0, $this->counter(session: $this->session(uid: null))->count($scope, $none));
		$this->assertSame(0, $this->counter(session: null)->count($scope, $none));
		$this->assertSame(0, $this->counter(session: null)->count($scope, new ReportCondition('user != ME')));
	}//end testWithoutASignedInUserMeMatchesNothing()

	/**
	 * The condition itself takes the reader as an argument, and `me` is not a field.
	 *
	 * @return void
	 */
	public function testConditionResolvesMeFromTheReader(): void {
		$condition = new ReportCondition('user = ME');
		$today     = new DateTimeImmutable('2026-12-25');

		$this->assertTrue($condition->forReader('alice')->matches(['user' => 'alice'], $today));
		$this->assertFalse($condition->forReader('bob')->matches(['user' => 'alice'], $today));
		$this->assertFalse($condition->matches(['user' => 'alice'], $today));
		$this->assertSame(['user'], $condition->fields());
	}//end testConditionResolvesMeFromTheReader()
}//end class
