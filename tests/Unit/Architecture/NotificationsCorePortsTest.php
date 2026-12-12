<?php

/**
 * Notifications reaches Core's schema-reference resolution and its admission rule through ports.
 *
 * Each Core class implements its port in lib/Kernel/Contracts/Core, CoreServiceBindings binds
 * the port to it (a missing binding is a 500 at the first request, which no unit test of the
 * callers sees), the port's constant is the class's literal, and the Notifications callers name
 * the port, not the class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UnconditionalAdmissionInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 */
final class NotificationsCorePortsTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * Core class => its port.
	 *
	 * @var array<class-string, class-string>
	 */
	private const PORTS = [
		RelationCascadeHandler::class => SchemaReferenceResolverInterface::class,
		ObjectScopeResolver::class => UnconditionalAdmissionInterface::class,
	];

	/**
	 * Notifications caller => the Core class it no longer names.
	 *
	 * @var array<string, string>
	 */
	private const CALLERS = [
		'Service/Notification/ReferenceLookupServices.php' => 'RelationCascadeHandler',
		'Service/Notification/ReferencedAddressNotifier.php' => 'RelationCascadeHandler',
		'Service/Interaction/WatcherService.php' => 'ObjectScopeResolver',
	];

	/**
	 * Each Core class implements its port.
	 *
	 * @return void
	 */
	public function testEveryClassImplementsItsPort(): void {
		foreach (self::PORTS as $class => $port) {
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($port), $class . ' implements ' . $port);
		}
	}//end testEveryClassImplementsItsPort()

	/**
	 * Core's own map binds each port to its class.
	 *
	 * @return void
	 */
	public function testEveryPortIsBoundInCoresMap(): void {
		foreach (self::PORTS as $class => $port) {
			$this->assertSame($class, CoreServiceBindings::BINDINGS[$port] ?? null, $port . ' is bound');
		}
	}//end testEveryPortIsBoundInCoresMap()

	/**
	 * The port's system scope is today's literal, the one the class keeps.
	 *
	 * @return void
	 */
	public function testTheSystemScopeIsTheClassLiteral(): void {
		$this->assertSame(['_rbac' => false, '_multitenancy' => false], SchemaReferenceResolverInterface::SYSTEM_SCOPE);
		$this->assertSame(RelationCascadeHandler::SYSTEM_SCOPE, SchemaReferenceResolverInterface::SYSTEM_SCOPE);
	}//end testTheSystemScopeIsTheClassLiteral()

	/**
	 * The Notifications callers name the port, never the Core class.
	 *
	 * @return void
	 */
	public function testTheCallersNameThePortOnly(): void {
		foreach (self::CALLERS as $path => $class) {
			$code = (string) file_get_contents(self::LIB . '/' . $path);
			$this->assertDoesNotMatchRegularExpression('/\b' . $class . '\b/', $code, $path . ' names ' . $class);
		}
	}//end testTheCallersNameThePortOnly()
}//end class
