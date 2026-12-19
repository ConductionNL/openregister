<?php

/**
 * Unit tests for the ambiguity log of GET /api/schemas/{id} without `?register=`.
 *
 * Without a register the global lookup still answers, as before. When the slug
 * matches more than one schema the read leaves a debug line naming every
 * candidate id, so the next investigation starts from evidence; an unambiguous
 * slug, a numeric id and a scoped read stay silent, and a failing check never
 * breaks the read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-slug-resolution/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace Unit\Controller;

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SchemasControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\SchemaService;
use OCA\OpenRegister\Files\Service\UploadService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Controller\SchemasController
 * @uses \OCA\OpenRegister\Controller\Support\RegisterMappers
 * @uses \OCA\OpenRegister\Controller\Support\SchemaPlatform
 * @uses \OCA\OpenRegister\Controller\Support\SchemaSemantics
 * @uses \OCA\OpenRegister\Controller\Support\SchemaServices
 * @uses \OCA\OpenRegister\Controller\Support\SchemasControllerServices
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Service\RegisterScopedSchemaResolver
 * @uses \OCA\OpenRegister\Service\RegisterScopedSchemaResolvers
 * @uses \OCA\OpenRegister\Service\Schemas\PropertyTitles
 * @uses \OCA\OpenRegister\Service\Schemas\ReferenceFilterOperandGuard
 */
/**
 * POST /api/schemas/reads answers each read as its GET /api/schemas/{id} would.
 *
 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
 */
class SchemasControllerReadsTest extends TestCase {

	/**
	 * The request double.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapper
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * The register mapper double.
	 *
	 * @var RegisterMapper
	 */
	private RegisterMapper $registerMapper;

	/**
	 * The logger the ambiguity line goes to.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * The controller under test.
	 *
	 * @var SchemasController
	 */
	private SchemasController $controller;

	protected function setUp(): void {
		$this->request        = $this->createMock(IRequest::class);
		$this->schemaMapper   = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->logger         = $this->createMock(LoggerInterface::class);

		$userSession = $this->createMock(\OCP\IUserSession::class);
		$user        = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(\OCP\IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['admin']);
		$groupManager->method('isAdmin')->willReturn(true);

		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function ($id) use ($userSession, $groupManager) {
				if ($id === \OCP\IUserSession::class) {
					return $userSession;
				}

				if ($id === \OCP\IGroupManager::class) {
					return $groupManager;
				}

				return null;
			}
		);

		$this->controller = SchemasControllerFactory::create(
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->schemaMapper,
			$this->registerMapper,
			$this->createMock(MagicMapper::class),
			$this->createMock(UploadService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(SchemaCacheHandler::class),
			$this->createMock(FacetResultCacheClearer::class),
			$this->createMock(SchemaService::class),
			$this->logger,
			$container,
			$this->createMock(SchemaVersioningService::class)
		);
	}//end setUp()

	/**
	 * Request parameters: the batch's `reads`, and a `register` on the batch request itself.
	 *
	 * @param array $reads The reads.
	 *
	 * @return void
	 */
	private function withReads(array $reads): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => match ($key) {
				'reads' => $reads,
				'register' => 'not-for-the-entries',
				default => $default,
			}
		);
	}//end withReads()

	private function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setTitle(ucfirst($slug));

		return $schema;
	}//end schema()

	public function testEachReadIsAnsweredAsItsGetWouldBe(): void {
		$this->withReads([['schema' => '22'], ['schema' => '404']]);
		$this->schemaMapper->method('find')->willReturnCallback(
			function ($id): Schema {
				if ((string) $id !== '22') {
					throw new DoesNotExistException('gone');
				}

				return $this->schema(22, 'agent');
			}
		);
		$this->schemaMapper->method('findExtendedBy')->willReturn([]);
		$this->registerMapper->expects($this->never())->method('find');

		$results = $this->controller->reads()->getData()['results'];

		$this->assertCount(2, $results);
		$this->assertSame(200, $results[0]['status']);
		$this->assertSame(22, $results[0]['data']['id']);
		$this->assertSame('agent', $results[0]['data']['slug']);
		$this->assertSame(['status' => 404, 'data' => ['error' => 'Schema not found']], $results[1]);
	}//end testEachReadIsAnsweredAsItsGetWouldBe()

	public function testAMalformedBatchIsRefusedWithoutReading(): void {
		$this->withReads([['register' => 'dossiq']]);
		$this->schemaMapper->expects($this->never())->method('find');

		$response = $this->controller->reads();

		$this->assertSame(400, $response->getStatus());
	}//end testAMalformedBatchIsRefusedWithoutReading()
}//end class
