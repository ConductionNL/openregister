<?php

/**
 * Unit tests for BulkActionRegistrationListener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\BulkAction\ApplyRuleActionInterface;
use OCA\OpenRegister\BulkAction\AssignActionInterface;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\BulkAction\RestorePriorValuesActionInterface;
use OCA\OpenRegister\BulkAction\RunActionActionInterface;
use OCA\OpenRegister\BulkAction\SelectionExportActionInterface;
use OCA\OpenRegister\BulkAction\SetPropertiesActionInterface;
use OCA\OpenRegister\BulkAction\TransitionActionInterface;
use OCA\OpenRegister\Event\BulkActionRegistrationEvent;
use OCA\OpenRegister\Kernel\Contracts\Processes\WholeSetExportActionInterface;
use OCA\OpenRegister\Listener\BulkActionRegistrationListener;
use OCA\OpenRegister\Listener\Support\BulkEditActions;
use OCA\OpenRegister\Listener\Support\BulkSetActions;
use OCA\OpenRegister\Service\BulkActionRegistryInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The built-in bulk actions are registered in order, unbound ones skipped, a refusal logged.
 */
class BulkActionRegistrationListenerTest extends TestCase {

	/**
	 * Every bound action is registered once, in the fixed registration order.
	 *
	 * @return void
	 */
	public function testRegistersEveryBoundActionInOrder(): void {
		$ids      = [];
		$registry = $this->registryRecording(ids: $ids);

		$this->listener(withOptional: true)->handle(new BulkActionRegistrationEvent(registry: $registry));

		self::assertSame(
			expected: ['set-properties', 'assign', 'apply-rule', 'export-whole-set', 'export-selection', 'restore', 'run-action', 'transition'],
			actual: $ids
		);
	}//end testRegistersEveryBoundActionInOrder()

	/**
	 * An optional action that is not bound is skipped, the rest keep their order.
	 *
	 * @return void
	 */
	public function testSkipsUnboundOptionalActions(): void {
		$ids      = [];
		$registry = $this->registryRecording(ids: $ids);

		$this->listener(withOptional: false)->handle(new BulkActionRegistrationEvent(registry: $registry));

		self::assertSame(expected: ['set-properties', 'assign', 'apply-rule', 'export-whole-set', 'restore', 'run-action'], actual: $ids);
	}//end testSkipsUnboundOptionalActions()

	/**
	 * A refused action is logged with its id and the others are still registered.
	 *
	 * @return void
	 */
	public function testARefusedActionIsLoggedAndTheRestRegistered(): void {
		$ids      = [];
		$registry = $this->createMock(originalClassName: BulkActionRegistryInterface::class);
		$registry->method('register')->willReturnCallback(
			static function (BulkActionInterface $action) use (&$ids): void {
				if ($action->getId() === 'assign') {
					throw new RuntimeException('duplicate id');
				}

				$ids[] = $action->getId();
			}
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::anything(),
			['action' => 'assign', 'error' => 'duplicate id']
		);

		$this->listener(withOptional: false, logger: $logger)->handle(new BulkActionRegistrationEvent(registry: $registry));

		self::assertSame(expected: ['set-properties', 'apply-rule', 'export-whole-set', 'restore', 'run-action'], actual: $ids);
	}//end testARefusedActionIsLoggedAndTheRestRegistered()

	/**
	 * Another event registers nothing.
	 *
	 * @return void
	 */
	public function testIgnoresOtherEvents(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$this->listener(withOptional: true, logger: $logger)->handle(new Event());
		self::assertTrue(condition: true);
	}//end testIgnoresOtherEvents()

	/**
	 * A registry double that records the ids it is given.
	 *
	 * @param array<int, string> $ids The recorded ids, by reference.
	 *
	 * @return BulkActionRegistryInterface
	 */
	private function registryRecording(array &$ids): BulkActionRegistryInterface {
		$registry = $this->createMock(originalClassName: BulkActionRegistryInterface::class);
		$registry->method('register')->willReturnCallback(
			static function (BulkActionInterface $action) use (&$ids): void {
				$ids[] = $action->getId();
			}
		);

		return $registry;
	}//end registryRecording()

	/**
	 * The listener over action doubles, with or without the two optional actions bound.
	 *
	 * @param boolean              $withOptional Whether the selection export and transition actions are bound.
	 * @param LoggerInterface|null $logger       The logger.
	 *
	 * @return BulkActionRegistrationListener
	 */
	private function listener(bool $withOptional, ?LoggerInterface $logger=null): BulkActionRegistrationListener {
		$editing = new BulkEditActions(
			setProperties: $this->action(interface: SetPropertiesActionInterface::class, id: 'set-properties'),
			assign: $this->action(interface: AssignActionInterface::class, id: 'assign'),
			applyRule: $this->action(interface: ApplyRuleActionInterface::class, id: 'apply-rule'),
			transition: ($withOptional === true) ? $this->action(interface: TransitionActionInterface::class, id: 'transition') : null
		);
		$sets    = new BulkSetActions(
			exportWholeSet: $this->action(interface: WholeSetExportActionInterface::class, id: 'export-whole-set'),
			restore: $this->action(interface: RestorePriorValuesActionInterface::class, id: 'restore'),
			runAction: $this->action(interface: RunActionActionInterface::class, id: 'run-action'),
			exportSelection: ($withOptional === true) ? $this->action(interface: SelectionExportActionInterface::class, id: 'export-selection') : null
		);

		return new BulkActionRegistrationListener(
			editing: $editing,
			sets: $sets,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * An action double of the given interface answering the given id.
	 *
	 * @param class-string $interface The action interface.
	 * @param string       $id        The action id.
	 *
	 * @return mixed
	 */
	private function action(string $interface, string $id): mixed {
		$action = $this->createMock(originalClassName: $interface);
		$action->method('getId')->willReturn($id);

		return $action;
	}//end action()
}//end class
