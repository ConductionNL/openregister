<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\WorkflowEngine;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\WorkflowEngine\RegisterObjectEntity;
use OCA\OpenRegister\WorkflowEngine\RunFlowOperation;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * How the OpenRegister object appears in Nextcloud's Flow rules: its name, icon, the three
 * events a rule can start on, that every user may use it, and the operation bound to it.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class RegisterObjectEntityIdentityTest extends TestCase {

	private function entity(): RegisterObjectEntity {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/'.$app.'/img/'.$image);
		return new RegisterObjectEntity($l10n, $urls);
	}//end entity()

	public function testTheEntityIsATranslatedOpenRegisterObjectWithTheFilesIcon(): void {
		$entity = $this->entity();
		$this->assertSame('nl:OpenRegister object', $entity->getName());
		$this->assertSame('/core/img/categories/files.svg', $entity->getIcon());
	}//end testTheEntityIsATranslatedOpenRegisterObjectWithTheFilesIcon()

	public function testARuleCanStartOnCreateUpdateAndDelete(): void {
		$events = $this->entity()->getEvents();
		$this->assertSame(
			[ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class],
			array_map(static fn ($event): string => $event->getEventName(), $events)
		);
		$this->assertSame(
			['nl:OpenRegister object created', 'nl:OpenRegister object updated', 'nl:OpenRegister object deleted'],
			array_map(static fn ($event): string => $event->getDisplayName(), $events)
		);
	}//end testARuleCanStartOnCreateUpdateAndDelete()

	public function testEveryUserMayUseTheEntity(): void {
		$this->assertTrue($this->entity()->isLegitimatedForUserId('ann'));
		$this->assertTrue($this->entity()->isLegitimatedForUserId(''));
	}//end testEveryUserMayUseTheEntity()

	public function testTheRunFlowOperationIsBoundToTheObjectEntity(): void {
		$operation = (new \ReflectionClass(RunFlowOperation::class))->newInstanceWithoutConstructor();
		$this->assertSame(RegisterObjectEntity::class, $operation->getEntityId());
	}//end testTheRunFlowOperationIsBoundToTheObjectEntity()
}//end class
