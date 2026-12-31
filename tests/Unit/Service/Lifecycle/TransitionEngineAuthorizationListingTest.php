<?php

/**
 * A move that declares an authorization list is listed only to a caller that satisfies it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TransitionGate;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class TransitionEngineAuthorizationListingTest extends TestCase {

	private const CASE = '00000000-0000-0000-0000-0000000000cc';

	private function engine(bool $authorized, ?array &$gate): TransitionEngine {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($this->caseObject());
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($this->schema());

		$session = $this->sessionOf(uid: 'teacher');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);

		return new TransitionEngine(new \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices(
			new TransitionSubjects(
				$objects,
				new SchemaCatalog($this->createMock(RegisterMapper::class), $schemas, $this->createMock(MagicMapperInterface::class))
			),
			new TransitionDispatch(
				$this->createMock(IEventDispatcher::class),
				new LifecycleWriteBoundary(new LifecycleActionContext()),
				$this->createMock(LifecycleActionProviderRegistry::class),
				null,
				null
			),
			new TransitionPlatform($session, $appConfig, $this->createMock(LoggerInterface::class)),
			$this->permission(authorized: $authorized, gate: $gate)
		));
	}//end engine()

	private function caseObject(): ObjectEntity {
		$case = new ObjectEntity();
		$case->setUuid(self::CASE);
		$case->setSchema('case');
		$case->setRegister('1');
		$case->setObject(['status' => 'open']);

		return $case;
	}//end caseObject()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => [
			'field' => 'status',
			'transitions' => [
				'merge' => ['from' => ['open'], 'to' => 'merged', 'authorization' => ['hr', 'compliance-officers']],
				'close' => ['from' => ['open'], 'to' => 'closed'],
				'lock' => ['from' => ['open'], 'to' => 'locked', 'authorization' => []],
			],
		]]);

		return $schema;
	}//end schema()

	private function sessionOf(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionOf()

	private function permission(bool $authorized, ?array &$gate): PermissionHandler {
		$permission = $this->createMock(PermissionHandler::class);
		$permission->method('hasPermission')->willReturn(true);
		$permission->method('isTransitionAuthorized')->willReturnCallback(
			static function (TransitionGate $asked, ?string $userId) use ($authorized, &$gate): bool {
				$gate = $asked->authorizationList;
				self::assertSame('teacher', $userId);

				return $authorized;
			}
		);

		return $permission;
	}//end permission()

	public function testACallerOutsideTheAuthorizationListIsNotOfferedTheMove(): void {
		$gate = null;
		$actions = $this->engine(authorized: false, gate: $gate)->availableActions(self::CASE);

		self::assertSame(['close', 'lock'], array_column($actions, 'action'));
		self::assertSame(['hr', 'compliance-officers'], $gate);
	}//end testACallerOutsideTheAuthorizationListIsNotOfferedTheMove()

	public function testACallerInTheAuthorizationListIsOfferedTheMove(): void {
		$gate = null;
		$actions = $this->engine(authorized: true, gate: $gate)->availableActions(self::CASE);

		self::assertSame(['merge', 'close', 'lock'], array_column($actions, 'action'));
	}//end testACallerInTheAuthorizationListIsOfferedTheMove()
}//end class
