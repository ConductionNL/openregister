<?php

/**
 * Only RS* and PS* names have a verifier algorithm.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Service\Consumer\RsaSignatureAlgorithms;
use PHPUnit\Framework\TestCase;

/**
 * Each RS* and PS* name maps to the algorithm of that name; anything else to none.
 *
 * @covers \OCA\OpenRegister\Service\Consumer\RsaSignatureAlgorithms
 */
final class RsaSignatureAlgorithmsTest extends TestCase {

	/**
	 * Every RSA name gets its own algorithm.
	 *
	 * @return void
	 */
	public function testEachRsaNameGetsItsOwnAlgorithm(): void {
		foreach (['RS256', 'RS384', 'RS512', 'PS256', 'PS384', 'PS512'] as $name) {
			$this->assertSame($name, (new RsaSignatureAlgorithms())->named(algorithm: $name)?->name());
		}
	}//end testEachRsaNameGetsItsOwnAlgorithm()

	/**
	 * A symmetric, elliptic-curve or unknown name gets none.
	 *
	 * @return void
	 */
	public function testOtherNamesGetNone(): void {
		foreach (['HS256', 'ES256', 'none', '', 'rs256'] as $name) {
			$this->assertNull((new RsaSignatureAlgorithms())->named(algorithm: $name));
		}
	}//end testOtherNamesGetNone()
}//end class
