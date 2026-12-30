<?php

/**
 * Unit test for LifecycleCreate: what a create of an object under a lifecycle declaration reads,
 * fills and refuses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Listener\LifecycleCreate;
use OCA\OpenRegister\Listener\LifecycleDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for LifecycleCreate.
 */
#[CoversClass(LifecycleCreate::class)]
class LifecycleCreateTest extends TestCase {

	/**
	 * A create of an object holding the given data, under the given lifecycle annotation.
	 *
	 * @param array<string, mixed> $data       The object's data.
	 * @param array<string, mixed> $annotation The schema's lifecycle annotation.
	 *
	 * @return array{0: LifecycleCreate, 1: ObjectCreatingEvent, 2: ObjectEntity}
	 */
	private function create(array $data, array $annotation): array {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		$event = new ObjectCreatingEvent($entity);

		$declaration = new LifecycleDeclaration(schema: new Schema(), annotation: $annotation);

		return [new LifecycleCreate(event: $event, declaration: $declaration), $event, $entity];
	}//end create()

	/**
	 * The create exposes the object being created and its data.
	 *
	 * @return void
	 */
	public function testItExposesTheObjectAndItsData(): void {
		[$create, , $entity] = $this->create(data: ['status' => 'open'], annotation: ['field' => 'status']);

		$this->assertSame($entity, $create->object());
		$this->assertSame('open', $create->data()['status']);
	}//end testItExposesTheObjectAndItsData()

	/**
	 * An initial state is declared only when the annotation names a field and an `initial` key.
	 *
	 * @return void
	 */
	public function testAnInitialStateNeedsAFieldAndAnInitialKey(): void {
		$full = $this->create(data: [], annotation: ['field' => 'status', 'initial' => 'draft']);
		$this->assertTrue($full[0]->declaresInitial());

		$noInitial = $this->create(data: [], annotation: ['field' => 'status']);
		$this->assertFalse($noInitial[0]->declaresInitial());

		$noField = $this->create(data: [], annotation: ['initial' => 'draft']);
		$this->assertFalse($noField[0]->declaresInitial());
	}//end testAnInitialStateNeedsAFieldAndAnInitialKey()

	/**
	 * A value the caller set counts as chosen; null and the empty string do not.
	 *
	 * @return void
	 */
	public function testAnEmptyValueIsNoChoice(): void {
		$set = $this->create(data: ['status' => 'review'], annotation: ['field' => 'status']);
		$this->assertSame('review', $set[0]->chosen());
		$this->assertTrue($set[0]->hasChosen());

		$empty = $this->create(data: ['status' => ''], annotation: ['field' => 'status']);
		$this->assertFalse($empty[0]->hasChosen());

		$absent = $this->create(data: [], annotation: ['field' => 'status']);
		$this->assertNull($absent[0]->chosen());
		$this->assertFalse($absent[0]->hasChosen());
	}//end testAnEmptyValueIsNoChoice()

	/**
	 * Filling writes the initial state to the lifecycle field and keeps the other data.
	 *
	 * @return void
	 */
	public function testFillWritesTheInitialStateAndKeepsTheOtherData(): void {
		[$create, , $entity] = $this->create(data: ['title' => 'Permit'], annotation: ['field' => 'status']);

		$create->fill(initial: 'draft');

		$this->assertSame('draft', $entity->getObject()['status']);
		$this->assertSame('Permit', $entity->getObject()['title']);
	}//end testFillWritesTheInitialStateAndKeepsTheOtherData()

	/**
	 * An initial state that did not resolve fills nothing.
	 *
	 * @return void
	 */
	public function testAnUnresolvedInitialStateFillsNothing(): void {
		[$create, , $entity] = $this->create(data: ['title' => 'Permit'], annotation: ['field' => 'status']);

		$create->fill(initial: null);
		$create->fill(initial: '');

		$this->assertSame('Permit', $entity->getObject()['title']);
		$this->assertArrayNotHasKey('status', $entity->getObject());
	}//end testAnUnresolvedInitialStateFillsNothing()

	/**
	 * Refusing stamps the structured error on the event and stops its propagation.
	 *
	 * @return void
	 */
	public function testRefusingStampsTheErrorAndStopsThePropagation(): void {
		[$create, $event] = $this->create(data: [], annotation: ['field' => 'status']);
		$this->assertFalse($event->isPropagationStopped());

		$create->refuse(error: ['code' => 'lifecycle_initial_refused']);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['code' => 'lifecycle_initial_refused'], $event->getErrors());
	}//end testRefusingStampsTheErrorAndStopsThePropagation()
}//end class
