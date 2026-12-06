<?php

/**
 * BrokerTokenBindingTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Credential\BrokerTokenBinding}:
 * a token is bound only to a method and a path together, and the digest of the
 * binding ignores method case and a leading slash.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\BrokerTokenBinding;
use PHPUnit\Framework\TestCase;

/**
 * Binding state and digest of a broker token.
 */
final class BrokerTokenBindingTest extends TestCase {

	/**
	 * Only a method and a path together bind the token.
	 *
	 * @return void
	 */
	public function testIsBound(): void {
		$this->assertTrue((new BrokerTokenBinding(method: 'POST', path: '/api/objects'))->isBound());
		$this->assertFalse((new BrokerTokenBinding(method: 'POST'))->isBound());
		$this->assertFalse((new BrokerTokenBinding(path: '/api/objects'))->isBound());
		$this->assertFalse((new BrokerTokenBinding())->isBound());
	}//end testIsBound()

	/**
	 * The digest is sha256 of `METHOD /path`, the same for any method case or leading slash.
	 *
	 * @return void
	 */
	public function testDigestNormalisesMethodAndPath(): void {
		$digest = (new BrokerTokenBinding(method: 'POST', path: '/api/objects'))->digest();

		$this->assertSame(hash('sha256', 'POST /api/objects'), $digest);
		$this->assertSame($digest, (new BrokerTokenBinding(method: 'post', path: 'api/objects'))->digest());
		$this->assertSame($digest, (new BrokerTokenBinding(method: 'Post', path: '//api/objects'))->digest());
		$this->assertNotSame($digest, (new BrokerTokenBinding(method: 'GET', path: '/api/objects'))->digest());
		$this->assertNotSame($digest, (new BrokerTokenBinding(method: 'POST', path: '/api/objects/1'))->digest());
	}//end testDigestNormalisesMethodAndPath()
}//end class
