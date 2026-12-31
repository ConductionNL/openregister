<?php

/**
 * A soft-uniqueness hint rides along with a successful write as `@warnings`.
 *
 * A nominated property whose value already exists does not refuse the write:
 * the object is created (201) and the answer carries `@warnings` naming the
 * property and the matches the caller may see. The collector is drained, so
 * the next write does not inherit the warnings of the last one, and a write
 * without warnings carries no `@warnings` key at all.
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
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-nominated-property-warns-when-its-value-already-exists-req-dmd-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Quality\UniqueHintWarnings;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * `@warnings` on ObjectsController::create().
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintWarnings::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCreate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCreateControls::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ClientWrite::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MalformedJsonBody::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RawRequestBody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
class ObjectsControllerUniqueHintWarningsTest extends TestCase {
	use AdminFollowsGroups;

	/**
	 * The soft-uniqueness collector, real.
	 *
	 * @var UniqueHintWarnings
	 */
	private UniqueHintWarnings $hints;

	/**
	 * Whether the next save finds a duplicate.
	 *
	 * @var bool
	 */
	private bool $duplicate = true;

	/**
	 * Build a fresh collector.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->hints = new UniqueHintWarnings();
	}//end setUp()

	/**
	 * The controller, with the collector wired in when asked.
	 *
	 * @param bool $withCollector Whether the instance has the collector.
	 *
	 * @return ObjectsController
	 */
	private function controller(bool $withCollector = true): ObjectsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['kvk' => '12345678']);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);
		$request->method('getHeader')->willReturn('');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groups);
		$groups->method('getUserGroupIds')->willReturn(['staff']);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$session,
			$groups,
			$this->createMock(ObjectExporterInterface::class),
			$this->createMock(ObjectImporterInterface::class),
			null,
			$this->createMock(LoggerInterface::class),
			uniqueHintWarnings: ($withCollector === true ? $this->hints : null)
		);
	}//end controller()

	/**
	 * The object service of the route: a save that records a visible duplicate when one exists.
	 *
	 * @return ObjectService
	 */
	private function routeService(): ObjectService {
		$service = $this->createMock(ObjectService::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('getRegister')->willReturn(3);
		$service->method('getSchema')->willReturn(7);
		$service->method('getCurrentRegisterEntity')->willReturn(new Register());
		$service->method('getCurrentSchemaEntity')->willReturn(new Schema());
		$service->method('saveObject')->willReturnCallback(
			function (): ObjectEntity {
				if ($this->duplicate === true) {
					$this->hints->recordVisible(property: 'kvk', matches: ['existing-uuid']);
				}

				$object = new ObjectEntity();
				$object->setUuid('new-uuid');
				return $object;
			}
		);

		return $service;
	}//end routeService()

	/**
	 * A write that found a duplicate is still a 201, with `@warnings` naming the property and the match.
	 *
	 * @return void
	 */
	public function testADuplicateIsAWarningNotARefusal(): void {
		$response = $this->controller()->create('reg', 'sch', $this->routeService());

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('new-uuid', $response->getData()['id'] ?? $response->getData()['@self']['id'] ?? null);
		$this->assertSame(
			[['property' => 'kvk', 'matches' => ['existing-uuid'], 'visible' => true]],
			$response->getData()['@warnings']
		);
	}//end testADuplicateIsAWarningNotARefusal()

	/**
	 * The collector is drained: the next write without a duplicate carries no `@warnings`.
	 *
	 * @return void
	 */
	public function testTheNextWriteDoesNotInheritTheWarnings(): void {
		$controller = $this->controller();
		$service    = $this->routeService();
		$controller->create('reg', 'sch', $service);

		$this->duplicate = false;
		$response = $controller->create('reg', 'sch', $service);

		$this->assertSame(201, $response->getStatus());
		$this->assertArrayNotHasKey('@warnings', $response->getData());
	}//end testTheNextWriteDoesNotInheritTheWarnings()

	/**
	 * An instance without the collector answers the plain object.
	 *
	 * @return void
	 */
	public function testWithoutTheCollectorThereAreNoWarnings(): void {
		$response = $this->controller(withCollector: false)->create('reg', 'sch', $this->routeService());

		$this->assertSame(201, $response->getStatus());
		$this->assertArrayNotHasKey('@warnings', $response->getData());
	}//end testWithoutTheCollectorThereAreNoWarnings()
}//end class
