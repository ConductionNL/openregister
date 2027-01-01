<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Twig;

use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\MappingServiceInterface;
use OCA\OpenRegister\Twig\MappingExtension;
use OCA\OpenRegister\Twig\MappingRuntime;
use OCA\OpenRegister\Twig\MappingTwigInstaller;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * MappingTwigInstaller::installOn: a Twig environment it touched knows the mapping
 * extension and can build the mapping runtime.
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */
final class MappingTwigInstallerTest extends TestCase {

	public function testAnInstalledEnvironmentHasTheMappingExtensionAndRuntime(): void {
		$twig = new Environment(new ArrayLoader([]));
		$this->assertFalse($twig->hasExtension(MappingExtension::class));

		(new MappingTwigInstaller($this->createMock(MappingServiceInterface::class), $this->createMock(MappingMapperInterface::class)))->installOn($twig);

		$this->assertTrue($twig->hasExtension(MappingExtension::class));
		$this->assertInstanceOf(MappingRuntime::class, $twig->getRuntime(MappingRuntime::class));
	}//end testAnInstalledEnvironmentHasTheMappingExtensionAndRuntime()
}//end class
