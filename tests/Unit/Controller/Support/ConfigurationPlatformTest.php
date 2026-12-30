<?php

/**
 * ConfigurationPlatform: the platform services of the configuration API.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Error;
use OCA\OpenRegister\Controller\Support\ConfigurationPlatform;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands the controller the very app manager it was built with and cannot be repointed.
 */
#[CoversClass(ConfigurationPlatform::class)]
final class ConfigurationPlatformTest extends TestCase {

	/**
	 * The bundle returns the same app manager it was given.
	 *
	 * @return void
	 */
	public function testItHoldsTheAppManager(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);

		$platform = new ConfigurationPlatform(appManager: $appManager);

		$this->assertSame(expected: $appManager, actual: $platform->appManager);
	}//end testItHoldsTheAppManager()

	/**
	 * The app manager cannot be replaced after the bundle is built.
	 *
	 * @return void
	 */
	public function testTheAppManagerCannotBeReplaced(): void {
		$platform = new ConfigurationPlatform(appManager: $this->createMock(originalClassName: IAppManager::class));

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$platform->appManager = $this->createMock(originalClassName: IAppManager::class);
	}//end testTheAppManagerCannotBeReplaced()
}//end class
