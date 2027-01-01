<?php

/**
 * HardeningPolicy: address allowlists for an unknown surface, and an app config that throws.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Kernel\Contracts\AddressAllowlistsInterface;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Hardening\HardeningPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\AddressAllowlist::class)]
class HardeningPolicyAllowlistGapsTest extends TestCase {

	/**
	 * A surface with no allowlist key has no allowlist, and config is not read.
	 *
	 * @return void
	 */
	public function testAnUnknownSurfaceHasNoAllowlist(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('getValueString');

		$this->assertSame([], (new HardeningPolicy($config))->addressAllowlist('webdav'));
	}//end testAnUnknownSurfaceHasNoAllowlist()

	/**
	 * A config read that throws reads as an empty allowlist.
	 *
	 * @return void
	 */
	public function testAThrowingConfigIsAnEmptyAllowlist(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')
			->with('openregister', 'hardening_admin_addresses', '')
			->willThrowException(new RuntimeException('config down'));

		$this->assertSame([], (new HardeningPolicy($config))->addressAllowlist(AddressAllowlistsInterface::ADMIN));
	}//end testAThrowingConfigIsAnEmptyAllowlist()
}//end class
