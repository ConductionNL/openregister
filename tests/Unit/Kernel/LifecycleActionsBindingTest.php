<?php

/**
 * LifecycleActionsInterface is answered by the lifecycle transition engine.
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
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\LifecycleActionsInterface;
use OCA\OpenRegister\Service\Flow\FlowRegistrar;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use PHPUnit\Framework\TestCase;

/**
 * A consuming app asks the port; the engine behind the transitions endpoint answers it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-consuming-app-asks-which-moves-an-object-may-make
 */
final class LifecycleActionsBindingTest extends TestCase {

	public function testTheProcessesRegistrarBindsThePortToTheEngine(): void {
		$this->assertSame(TransitionEngine::class, FlowRegistrar::bindings()[LifecycleActionsInterface::class] ?? null);
	}

	public function testTheEngineImplementsThePort(): void {
		$this->assertTrue(is_subclass_of(TransitionEngine::class, LifecycleActionsInterface::class));
	}

	public function testThePortAnswersForAnObjectId(): void {
		$method = new \ReflectionMethod(LifecycleActionsInterface::class, 'availableActions');
		$params = array_map(static fn (\ReflectionParameter $p): string => $p->getName(), $method->getParameters());

		$this->assertSame(['objectId'], $params);
		$this->assertSame('array', (string) $method->getReturnType());
	}
}//end class
