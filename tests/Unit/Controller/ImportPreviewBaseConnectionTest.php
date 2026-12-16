<?php

/**
 * The whole-base proposal read over a NocoDB connection: the export the
 * connection writes is planned and then removed, also when planning fails.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ImportPreviewController;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Db\ImportPreviewRowMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\ImportPreviewService;
use OCA\OpenRegister\Service\Import\NocoDbConnection;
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
use RuntimeException;

/**
 * proposeBase() with `format=nocodb` and a token instead of an upload.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ImportPreviewController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SessionPrincipal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(SourceRowReader::class)]
class ImportPreviewBaseConnectionTest extends TestCase {

	/**
	 * The export file the connection wrote.
	 *
	 * @var string
	 */
	private string $export = '';

	/**
	 * The planner.
	 *
	 * @var BaseImportPlanner&MockObject
	 */
	private BaseImportPlanner&MockObject $planner;

	/**
	 * The connection, writing a real temporary export.
	 *
	 * @var NocoDbConnection&MockObject
	 */
	private NocoDbConnection&MockObject $connection;

	/**
	 * A connection that writes an export file and a planner over it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->export = (string)tempnam(sys_get_temp_dir(), 'or-nocodb-');
		file_put_contents($this->export, '{"tables":[]}');
		$this->planner    = $this->createMock(BaseImportPlanner::class);
		$this->connection = $this->createMock(NocoDbConnection::class);
	}//end setUp()

	/**
	 * Remove the export when a test left it.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (is_file($this->export) === true) {
			unlink($this->export);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The connection's export is planned as nocodb and removed afterwards.
	 *
	 * @return void
	 */
	public function testTheConnectionExportIsPlannedAndRemoved(): void {
		$this->connection->expects($this->once())->method('export')
			->with('https://noco.example.org', 'p_base', 'nc-token')
			->willReturn($this->export);
		$this->planner->expects($this->once())->method('plan')
			->with('nocodb', $this->export)
			->willReturnCallback(
				function (string $format, string $filePath): array {
					// The file is still there while it is planned.
					$this->assertFileExists($filePath);
					return ['order' => ['Projecten']];
				}
			);

		$response = $this->controller()->proposeBase();

		self::assertSame([200, ['order' => ['Projecten']]], [$response->getStatus(), $response->getData()]);
		self::assertFileDoesNotExist($this->export);
	}//end testTheConnectionExportIsPlannedAndRemoved()

	/**
	 * A plan that fails unexpectedly is a 500 that names no internals, and the export is still removed.
	 *
	 * @return void
	 */
	public function testAFailingPlanIs500AndTheExportIsRemoved(): void {
		$this->connection->method('export')->willReturn($this->export);
		$this->planner->method('plan')->willThrowException(new RuntimeException('disk full at /var/tmp'));

		$response = $this->controller()->proposeBase();

		self::assertSame([500, ['error' => 'The base could not be read']], [$response->getStatus(), $response->getData()]);
		self::assertFileDoesNotExist($this->export);
	}//end testAFailingPlanIs500AndTheExportIsRemoved()

	/**
	 * The controller for an administrator asking for a NocoDB base by token.
	 *
	 * @return ImportPreviewController The controller.
	 */
	private function controller(): ImportPreviewController {
		$params  = ['format' => 'nocodb', 'token' => 'nc-token', 'address' => 'https://noco.example.org', 'baseId' => 'p_base'];
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn(null);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		return ImportPreviewControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(ImportPreviewService::class),
			$this->createMock(ImportPreviewMapper::class),
			$this->createMock(ImportPreviewRowMapper::class),
			new SourceRowReader(),
			$this->createMock(RegisterMapper::class),
			$this->createMock(IJobList::class),
			$session,
			$groups,
			basePlanner: $this->planner,
			baseConnection: $this->connection
		);
	}//end controller()
}//end class
