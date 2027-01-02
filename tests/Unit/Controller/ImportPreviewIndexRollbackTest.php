<?php

/**
 * ImportPreviewController index and ImportBaseRollbackController rollbackBase.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\ImportBaseRollbackController;
use OCA\OpenRegister\Controller\ImportPreviewController;
use OCA\OpenRegister\Controller\Support\ImportPreviewControllerServices;
use OCA\OpenRegister\Controller\Support\ImportPreviewDomain;
use OCA\OpenRegister\Controller\Support\ImportPreviewBasePlanning;
use OCA\OpenRegister\Controller\Support\ImportPreviewBaseRunning;
use OCA\OpenRegister\Controller\Support\ImportPreviewBases;
use OCA\OpenRegister\Controller\Support\ImportPreviewFiles;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Db\ImportPreviewRowMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Import\BaseImportRollback;
use OCA\OpenRegister\Service\Import\ImportPreviewService;
use OCA\OpenRegister\Service\Import\SourceRowReader;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ImportPreviewControllerFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The caller's own previews, paged and filtered; a whole-base rollback for administrators only.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ImportPreviewController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\ImportBaseRollbackController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SessionPrincipal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewBasePlanning::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewBaseRunning::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewBases::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewFiles::class)]
class ImportPreviewIndexRollbackTest extends TestCase {
	/**
	 * The preview mapper double.
	 *
	 * @var ImportPreviewMapper&MockObject
	 */
	private ImportPreviewMapper&MockObject $previews;

	/**
	 * The group manager double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The request parameters.
	 *
	 * @var array
	 */
	private array $params = [];

	protected function setUp(): void {
		$this->previews = $this->createMock(ImportPreviewMapper::class);
		$this->groups   = $this->createMock(IGroupManager::class);
	}

	private function controller(?string $uid, ?BaseImportRollback $rollback = null): ImportPreviewController {
		return new ImportPreviewController(...$this->arguments(uid: $uid, rollback: $rollback));
	}

	private function rollbackController(?string $uid, ?BaseImportRollback $rollback = null): ImportBaseRollbackController {
		[$request, $services] = $this->arguments(uid: $uid, rollback: $rollback);

		return new ImportBaseRollbackController(
			request: $request,
			domain: $services->domain,
			userSession: $services->platform->userSession,
			groupManager: $services->platform->groupManager
		);
	}

	/**
	 * The request and the services both controllers are built from.
	 *
	 * @param string|null             $uid      The signed-in caller, or null.
	 * @param BaseImportRollback|null $rollback The rollback service, or null when absent.
	 *
	 * @return array{0: IRequest, 1: ImportPreviewControllerServices}
	 */
	private function arguments(?string $uid, ?BaseImportRollback $rollback): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}
		$session->method('getUser')->willReturn($user);

		$args = ImportPreviewControllerFactory::args(
			'openregister',
			$request,
			$this->createMock(ImportPreviewService::class),
			$this->previews,
			$this->createMock(ImportPreviewRowMapper::class),
			$this->createMock(SourceRowReader::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(IJobList::class),
			$session,
			$this->groups
		);
		$services = $args[1];
		return [
			$request,
			new ImportPreviewControllerServices(
				mappers: $services->mappers,
				domain: new ImportPreviewDomain(
					preview: new ImportPreviewFiles(
						service: $services->domain->service,
						reader: $services->domain->reader
					),
					bases: new ImportPreviewBases(
						planning: new ImportPreviewBasePlanning(),
						running: new ImportPreviewBaseRunning(
							baseRollback: $rollback
						)
					)
				),
				platform: $services->platform,
				logger: $services->logger
			),
		];
	}

	public function testListingNeedsASignedInCaller(): void {
		$this->previews->expects($this->never())->method('findByActor');
		$response = $this->controller(null)->index();
		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}

	public function testTheCallersPreviewsArePagedAndFiltered(): void {
		$this->params = ['state' => 'ready', 'limit' => '20', 'offset' => '40'];
		$this->previews->expects($this->once())->method('findByActor')->with(
			'anna',
			$this->callback(
				static fn (ListQuery $query): bool => $query->limit === 20 && $query->offset === 40 && $query->filters === ['state' => 'ready']
			)
		)->willReturn([['id' => 1]]);

		$response = $this->controller('anna')->index();
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['id' => 1]]], $response->getData());
	}

	public function testAPageIsCappedAndABlankStateIsNoFilter(): void {
		$this->params = ['state' => '', 'limit' => '9999'];
		$this->previews->expects($this->once())->method('findByActor')->with(
			'anna',
			$this->callback(
				static fn (ListQuery $query): bool => $query->limit === 500 && $query->offset === 0 && $query->filters === ['state' => null]
			)
		)->willReturn([]);
		$this->controller('anna')->index();
	}

	public function testTheDefaultPageIsFifty(): void {
		$this->previews->expects($this->once())->method('findByActor')
			->with('anna', $this->callback(static fn (ListQuery $query): bool => $query->limit === 50))
			->willReturn([]);
		$this->controller('anna')->index();
	}

	public function testRollingBackABaseNeedsAnAdministrator(): void {
		$rollback = $this->createMock(BaseImportRollback::class);
		$rollback->expects($this->never())->method('rollBack');
		$this->groups->method('isAdmin')->with('anna')->willReturn(false);

		$this->assertSame(401, $this->rollbackController(null, $rollback)->rollbackBase(3)->getStatus());
		$response = $this->rollbackController('anna', $rollback)->rollbackBase(3);
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Only administrators may import a whole base, so only they may roll one back'], $response->getData());
	}

	public function testRollingBackWithoutTheServiceIs503(): void {
		$this->groups->method('isAdmin')->willReturn(true);
		$response = $this->rollbackController('admin')->rollbackBase(3);
		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'Rolling back a whole base is not available'], $response->getData());
	}

	public function testAnAdministratorRollsBackTheJob(): void {
		$this->groups->method('isAdmin')->willReturn(true);
		$rollback = $this->createMock(BaseImportRollback::class);
		$rollback->expects($this->once())->method('rollBack')->with(3, 'admin')->willReturn(['rolledBack' => 12]);

		$response = $this->rollbackController('admin', $rollback)->rollbackBase(3);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['rolledBack' => 12], $response->getData());
	}

	public function testARefusedRollbackIs400WithTheReason(): void {
		$this->groups->method('isAdmin')->willReturn(true);
		$rollback = $this->createMock(BaseImportRollback::class);
		$rollback->method('rollBack')->willThrowException(new InvalidArgumentException('That job is still running'));

		$response = $this->rollbackController('admin', $rollback)->rollbackBase(3);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'That job is still running'], $response->getData());
	}
}
