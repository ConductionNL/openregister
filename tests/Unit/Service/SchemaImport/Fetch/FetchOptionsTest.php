<?php

/**
 * Tests for FetchOptions: the record a schema-import fetch reads its URL, freshness and Accept header from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\FetchOptions::class)]
final class FetchOptionsTest extends TestCase {

	/**
	 * A record with only a URL may be cached and sends the default Accept header.
	 *
	 * @return void
	 */
	public function testAUrlAloneMayBeCachedAndUsesTheDefaultAccept(): void {
		$options = new FetchOptions(record: ['url' => 'https://example.org/schema.json']);

		$this->assertSame(['https://example.org/schema.json', false, null], [$options->url, $options->fresh, $options->accept]);
	}//end testAUrlAloneMayBeCachedAndUsesTheDefaultAccept()

	/**
	 * A record that asks for a fresh fetch and its own Accept header keeps both.
	 *
	 * @return void
	 */
	public function testFreshnessAndAcceptAreTakenFromTheRecord(): void {
		$options = new FetchOptions(record: ['url' => 'https://example.org/v.ttl', 'fresh' => true, 'accept' => 'text/turtle']);

		$this->assertSame(['https://example.org/v.ttl', true, 'text/turtle'], [$options->url, $options->fresh, $options->accept]);
	}//end testFreshnessAndAcceptAreTakenFromTheRecord()

	/**
	 * The default Accept header prefers JSON Schema and JSON, and ranks Turtle lower.
	 *
	 * @return void
	 */
	public function testTheDefaultAcceptRanksTurtleBelowJson(): void {
		$this->assertSame('application/schema+json, application/json, application/ld+json, text/turtle;q=0.8', FetchOptions::DEFAULT_ACCEPT);
	}//end testTheDefaultAcceptRanksTurtleBelowJson()
}//end class
