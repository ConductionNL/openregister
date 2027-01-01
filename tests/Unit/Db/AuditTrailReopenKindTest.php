<?php

/**
 * A declared reopen out of a terminal state is audited as a reopen.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditProcessContext;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditProcessContextInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContextInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditFlowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditProcessContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class AuditTrailReopenKindTest extends TestCase {

	/**
	 * The named-transition frame the mapper reads.
	 *
	 * @var LifecycleActionContext
	 */
	private LifecycleActionContext $actions;

	/**
	 * Start from an empty ambient cause stack.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
		$this->actions = new LifecycleActionContext();
	}//end setUp()

	/**
	 * And leave nothing behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new WriteCause())->reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The mapper, whose container knows only the lifecycle action frame and the process context that reads it.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		$db        = $this->createMock(IDBConnection::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($db, $container): object {
				if ($id === TransitionInFlightInterface::class || $id === LifecycleActionContextInterface::class) {
					return $this->actions;
				}

				if ($id === AuditProcessContextInterface::class) {
					return new AuditProcessContext(db: $db, container: $container);
				}

				throw new \RuntimeException('not registered');
			}
		);

		return new AuditTrailMapper(
			$db,
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);
	}//end mapper()

	/**
	 * A stored case.
	 *
	 * @param string $uuid   Its uuid.
	 * @param string $status Its status.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $status): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['status' => $status]);

		return $object;
	}//end object()

	/**
	 * The audit row of a reopen.
	 *
	 * @param string $declaredFor The uuid the action is declared for.
	 * @param string $action      The declared action.
	 *
	 * @return array<string, mixed> The row's changed payload.
	 */
	private function changedWhileDeclared(string $declaredFor, string $action): array {
		$this->actions->declare(uuid: $declaredFor, action: $action);
		try {
			$trail = $this->mapper()->buildEntry(
				change: new AuditedChange(old: $this->object(uuid: 'u-7', status: 'closed'), new: $this->object(uuid: 'u-7', status: 'open'))
			);
		} finally {
			$this->actions->release(uuid: $declaredFor);
		}

		return (array)$trail->getChanged();
	}//end changedWhileDeclared()

	/**
	 * A reopen is recorded as a reopen, beside the status change itself.
	 *
	 * @return void
	 */
	public function testAReopenIsAuditedAsAReopen(): void {
		$changed = $this->changedWhileDeclared(declaredFor: 'u-7', action: 'reopen');

		$this->assertSame('reopen', $changed['transitionKind'] ?? null);
		$this->assertArrayHasKey('status', $changed);
	}//end testAReopenIsAuditedAsAReopen()

	/**
	 * An ordinary forward move carries no reopen kind.
	 *
	 * @return void
	 */
	public function testAForwardMoveIsNotAuditedAsAReopen(): void {
		$changed = $this->changedWhileDeclared(declaredFor: 'u-7', action: 'move-to-open');

		$this->assertArrayNotHasKey('transitionKind', $changed);
	}//end testAForwardMoveIsNotAuditedAsAReopen()

	/**
	 * A reopen declared for another object does not mark this one's row.
	 *
	 * @return void
	 */
	public function testAReopenOfAnotherObjectLeavesThisRowUnmarked(): void {
		$changed = $this->changedWhileDeclared(declaredFor: 'u-8', action: 'reopen');

		$this->assertArrayNotHasKey('transitionKind', $changed);
	}//end testAReopenOfAnotherObjectLeavesThisRowUnmarked()

	/**
	 * Without the lifecycle frame wired, the row is built unmarked rather than failing.
	 *
	 * @return void
	 */
	public function testAnUnwiredFrameLeavesTheRowUnmarked(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		$mapper = new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);

		$trail = $mapper->buildEntry(
			change: new AuditedChange(old: $this->object(uuid: 'u-7', status: 'closed'), new: $this->object(uuid: 'u-7', status: 'open'))
		);

		$this->assertArrayNotHasKey('transitionKind', (array)$trail->getChanged());
	}//end testAnUnwiredFrameLeavesTheRowUnmarked()
}//end class
