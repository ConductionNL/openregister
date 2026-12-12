<?php

/**
 * OpenConnectorHttpProvider::failed(): each connector failure cause becomes
 * the lookup flags the degrade evaluator reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenConnectorHttpProvider::class)]
final class OpenConnectorHttpProviderFailedTest extends TestCase {

	/**
	 * Cause => [appInstalled, configured, answered, refused].
	 *
	 * @return array<string, array{0: string, 1: array<int, bool>}>
	 */
	public static function causes(): array {
		return [
			'connector down'        => [ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, [false, true, false, false]],
			'source missing'        => [ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, [true, false, false, false]],
			'register refused us'   => [ProviderUnavailableException::CAUSE_PROVIDER_AUTH, [true, true, true, true]],
			'upstream down'         => [ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, [true, true, false, false]],
		];

	}//end causes()

	#[DataProvider('causes')]
	public function testACauseBecomesItsFlags(string $cause, array $flags): void {
		$this->assertSame(
			[
				'key'          => 'kvk-12345678',
				'appInstalled' => $flags[0],
				'configured'   => $flags[1],
				'answered'     => $flags[2],
				'refused'      => $flags[3],
				'record'       => null,
			],
			OpenConnectorHttpProvider::failed(key: 'kvk-12345678', cause: $cause)
		);

	}//end testACauseBecomesItsFlags()
}//end class
