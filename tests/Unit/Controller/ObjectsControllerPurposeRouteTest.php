<?php

/**
 * ObjectsController: the purpose check of an object-level read route leaves a
 * register that does not resolve to the route.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesTrait(\OCA\OpenRegister\Controller\Trait\ResolvesRegisterAndSchemaTrait::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
class ObjectsControllerPurposeRouteTest extends TestCase {

	/**
	 * A register that does not resolve is left to the route: no refusal, the guard is not asked.
	 *
	 * @return void
	 */
	public function testAnUnresolvedRegisterIsLeftToTheRoute(): void {
		$guard = $this->createMock(PurposeGuard::class);
		$guard->expects($this->never())->method($this->anything());

		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('clearCurrents');
		$objectService->expects($this->once())->method('setRegister')->with('ghost')->willThrowException(new DoesNotExistException('none'));
		$objectService->method('getCurrentRegisterEntity')->willReturn(null);
		$objectService->expects($this->never())->method('setSchema');

		$controller = ObjectsControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			config: $this->createMock(IAppConfig::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			registerMapper: $this->createMock(RegisterMapper::class),
			schemaMapper: $this->createMock(SchemaMapper::class),
			auditTrailMapper: $this->createMock(AuditTrailMapper::class),
			objectService: $objectService,
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
			exportService: $this->createMock(ObjectExporterInterface::class),
			importService: $this->createMock(ObjectImporterInterface::class),
			purposeGuard: $guard
		);

		$refusal = (new ReflectionMethod(ObjectsController::class, 'purposeRefusalForRoute'))
			->invoke($controller, new RegisterSchemaRef(register: 'ghost', schema: 'person'), $objectService);

		$this->assertNull($refusal);
	}//end testAnUnresolvedRegisterIsLeftToTheRoute()
}//end class
