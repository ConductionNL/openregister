<?php

/**
 * Unit tests for TransitionEngineModes: the provider and graph modes share the engine's parts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineModes;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices;
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSave;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * Both modes get the inputs, the announce and (for the graph) the save and permission they are given.
 */
final class TransitionEngineModesTest extends TestCase {

	/**
	 * The engine's services, over mocks.
	 *
	 * @return TransitionEngineServices
	 */
	private function services(): TransitionEngineServices {
		return new TransitionEngineServices(
			new TransitionSubjects(
				$this->createMock(ObjectService::class),
				new SchemaCatalog($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class), $this->createMock(MagicMapperInterface::class))
			),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), new NullLogger()),
			$this->createMock(PermissionHandler::class)
		);
	}//end services()

	/**
	 * A private property of an object.
	 *
	 * @param object $object The object.
	 * @param string $name   The property.
	 *
	 * @return mixed
	 */
	private static function read(object $object, string $name): mixed {
		return (new ReflectionProperty($object, $name))->getValue($object);
	}//end read()

	/**
	 * The modes use exactly the parts they are built with.
	 *
	 * @return void
	 */
	public function testBothModesUseTheGivenParts(): void {
		$inputs     = new TransitionInputs();
		$save       = new TransitionSave(
			writeBoundary: new LifecycleWriteBoundary(new LifecycleActionContext()),
			objectService: $this->createMock(ObjectService::class),
			userSession: $this->createMock(IUserSession::class)
		);
		$permission = new LifecycleCallerPermission(permissionHandler: $this->createMock(PermissionHandler::class), userSession: $this->createMock(IUserSession::class));
		$announce   = static function (): void {
		};

		$modes = new TransitionEngineModes(
			services: $this->services(),
			inputs: $inputs,
			save: $save,
			permission: $permission,
			announce: $announce,
			loadSchema: static fn (ObjectEntity $object): mixed => null
		);

		self::assertSame($inputs, self::read($modes->providerMode, 'inputs'));
		self::assertSame($announce, self::read($modes->providerMode, 'announce'));
		self::assertSame($inputs, self::read($modes->graphMode, 'inputs'));
		self::assertSame($save, self::read($modes->graphMode, 'save'));
		self::assertSame($announce, self::read($modes->graphMode, 'announce'));
		self::assertSame($permission, self::read(self::read($modes->graphMode, 'candidates'), 'permission'));
	}//end testBothModesUseTheGivenParts()
}//end class
