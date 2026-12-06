<?php

/**
 * Unit tests for JsonRpcCall.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Controller\Support;
use DateTimeImmutable;

use OCA\OpenRegister\Mcp\Controller\Support\JsonRpcCall;
use PHPUnit\Framework\TestCase;

/**
 * One JSON-RPC call to the MCP endpoint, read from the request body.
 */
class JsonRpcCallTest extends TestCase {

	/**
	 * A full request is read field by field, with the caller.
	 *
	 * @return void
	 */
	public function testAFullRequestIsReadWithItsCaller(): void {
		$call = new JsonRpcCall(
			request: ['jsonrpc' => '2.0', 'id' => 12, 'method' => 'tools/call', 'params' => ['name' => 'objects.list']],
			userId: 'j.devries'
		);

		$this->assertSame(expected: 12, actual: $call->id);
		$this->assertSame(expected: 'tools/call', actual: $call->method);
		$this->assertSame(expected: ['name' => 'objects.list'], actual: $call->params);
		$this->assertSame(expected: 'j.devries', actual: $call->userId);
	}//end testAFullRequestIsReadWithItsCaller()

	/**
	 * A notification has no id and may carry no params.
	 *
	 * @return void
	 */
	public function testANotificationHasNoIdAndEmptyParams(): void {
		$call = new JsonRpcCall(request: ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], userId: 'j.devries');

		$this->assertNull(actual: $call->id);
		$this->assertSame(expected: [], actual: $call->params);
	}//end testANotificationHasNoIdAndEmptyParams()

	/**
	 * A string id is kept as a string, as JSON-RPC allows.
	 *
	 * @return void
	 */
	public function testAStringIdIsKept(): void {
		$call = new JsonRpcCall(request: ['id' => 'req-7', 'method' => 'ping'], userId: 'admin');

		$this->assertSame(expected: 'req-7', actual: $call->id);
	}//end testAStringIdIsKept()
}//end class
