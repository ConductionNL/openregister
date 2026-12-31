<?php

/**
 * DeclaredProviderLoader: installed apps that cannot be listed declare nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclarationValidator;
use OCA\OpenRegister\Service\Credential\DeclaredProviderLoader;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\DeclaredProviderLoader::class)]
class DeclaredProviderLoaderAppListTest extends TestCase {

	/**
	 * An app manager that throws is logged once and gives no declarations.
	 *
	 * @return void
	 */
	public function testAnUnlistableAppManagerDeclaresNothing(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->expects($this->once())->method('getInstalledApps')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[DeclaredProviderLoader] installed apps could not be listed');

		$loader = new DeclaredProviderLoader($apps, $this->createMock(ProviderCatalogue::class), $this->createMock(DeclarationValidator::class), $logger);

		$this->assertSame([], $loader->all());
		$this->assertNull($loader->get('github'));
	}//end testAnUnlistableAppManagerDeclaresNothing()
}//end class
