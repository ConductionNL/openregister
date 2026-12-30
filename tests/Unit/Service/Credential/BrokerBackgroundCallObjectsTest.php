<?php

/**
 * BrokerBackgroundCallObjectsTest — the value objects of a background broker call.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall;
use PHPUnit\Framework\TestCase;

/**
 * Pins what the two objects carry and their defaults.
 */
class BrokerBackgroundCallObjectsTest extends TestCase {
	/**
	 * A caller keeps the credential, the app and the user; by default it names nobody (a system call), and an empty user stays empty.
	 */
	public function testCallerKeepsItsValuesAndNamesNobodyByDefault(): void {
		$caller = new BrokerCaller(credentialId: 'uuid-1', appId: 'hermiq', actingUserId: 'bob');
		$this->assertSame('uuid-1', $caller->credentialId);
		$this->assertSame('hermiq', $caller->appId);
		$this->assertSame('bob', $caller->actingUserId);
		$this->assertNull((new BrokerCaller(credentialId: 'uuid-1', appId: 'hermiq'))->actingUserId);
		$this->assertSame('', (new BrokerCaller(credentialId: 'uuid-1', appId: 'hermiq', actingUserId: ''))->actingUserId);
	}

	/**
	 * An outbound call keeps method and path, and has no headers and no body by default.
	 */
	public function testOutboundCallDefaultsToNoHeadersAndNoBody(): void {
		$call = new BrokerOutboundCall(method: 'POST', path: '/v1/messages');
		$this->assertSame('POST', $call->method);
		$this->assertSame('/v1/messages', $call->path);
		$this->assertSame([], $call->headers);
		$this->assertNull($call->body);
		$full = new BrokerOutboundCall(method: 'GET', path: '/x', headers: ['A' => 'b'], body: 'raw');
		$this->assertSame(['A' => 'b'], $full->headers);
		$this->assertSame('raw', $full->body);
	}
}
