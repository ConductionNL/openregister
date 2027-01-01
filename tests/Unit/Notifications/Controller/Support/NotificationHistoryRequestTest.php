<?php

/**
 * NotificationHistoryRequest lists the history a caller may read: their own, unless they administer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Notifications\Controller\Support\NotificationHistoryControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NotificationHistoryRequest;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotificationHistoryRequest::class)]
#[UsesClass(NotificationHistoryControllerServices::class)]
#[UsesClass(ListQuery::class)]
class NotificationHistoryRequestTest extends TestCase {

	private NotificationHistoryMapper&MockObject $mapper;

	private IGroupManager&MockObject $groups;

	private IRequest&MockObject $request;

	/**
	 * @param array<string, mixed> $params The request parameters.
	 */
	private function history(array $params, bool $admin): NotificationHistoryRequest {
		$this->mapper = $this->createMock(NotificationHistoryMapper::class);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->groups->method('isAdmin')->willReturn($admin);
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(static fn (string $name): mixed => $params[$name] ?? null);

		return new NotificationHistoryRequest(
			new NotificationHistoryControllerServices(
				$this->mapper,
				$this->createMock(IUserSession::class),
				$this->groups,
				$this->createMock(NotificationClearingService::class)
			),
			$this->request
		);
	}

	public function testANonAdminIsPinnedToTheirOwnRecipientWhateverTheyAsk(): void {
		$history = $this->history(['recipient' => 'alice', 'channel' => 'in-app'], admin: false);
		$this->mapper->expects($this->once())->method('findFiltered')->with(
			$this->callback(static fn (ListQuery $q): bool => $q->filters == ['recipient' => 'bob', 'channel' => 'in-app'])
		)->willReturn([]);
		$this->mapper->expects($this->once())->method('countFiltered')->with($this->equalTo(['recipient' => 'bob', 'channel' => 'in-app']))->willReturn(0);

		$page = $history->page('bob');

		$this->assertSame(['results' => [], 'total' => 0, 'limit' => 50, 'offset' => 0], $page);
	}

	public function testAnAdministratorMayReadAnotherRecipientsHistory(): void {
		$history = $this->history(['recipient' => 'alice'], admin: true);
		$this->mapper->expects($this->once())->method('findFiltered')->with(
			$this->callback(static fn (ListQuery $q): bool => $q->filters === ['recipient' => 'alice'])
		)->willReturn([]);
		$this->mapper->method('countFiltered')->with(['recipient' => 'alice'])->willReturn(3);

		$this->assertSame(3, $history->page('root')['total']);
	}

	public function testOnlyKnownNonEmptyTextFiltersPassAndTheLimitIsClamped(): void {
		$history = $this->history(
			['status' => 'sent', 'bogus' => 'x', 'objectUuid' => '', 'unreadOnly' => 1, 'limit' => '9999', 'offset' => '40'],
			admin: true
		);
		$this->mapper->expects($this->once())->method('findFiltered')->with(
			$this->callback(static fn (ListQuery $q): bool => $q->filters === ['status' => 'sent'] && $q->limit === 500 && $q->offset === 40)
		)->willReturn([]);
		$this->mapper->method('countFiltered')->willReturn(0);

		$page = $history->page('root');

		$this->assertSame(500, $page['limit']);
		$this->assertSame(40, $page['offset']);
	}

	public function testALimitOfZeroOrJunkFallsBackToTheDefaultAndAnOffsetOfJunkToZero(): void {
		foreach (['0', 'many', -5, ''] as $limit) {
			$history = $this->history(['limit' => $limit, 'offset' => 'next'], admin: true);
			$this->mapper->method('findFiltered')->willReturn([]);
			$this->mapper->method('countFiltered')->willReturn(0);

			$page = $history->page('root');

			$this->assertSame(50, $page['limit'], 'limit ' . var_export($limit, true));
			$this->assertSame(0, $page['offset']);
		}
	}

	public function testStringParamsKeepOnlyNonEmptyStrings(): void {
		$history = $this->history(['a' => 'x', 'b' => '', 'c' => 5, 'd' => ['y']], admin: true);

		$this->assertSame(['a' => 'x'], $history->stringParams(['a', 'b', 'c', 'd', 'missing']));
	}
}
