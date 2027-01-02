<?php

/**
 * The write platform reads the instance-wide write cap, and falls back to 1000 when it is unset or below 1.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCP\IAppConfig;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see ObjectWritePlatform::defaultWriteCap()}.
 */
class ObjectWritePlatformWriteCapTest extends TestCase {

	public function testTheCapIsReadFromTheAppConfigKeyWithTheDefaultAsFallback(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueInt')
			->with('openregister', 'flowObjectWriteMaxWrites', 1000)
			->willReturn(250);

		$platform = new ObjectWritePlatform(userManager: $this->createMock(IUserManager::class), appConfig: $config);

		$this->assertSame(250, $platform->defaultWriteCap());
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function capsBelowOne(): array {
		return ['zero' => [0], 'negative' => [-5]];
	}

	#[DataProvider('capsBelowOne')]
	public function testACapBelowOneFallsBackToTheDefault(int $configured): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturn($configured);

		$platform = new ObjectWritePlatform(userManager: $this->createMock(IUserManager::class), appConfig: $config);

		$this->assertSame(1000, $platform->defaultWriteCap());
	}
}//end class
