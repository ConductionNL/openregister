<?php

/**
 * The Processes lifecycle listener reaches the handoff engine through the Integrations port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\Integrations\LifecycleHandoffsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface;
use OCA\OpenRegister\Listener\HandoffLifecycleListener;
use OCA\OpenRegister\Service\Handoff\HandoffService;
use OCA\OpenRegister\Service\Handoff\HandoffServiceInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins the lifecycle-handoffs port: its methods, its implementation, its binding and its caller.
 */
final class LifecycleHandoffsPortTest extends TestCase {

	public function testThePortListsAndRunsDeclaredHandoffs(): void {
		$methods = get_class_methods(LifecycleHandoffsInterface::class);
		sort($methods);

		$this->assertSame(['declaredHandoffs', 'execute', 'handoff'], $methods);
		$this->assertTrue(is_subclass_of(LifecycleHandoffsInterface::class, ObjectHandoffInterface::class));
	}

	public function testTheHandoffServiceIsBoundToThePort(): void {
		$this->assertTrue(is_subclass_of(HandoffServiceInterface::class, LifecycleHandoffsInterface::class));
		$this->assertTrue(is_subclass_of(HandoffService::class, LifecycleHandoffsInterface::class));
		$this->assertSame(HandoffService::class, IntegrationWiring::bindings()[LifecycleHandoffsInterface::class]);
	}

	public function testTheLifecycleListenerTypesAgainstThePort(): void {
		$parameter = (new ReflectionMethod(HandoffLifecycleListener::class, '__construct'))->getParameters()[0];

		$this->assertSame('handoffService', $parameter->getName());
		$this->assertSame(LifecycleHandoffsInterface::class, (string)$parameter->getType());
	}
}//end class
