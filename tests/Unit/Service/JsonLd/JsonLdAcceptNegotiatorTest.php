<?php

/**
 * Unit tests for JsonLdAcceptNegotiator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Service\JsonLd\JsonLdAcceptNegotiator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Accept negotiation: highest q wins, then specificity, then header order.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdAcceptNegotiatorTest extends TestCase {

	private const LD = 'application/ld+json';

	/**
	 * Accept headers and whether JSON-LD wins them.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function headers(): array {
		return [
			'empty header' => ['', false],
			'only JSON-LD' => ['application/ld+json', true],
			'upper case' => ['Application/LD+JSON', true],
			'plain JSON' => ['application/json', false],
			'full wildcard' => ['*/*', false],
			'subtype wildcard' => ['application/*', false],
			'JSON-LD with zero weight' => ['application/ld+json;q=0', false],
			'JSON-LD weighted above JSON' => ['application/json;q=0.5, application/ld+json;q=0.9', true],
			'JSON weighted above JSON-LD' => ['application/ld+json;q=0.4, application/json', false],
			'equal weight, earlier wins' => ['application/json, application/ld+json', false],
			'equal weight, JSON-LD first' => ['application/ld+json, application/json', true],
			'explicit beats wildcard at equal weight' => ['*/*, application/ld+json', true],
			'last q parameter wins' => ['application/ld+json;q=0.1;q=1, application/json;q=0.5', true],
			'empty parts are skipped' => [' , application/ld+json , ', true],
		];
	}//end headers()

	/**
	 * Each header resolves as the negotiation rules say.
	 *
	 * @param string $accept   The Accept header.
	 * @param bool   $expected Whether JSON-LD wins.
	 *
	 * @return void
	 */
	#[DataProvider('headers')]
	public function testAcceptHeaderNegotiation(string $accept, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new JsonLdAcceptNegotiator())->prefers(accept: $accept, mediaType: self::LD));
	}//end testAcceptHeaderNegotiation()

	/**
	 * The media type asked about is a parameter, not baked in.
	 *
	 * @return void
	 */
	public function testAnotherMediaTypeCanWin(): void {
		$negotiator = new JsonLdAcceptNegotiator();

		$this->assertTrue(condition: $negotiator->prefers(accept: 'application/ld+json;q=0.2, text/turtle', mediaType: 'text/turtle'));
		$this->assertFalse(condition: $negotiator->prefers(accept: 'application/ld+json;q=0.2, text/turtle', mediaType: self::LD));
	}//end testAnotherMediaTypeCanWin()
}//end class
