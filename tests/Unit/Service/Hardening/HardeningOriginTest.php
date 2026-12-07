<?php

/**
 * Direct test of how an allowed origin in the hardening settings is normalised or refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Hardening\HardeningSettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins HardeningSettingsService::normaliseOrigin().
 */
class HardeningOriginTest extends TestCase {

	/**
	 * Origins and their normal form.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function accepted(): array {
		return [
			'https' => ['https://example.nl', 'https://example.nl'],
			'http with a port' => ['http://localhost:8080', 'http://localhost:8080'],
			'upper case and padding' => ['  HTTPS://Portaal.Example.NL ', 'https://portaal.example.nl'],
			'blank' => ['   ', ''],
			'empty' => ['', ''],
		];
	}//end accepted()

	/**
	 * Scheme, host and port, lower-cased; blank is no origin.
	 *
	 * @param string $origin The input.
	 * @param string $normal The normal form.
	 *
	 * @return void
	 */
	#[DataProvider('accepted')]
	public function testAccepted(string $origin, string $normal): void {
		$this->assertSame($normal, HardeningSettingsService::normaliseOrigin($origin));
	}//end testAccepted()

	/**
	 * Origins that are refused, with the start of the refusal.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refused(): array {
		return [
			'no scheme' => ['example.nl', 'An origin reads as https://example.nl'],
			'no host' => ['https://', 'An origin reads as https://example.nl'],
			'ftp' => ['ftp://example.nl', 'An origin is http or https.'],
			'javascript' => ['javascript://example.nl', 'An origin is http or https.'],
			'a path' => ['https://example.nl/portaal', 'An origin carries no path, query or credentials.'],
			'a query' => ['https://example.nl?x=1', 'An origin carries no path, query or credentials.'],
			'a fragment' => ['https://example.nl#top', 'An origin carries no path, query or credentials.'],
			'credentials' => ['https://user:pw@example.nl', 'An origin carries no path, query or credentials.'],
			'a user' => ['https://user@example.nl', 'An origin carries no path, query or credentials.'],
		];
	}//end refused()

	/**
	 * Only an http(s) scheme and host, with an optional port, is an origin.
	 *
	 * @param string $origin  The input.
	 * @param string $message The start of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testRefused(string $origin, string $message): void {
		try {
			HardeningSettingsService::normaliseOrigin($origin);
			$this->fail('accepted ' . $origin);
		} catch (InvalidArgumentException $e) {
			$this->assertStringStartsWith($message, $e->getMessage());
		}
	}//end testRefused()
}//end class
