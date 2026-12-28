<?php

/**
 * SessionTaskList tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-calendar-selection-for-tasks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SessionTaskList;
use OCA\OpenRegister\Service\Task\VtodoCalendarLocator;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The session user's task list, made when they have none (#977).
 */
final class SessionTaskListTest extends TestCase {

	/**
	 * A session for the given account.
	 *
	 * @param string|null $uid The account, or null for no signed-in user.
	 *
	 * @return IUserSession
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * A blank name falls back to the translated default.
	 *
	 * @return void
	 */
	public function testABlankNameGetsTheTranslatedDefault(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->with('Tasks')->willReturn('Taken');
		$locator = $this->createMock(VtodoCalendarLocator::class);
		$locator->expects($this->once())->method('ensureForUser')->with('alice', 'Taken')
			->willReturn(['id' => 3, 'uri' => 'tasks', 'created' => false]);

		$list = (new SessionTaskList(locator: $locator, userSession: $this->session(uid: 'alice'), l10n: $l10n))->ensure(name: '  ');

		$this->assertSame(['id' => 3, 'uri' => 'tasks', 'created' => false], $list);
	}//end testABlankNameGetsTheTranslatedDefault()

	/**
	 * A requested name is used trimmed, without asking for the translation.
	 *
	 * @return void
	 */
	public function testARequestedNameIsUsedTrimmed(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->never())->method('t');
		$locator = $this->createMock(VtodoCalendarLocator::class);
		$locator->expects($this->once())->method('ensureForUser')->with('alice', 'Werk')
			->willReturn(['id' => 4, 'uri' => 'werk', 'created' => true]);

		$list = (new SessionTaskList(locator: $locator, userSession: $this->session(uid: 'alice'), l10n: $l10n))->ensure(name: ' Werk ');

		$this->assertSame('werk', $list['uri']);
	}//end testARequestedNameIsUsedTrimmed()

	/**
	 * Without a session user nothing is made and the answer is null.
	 *
	 * @return void
	 */
	public function testWithoutASessionUserNothingIsMade(): void {
		$locator = $this->createMock(VtodoCalendarLocator::class);
		$locator->expects($this->never())->method('ensureForUser');

		$list = (new SessionTaskList(locator: $locator, userSession: $this->session(uid: null), l10n: $this->createMock(IL10N::class)))->ensure(name: '');

		$this->assertNull($list);
	}//end testWithoutASessionUserNothingIsMade()
}//end class
