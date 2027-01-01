<?php

/**
 * DocumentStyleReader without thematiq's classes.
 *
 * Pins that an enabled thematiq whose service classes cannot be loaded gives
 * no profile and no uploaded logo, without asking the container. Runs in its
 * own process so the thematiq stubs other tests load are absent.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\Export\DocumentStyleReader;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Export\DocumentStyleReader::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class DocumentStyleReaderTailW12Test extends TestCase {

	public function testAnEnabledThematiqWithoutItsStyleServiceGivesNull(): void {
		$this->assertFalse(class_exists(DocumentStyleReader::STYLE_SERVICE));

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('DocumentStyleReader: thematiq is enabled but its DocumentStyleService class is missing.');

		$reader = new DocumentStyleReader($appManager, $container, $logger);

		$this->assertNull($reader->forUser(uid: 'alice'));
	}

	public function testWithoutTheAssetServiceOnlyTheBundledLogoIsTried(): void {
		$this->assertFalse(class_exists(DocumentStyleReader::ASSET_SERVICE));

		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->never())->method('getAppPath');
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');

		$reader = new DocumentStyleReader($appManager, $container, $logger);

		// Not under thematiq's img/, so the bundled-logo fallback refuses it too.
		$this->assertNull($reader->logo(profile: ['logo' => ['url' => '/apps/thematiq/document-style/asset/logo?v=3']]));
	}
}//end class
