<?php

/**
 * The Core access ports (access, property access, grants, reach, reveal, request security).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\AnonymousRedactionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestSecurityInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AnonymousEnvelope;
use OCA\OpenRegister\Service\Rbac\AnonymousEnvelopeInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrants;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolverInterface;
use OCA\OpenRegister\Service\SecurityService;
use OCA\OpenRegister\Service\InboundAuthRateLimitInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each port is implemented by one Core class and resolves to the same shared
 * instance as that class's existing interface.
 */
final class AccessPortsBindingTest extends TestCase {

	/**
	 * Port => the class that implements it, and an existing alias of that class (or null).
	 *
	 * @return array<string, array{0: class-string, 1: class-string, 2: class-string|null}>
	 */
	public static function ports(): array {
		return [
			'access'           => [ObjectAccessInterface::class, PermissionHandler::class, PermissionHandlerInterface::class],
			'property access'  => [PropertyAccessInterface::class, PropertyRbacHandler::class, PropertyRbacHandlerInterface::class],
			'grants'           => [ObjectGrantsInterface::class, ObjectGrants::class, null],
			'viewer reach'     => [ViewerReachInterface::class, ViewerReachResolver::class, ViewerReachResolverInterface::class],
			'anonymous redaction' => [AnonymousRedactionInterface::class, AnonymousEnvelope::class, AnonymousEnvelopeInterface::class],
			'reveal'           => [RevealInterface::class, ExplicitReveal::class, ExplicitRevealInterface::class],
			'request security' => [RequestSecurityInterface::class, SecurityService::class, InboundAuthRateLimitInterface::class],
		];
	}

	#[DataProvider('ports')]
	public function testThePortIsImplementedAndBoundToItsCoreClass(string $port, string $class, ?string $existing): void {
		$this->assertTrue(is_subclass_of($class, $port), $class . ' implements ' . $port);
		$this->assertSame($class, CoreServiceBindings::BINDINGS[$port] ?? null);
		if ($existing !== null) {
			$this->assertSame(CoreServiceBindings::BINDINGS[$existing], CoreServiceBindings::BINDINGS[$port]);
		}
	}

	public function testTheRevealStaticsAnswerThroughTheBoundInstanceAsThroughTheClass(): void {
		$port = new ExplicitReveal();

		$this->assertSame(ExplicitReveal::explicitProperties(schema: null), $port->explicitProperties(schema: null));
		$this->assertSame(ExplicitReveal::maskAll(schema: null, object: ['a' => 1]), $port->maskAll(schema: null, object: ['a' => 1]));
		$this->assertSame(ExplicitReveal::maskChanges(schema: null, changed: ['a' => ['old' => 1, 'new' => 2]]), $port->maskChanges(schema: null, changed: ['a' => ['old' => 1, 'new' => 2]]));
	}
}
