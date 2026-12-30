<?php

/**
 * ManifestController: a manifest that passes is_readable() but cannot be read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Service\ManifestService;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ManifestControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A read that fails after the readability check answers 404, not an empty manifest.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ManifestController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ManifestControllerServices::class)]
class ManifestControllerUnreadableFileTest extends TestCase {

	/**
	 * Temporary app folder with a manifest on disk.
	 *
	 * @var string
	 */
	private string $appDir;

	/**
	 * Create the app folder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appDir = sys_get_temp_dir() . '/manifest_ctrl_unreadable_' . uniqid('', true);
		mkdir($this->appDir . '/src', 0755, true);
		file_put_contents($this->appDir . '/src/manifest.json', json_encode(['version' => '1.0.0']));
	}//end setUp()

	/**
	 * Remove the app folder and every override.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		unlink($this->appDir . '/src/manifest.json');
		rmdir($this->appDir . '/src');
		rmdir($this->appDir);
		parent::tearDown();
	}//end tearDown()

	/**
	 * The manifest is readable by permission, the read itself fails: 404 and no enrichment.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswersNotFound(): void {
		$manifestPath = $this->appDir . '/src/manifest.json';
		$read         = [];
		FunctionShadow::override(
			'file_get_contents',
			static function (array $args) use (&$read): bool {
				$read[] = $args[0];
				return false;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appDir);
		$manifestService = $this->createMock(ManifestService::class);
		$manifestService->expects($this->never())->method('getEnrichedManifest');

		$response = ManifestControllerFactory::create(
			$this->createMock(IRequest::class),
			$manifestService,
			$appManager,
			$this->createMock(LoggerInterface::class)
		)->index('myapp');

		$this->assertSame([$manifestPath], $read);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Manifest not found for app "myapp".'], $response->getData());
	}//end testAFailedReadAnswersNotFound()
}//end class
