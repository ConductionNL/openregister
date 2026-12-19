<?php

/**
 * Tail test for SyncRecordsController::index(): a session gone at the administrator check reads as a non-administrator.
 *
 * The queue is read once the source has loaded for a signed-in caller. A
 * session that is gone by the administrator check is not an administrator,
 * so the queue is asked for what a non-administrator may see.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SyncRecordsController;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Service\Sync\QueueAudience;
use OCA\OpenRegister\Service\Sync\SyncQueueFilter;
use OCA\OpenRegister\Service\Sync\SyncRecordResolver;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(SyncRecordsController::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\SyncRecordsControllerServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\SyncRecordsCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\SyncQueueFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\QueueAudience::class)]
final class SyncRecordsControllerTailTest extends TestCase {

	public function testASessionGoneAtTheAdministratorCheckReadsTheQueueAsANonAdministrator(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$source = $this->createMock(Source::class);
		$sources = $this->createMock(SourceMapperInterface::class);
		$sources->method('find')->with(2)->willReturn($source);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('');

		$resolver = $this->createMock(SyncRecordResolver::class);
		$resolver->expects($this->once())->method('queue')->with($source, new SyncQueueFilter(status: null, audience: QueueAudience::UpdatableOnly))->willReturn([['id' => 5]]);

		$controller = new SyncRecordsController(
			request: $request,
			services: new \OCA\OpenRegister\Controller\Support\SyncRecordsControllerServices(
				sources: $sources,
				records: $this->createMock(SyncRecordMapperInterface::class),
				resolver: $resolver,
				session: new \OCA\OpenRegister\Controller\Support\SyncRecordsCaller(userSession: $session, groupManager: $groups, logger: new NullLogger())
			)
		);

		$response = $controller->index(2);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['id' => 5]]], $response->getData());
	}
}
