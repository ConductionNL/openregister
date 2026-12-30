<?php

/**
 * The snapshot-event table WebhookEventListener reads from webhook-snapshot-events.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\WebhookEventListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins webhook-snapshot-events.json: every entry names a real event class
 * with the getter it is read through, and every object type is used for all
 * its actions.
 */
class WebhookSnapshotEventsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	private function events(): array {
		$file = dirname((new ReflectionClass(WebhookEventListener::class))->getFileName()) . '/webhook-snapshot-events.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}//end events()

	/**
	 * Every key is an Event class that has the getter its entry names.
	 *
	 * @return void
	 */
	public function testEveryEntryIsAnEventWithItsGetter(): void {
		foreach ($this->events() as $class => [$objectType, $action, $getter]) {
			$this->assertTrue(condition: is_subclass_of($class, Event::class), message: $class . ' is not an Event');
			$this->assertTrue(condition: method_exists($class, $getter), message: $class . ' has no ' . $getter);
			$this->assertMatchesRegularExpression(pattern: '/^[a-z]+$/', string: $objectType . $action);
		}
	}//end testEveryEntryIsAnEventWithItsGetter()

	/**
	 * The thirty events the class constant listed, by object type and action.
	 *
	 * @return void
	 */
	public function testObjectTypesAndActions(): void {
		$byType = [];
		foreach ($this->events() as [$objectType, $action]) {
			$byType[$objectType][] = $action;
		}

		$crud = ['created', 'updated', 'deleted'];
		$this->assertSame(
			expected: [
				'object'        => ['deleting', 'locked', 'unlocked'],
				'register'      => $crud,
				'schema'        => $crud,
				'application'   => $crud,
				'agent'         => $crud,
				'source'        => $crud,
				'configuration' => $crud,
				'view'          => $crud,
				'conversation'  => $crud,
				'organisation'  => $crud,
			],
			actual: $byType
		);
	}//end testObjectTypesAndActions()
}//end class
