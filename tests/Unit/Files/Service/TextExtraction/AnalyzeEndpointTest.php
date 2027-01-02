<?php

/**
 * Unit tests for AnalyzeEndpoint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeCall;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEndpoint;
use PHPUnit\Framework\TestCase;

/**
 * The endpoint's URL, service name and headers reach the call's own fields.
 */
class AnalyzeEndpointTest extends TestCase {
	/**
	 * The call reads where it goes from the endpoint, and keeps its body.
	 *
	 * @return void
	 */
	public function testTheCallReadsItsDestinationFromTheEndpoint(): void {
		$call = new AnalyzeCall(
			endpoint: new AnalyzeEndpoint(url: 'https://nlp.example/analyze', serviceName: 'Presidio', extraHeaders: ['X-Key: k']),
			requestBody: ['text' => 'Jan']
		);

		$this->assertSame(
			['https://nlp.example/analyze', 'Presidio', ['X-Key: k'], ['text' => 'Jan'], null],
			[$call->url, $call->serviceName, $call->extraHeaders, $call->requestBody, $call->source]
		);
	}//end testTheCallReadsItsDestinationFromTheEndpoint()

	/**
	 * Without extra headers the call sends none.
	 *
	 * @return void
	 */
	public function testWithoutHeadersTheCallSendsNone(): void {
		$call = new AnalyzeCall(endpoint: new AnalyzeEndpoint(url: 'u', serviceName: 's'), requestBody: []);

		$this->assertSame([], $call->extraHeaders);
	}//end testWithoutHeadersTheCallSendsNone()
}//end class
