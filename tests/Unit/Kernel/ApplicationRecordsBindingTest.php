<?php

/**
 * ApplicationRecordsInterface is answered by the application mapper, bound in Configuration's map.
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

use OCA\OpenRegister\Db\ApplicationMapper;
use OCA\OpenRegister\Db\ApplicationMapperInterface;
use OCA\OpenRegister\Db\ConfigurationMapperBindings;
use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ApplicationRecordsInterface;
use OCA\OpenRegister\Mcp\Tool\ApplicationTool;
use PHPUnit\Framework\TestCase;

/**
 * The MCP application tool asks the Integrations port; Configuration's mapper answers it.
 */
final class ApplicationRecordsBindingTest extends TestCase {

	public function testThePortAndTheMapperInterfaceResolveToTheSameMapper(): void {
		$this->assertSame(ApplicationMapper::class, ConfigurationMapperBindings::BINDINGS[ApplicationRecordsInterface::class] ?? null);
		$this->assertSame(ApplicationMapper::class, ConfigurationMapperBindings::BINDINGS[ApplicationMapperInterface::class] ?? null);
	}

	public function testTheMapperInterfaceExtendsThePort(): void {
		$this->assertTrue(is_subclass_of(ApplicationMapperInterface::class, ApplicationRecordsInterface::class));
		$this->assertTrue(is_subclass_of(ApplicationMapper::class, ApplicationRecordsInterface::class));
	}

	public function testThePortListsWhatTheToolUses(): void {
		$methods = array_map(static fn (\ReflectionMethod $m): string => $m->getName(), (new \ReflectionClass(ApplicationRecordsInterface::class))->getMethods());
		sort($methods);

		$this->assertSame(['countAll', 'createFromArray', 'delete', 'findAllBy', 'findByUuid', 'update'], $methods);
	}

	public function testTheMapperInterfaceKeepsEveryMethodItHad(): void {
		$methods = array_map(static fn (\ReflectionMethod $m): string => $m->getName(), (new \ReflectionClass(ApplicationMapperInterface::class))->getMethods());
		sort($methods);

		$this->assertSame(
			['countAll', 'createFromArray', 'delete', 'find', 'findAll', 'findAllBy', 'findByUuid', 'insert', 'update', 'updateFromArray'],
			$methods
		);
	}

	public function testThePortReturnsTheKernelApplication(): void {
		foreach (['findByUuid', 'createFromArray'] as $method) {
			$this->assertSame(ApplicationInterface::class, (string) (new \ReflectionMethod(ApplicationRecordsInterface::class, $method))->getReturnType());
		}
	}

	public function testTheToolTypesThePort(): void {
		$parameter = (new \ReflectionMethod(ApplicationTool::class, '__construct'))->getParameters()[1];

		$this->assertSame('applicationMapper', $parameter->getName());
		$this->assertSame(ApplicationRecordsInterface::class, (string) $parameter->getType());
	}
}//end class
