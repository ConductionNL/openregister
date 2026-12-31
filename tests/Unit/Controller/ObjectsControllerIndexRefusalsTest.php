<?php

/**
 * The single-schema list refuses what it cannot answer before it reads a row.
 *
 * `index()` puts a malformed `_search` term and a schema that asks for a
 * declared purpose to their guards before anything is listed. Both refusals
 * were tested on the helper or on `objects()`, never on `index()` itself, so
 * dropping either call from `index()` went unnoticed.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SyncWatermark::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SearchTermSyntaxException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermLiteral::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTokenStream::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TokenizeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SearchTermTokenizer::class)]
class ObjectsControllerIndexRefusalsTest extends TestCase {

	private PurposeGuard&MockObject $purposeGuard;

	private IRequest&MockObject $request;

	private ObjectService&MockObject $objectService;

	private ObjectsController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->purposeGuard  = $this->createMock(PurposeGuard::class);
		$this->request       = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);

		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(4);
		$schema->setSlug('persoon');

		$this->objectService->method('getRegister')->willReturn(7);
		$this->objectService->method('getSchema')->willReturn(4);
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['users']);

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$userSession,
			$groupManager,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class),
			purposeGuard: $this->purposeGuard
		);
	}

	public function testAMalformedSearchTermIsRefusedBeforeTheSchemaIsResolved(): void {
		$this->request->method('getParams')->willReturn(['_search' => 'dakkapel AND (geweigerd']);
		// Refused on the term alone: the register and schema are never looked up.
		$this->objectService->expects($this->never())->method('setRegister');
		$this->purposeGuard->expects($this->never())->method('enforce');

		$response = $this->controller->index('zaken', 'persoon', $this->objectService);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(14, $data['position']);
		$this->assertSame('dakkapel AND (geweigerd', $data['term']);
		$this->assertArrayNotHasKey('results', $data);
	}

	public function testAPurposeBoundSchemaIsRefusedOnTheListBeforeAnyRowIsRead(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->purposeGuard->expects($this->once())->method('enforce')->willThrowException(
			new PurposeRefusedException(
				rule: 'doelbinding',
				reason: 'No processing purpose was declared for this read.',
				purpose: null
			)
		);
		$this->objectService->expects($this->never())->method('searchObjectsPaginated');

		$response = $this->controller->index('zaken', 'persoon', $this->objectService);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(403, $response->getStatus());
		$this->assertArrayNotHasKey('results', $response->getData());
	}
}//end class
