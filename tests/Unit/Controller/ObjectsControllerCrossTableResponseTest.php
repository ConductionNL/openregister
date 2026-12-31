<?php

/**
 * The cross-table response body and the by-key match answer, read unit by unit.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\CrossTableTargets;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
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
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CrossTableTargets::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
final class ObjectsControllerCrossTableResponseTest extends TestCase {

	private ObjectsController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class),
			windowService: $this->createMock(DeletionWindowService::class)
		);
	}

	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(ObjectsController::class, $method))->invoke($this->controller, ...$args);
	}

	public function testTheResponseCarriesRowsPagerAndSourceReport(): void {
		$found = ['query' => ['_limit' => 10, '_offset' => 20], 'rows' => [['id' => 'a']], 'total' => 35, 'tableCount' => 3];

		$data = $this->call('crossTableResponseData', $found, new CrossTableTargets(registers: [1, 2], schemas: ['a', 'b', 'c']));

		$this->assertSame(
			[
				'results' => [['id' => 'a']],
				'total'   => 35,
				'pages'   => 4,
				'page'    => 3,
				'limit'   => 10,
				'@self'   => ['source' => 'cross_table_magic_mapper', 'table_count' => 3, 'register_count' => 2, 'schema_count' => 3],
			],
			$data
		);
	}

	public function testTheRecentLensIsReportedOnlyWhenAsked(): void {
		$targets = new CrossTableTargets(registers: [1], schemas: ['a', 'b']);
		$plain   = $this->call('crossTableResponseData', ['query' => [], 'rows' => [], 'total' => null, 'tableCount' => 2], $targets);
		$lensed  = $this->call('crossTableResponseData', ['query' => ['_recentLens' => ['days' => 7]], 'rows' => [], 'total' => null, 'tableCount' => 2], $targets);

		$this->assertArrayNotHasKey('lenses', $plain['@self']);
		$this->assertNull($plain['total']);
		$this->assertSame(1, $plain['pages']);
		$this->assertSame(['days' => 7], $lensed['@self']['lenses']['recent']);
	}

	public function testNoPairsIsAnEmpty404(): void {
		$response = $this->call('noCrossTablePairsResponse');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(0, $response->getData()['total']);
		$this->assertSame([], $response->getData()['results']);
	}

	public function testOneMatchIsTheUuid(): void {
		$this->assertSame('u-1', $this->call('keyMatchAnswer', ['u-1']));
	}

	public function testNoMatchIs404AndSeveralAre409(): void {
		$none    = $this->call('keyMatchAnswer', []);
		$several = $this->call('keyMatchAnswer', ['u-1', 'u-2']);

		$this->assertInstanceOf(JSONResponse::class, $none);
		$this->assertSame(404, $none->getStatus());
		$this->assertSame(409, $several->getStatus());
		$this->assertSame(['u-1', 'u-2'], $several->getData()['objects']);
	}
}
