<?php

/**
 * The circuit breaker keys per dependency class, called directly.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resilience
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resilience;

use OCA\OpenRegister\Service\Resilience\BreakerKeys;
use PHPUnit\Framework\TestCase;

/**
 * One breaker per host, webhook host, source and the language model, and the class each key belongs to.
 */
class BreakerKeysDirectTest extends TestCase {

	/**
	 * Hosts are trimmed and lower-cased, so one host shares one breaker however it is written.
	 *
	 * @return void
	 */
	public function testHostKeysAreTrimmedAndLowerCased(): void {
		$this->assertSame('outbound:api.example.nl', BreakerKeys::outboundKey(hostOrName: '  API.Example.NL '));
		$this->assertSame('webhook:hooks.example.nl', BreakerKeys::webhookKey(host: "\tHooks.Example.nl\n"));
	}//end testHostKeysAreTrimmedAndLowerCased()

	/**
	 * A source key is the same for its id as a number or a string; the language model has one key.
	 *
	 * @return void
	 */
	public function testSourceAndLlmKeys(): void {
		$this->assertSame('source:42', BreakerKeys::sourceKey(sourceId: 42));
		$this->assertSame(BreakerKeys::sourceKey(sourceId: 42), BreakerKeys::sourceKey(sourceId: '42'));
		$this->assertSame('llm', BreakerKeys::llmKey());
	}//end testSourceAndLlmKeys()

	/**
	 * The class is what comes before the first colon, so a host with a port keeps its port out of the class.
	 *
	 * @return void
	 */
	public function testClassOfReadsTheDependencyClass(): void {
		$this->assertSame('outbound', BreakerKeys::classOf(key: BreakerKeys::outboundKey(hostOrName: 'example.nl:8443')));
		$this->assertSame('webhook', BreakerKeys::classOf(key: BreakerKeys::webhookKey(host: 'example.nl')));
		$this->assertSame('source', BreakerKeys::classOf(key: BreakerKeys::sourceKey(sourceId: 7)));
		$this->assertSame('llm', BreakerKeys::classOf(key: BreakerKeys::llmKey()));
	}//end testClassOfReadsTheDependencyClass()
}//end class
