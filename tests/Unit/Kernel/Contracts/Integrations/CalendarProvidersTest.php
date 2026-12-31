<?php

/**
 * Unit tests for CalendarProviders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Calendar\RegisterCalendarProvider;
use OCA\OpenRegister\Capabilities\PlatformIntegrations;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarProviders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 */
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarProviders::class)]
#[UsesClass(\OCA\OpenRegister\Capabilities\PlatformIntegrations::class)]
final class CalendarProvidersTest extends TestCase {

	/**
	 * The constant is the register calendar provider's class name.
	 *
	 * @return void
	 */
	public function testRegisterIsTheRegisterCalendarProviderClass(): void {
		self::assertSame(expected: RegisterCalendarProvider::class, actual: CalendarProviders::REGISTER);
	}//end testRegisterIsTheRegisterCalendarProviderClass()

	/**
	 * The platform integration catalogue names that provider as its CalDAV backend, through the Integrations contract, and reports it on.
	 *
	 * @return void
	 */
	public function testTheCatalogueNamesTheRegisterCalendarProvider(): void {
		self::assertSame(expected: RegisterCalendarProvider::class, actual: PlatformIntegrations::IMPLEMENTATIONS['caldav-backend']);
		self::assertTrue(condition: PlatformIntegrations::switches()['caldav-backend']);
	}//end testTheCatalogueNamesTheRegisterCalendarProvider()

	/**
	 * The holder cannot be instantiated.
	 *
	 * @return void
	 */
	public function testTheHolderIsNotInstantiable(): void {
		self::assertFalse(condition: (new ReflectionClass(CalendarProviders::class))->isInstantiable());
	}//end testTheHolderIsNotInstantiable()
}//end class
