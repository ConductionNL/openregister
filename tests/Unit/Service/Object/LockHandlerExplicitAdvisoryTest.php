<?php

/**
 * LockHandler asked explicitly for an advisory lock: it takes one without
 * looking the identifier up as a stored object first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRunStep;
use OCA\OpenRegister\Service\Object\AdvisoryLockStore;
use OCA\OpenRegister\Service\Object\LockAuthorization;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Service\Object\LockStores;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(LockHandler::class)]
#[UsesClass(PermissionCheckOptions::class)]
#[UsesClass(LockStores::class)]
#[UsesClass(LockAuthorization::class)]
#[UsesClass(AdvisoryLockStore::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(StatisticsScope::class)]
#[UsesClass(LockRequest::class)]
#[UsesClass(LockRunStep::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\LockRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\LockRunStep::class)]
final class LockHandlerExplicitAdvisoryTest extends TestCase {

	public function testAnAdvisoryRequestNeverLooksForAStoredObject(): void {
		$magic = $this->createMock(MagicMapper::class);
		$magic->expects($this->never())->method('findAcrossAllSources');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->once())->method('setValueString');
		$session = $this->createMock(IUserSession::class);

		$handler = new LockHandler(
			new LockStores(
				magicMapper: $magic,
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				advisory: new AdvisoryLockStore($appConfig, $session, new NullLogger())
			),
			new NullLogger(),
			new LockAuthorization($session, $this->createMock(IGroupManager::class), $this->createMock(SchemaMapper::class), $this->createMock(PermissionHandlerInterface::class))
		);

		$result = $handler->lock(
			request: new LockRequest(identifier: 'createApp:demo', process: null, duration: null, runStep: new LockRunStep(runUuid: null, nodeId: null)),
			advisory: true
		);

		$this->assertSame('createApp:demo', $result['uuid']);
		$this->assertTrue($result['locked']['advisory']);
	}//end testAnAdvisoryRequestNeverLooksForAStoredObject()
}//end class
