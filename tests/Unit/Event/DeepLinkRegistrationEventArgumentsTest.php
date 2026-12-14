<?php

/**
 * DeepLinkRegistrationEvent::register() keeps every released way of calling it.
 *
 * Consuming apps call register() by position, by name or mixed; the method now
 * takes those through one variadic and hands them to the registration's own
 * constructor. These tests pin that each form still builds the same
 * registration, that a built registration is accepted as is, and that a wrong
 * call still fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use ArgumentCountError;
use Error;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Event\DeepLinkCollectorInterface;
use OCA\OpenRegister\Event\DeepLinkRegistrationEvent;
use PHPUnit\Framework\TestCase;

final class DeepLinkRegistrationEventArgumentsTest extends TestCase {

	/**
	 * The registrations the event handed to its collector.
	 *
	 * @var list<DeepLinkRegistration>
	 */
	private array $added = [];

	/**
	 * An event whose collector records what it is given.
	 *
	 * @return DeepLinkRegistrationEvent The event.
	 */
	private function event(): DeepLinkRegistrationEvent {
		$collector = $this->createMock(DeepLinkCollectorInterface::class);
		$collector->method('add')->willReturnCallback(
			function (DeepLinkRegistration $registration): void {
				$this->added[] = $registration;
			}
		);

		return new DeepLinkRegistrationEvent($collector);
	}

	/**
	 * The full registration every form below describes.
	 *
	 * @return DeepLinkRegistration The registration.
	 */
	private static function full(): DeepLinkRegistration {
		return new DeepLinkRegistration(
			appId: 'dossiq',
			registerSlug: 'cases',
			schemaSlug: 'case',
			urlTemplate: '/apps/dossiq/#/cases/{uuid}',
			icon: 'icon-case',
			displayName: 'Dossiq',
			taskUrlTemplate: '/apps/dossiq/#/tasks/{uuid}'
		);
	}

	public function testPositionalArgumentsBuildTheRegistration(): void {
		$this->event()->register('dossiq', 'cases', 'case', '/apps/dossiq/#/cases/{uuid}', 'icon-case', 'Dossiq', '/apps/dossiq/#/tasks/{uuid}');

		$this->assertEquals([self::full()], $this->added);
	}

	public function testNamedArgumentsInAnyOrderBuildTheRegistration(): void {
		$this->event()->register(
			taskUrlTemplate: '/apps/dossiq/#/tasks/{uuid}',
			schemaSlug: 'case',
			appId: 'dossiq',
			urlTemplate: '/apps/dossiq/#/cases/{uuid}',
			registerSlug: 'cases',
			displayName: 'Dossiq',
			icon: 'icon-case'
		);

		$this->assertEquals([self::full()], $this->added);
	}

	public function testMixedArgumentsSkipOptionalOnes(): void {
		$this->event()->register('dossiq', 'cases', 'case', '/apps/dossiq/#/cases/{uuid}', displayName: 'Dossiq');

		$this->assertEquals(
			[new DeepLinkRegistration('dossiq', 'cases', 'case', '/apps/dossiq/#/cases/{uuid}', '', 'Dossiq', null)],
			$this->added
		);
	}

	public function testABuiltRegistrationIsAddedAsIs(): void {
		$registration = self::full();

		$this->event()->register($registration);

		$this->assertSame([$registration], $this->added);
	}

	public function testABuiltRegistrationTakesNoFurtherArguments(): void {
		$this->expectException(ArgumentCountError::class);

		$this->event()->register(self::full(), 'cases');
	}

	public function testMissingRequiredArgumentStillFails(): void {
		$this->expectException(ArgumentCountError::class);

		$this->event()->register('dossiq', 'cases', 'case');
	}

	public function testUnknownNamedArgumentStillFails(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Unknown named parameter $colour');

		$this->event()->register('dossiq', 'cases', 'case', '/apps/dossiq/#/cases/{uuid}', colour: 'blue');
	}
}//end class
