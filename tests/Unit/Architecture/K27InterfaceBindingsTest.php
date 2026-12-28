<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\MdiIconSvg;
use OCA\OpenRegister\Kernel\Contracts\Core\MdiIconSvgInterface;
use PHPUnit\Framework\TestCase;

/**
 * Lane K27: every interface it introduced is bound in its component's
 * registrar map, to a class that implements it, and the outside caller
 * names only the interface.
 */
final class K27InterfaceBindingsTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib';

	public function testMdiIconSvgInterfaceIsBoundInTheCoreMap(): void {
		$this->assertArrayHasKey(MdiIconSvgInterface::class, CoreServiceBindings::bindings());
		$this->assertSame(MdiIconSvg::class, CoreServiceBindings::bindings()[MdiIconSvgInterface::class]);
	}

	public function testMdiIconSvgImplementsItsInterface(): void {
		$this->assertTrue(is_subclass_of(MdiIconSvg::class, MdiIconSvgInterface::class));
	}

	public function testIconControllerNamesOnlyTheInterface(): void {
		$source = (string) file_get_contents(self::LIB . '/Controller/IconController.php');
		$this->assertDoesNotMatchRegularExpression('/\bMdiIconSvg\b/', $source);
		$this->assertStringContainsString('MdiIconSvgInterface', $source);
	}
}
