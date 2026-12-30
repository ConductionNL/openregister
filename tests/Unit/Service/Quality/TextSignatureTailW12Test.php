<?php

/**
 * Unit test for TextSignature's coefficient cache: coefficients rebuilt from
 * an empty cache are the same fixed set, so signatures stay comparable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Service\Quality\TextSignature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Quality\TextSignature::class)]
final class TextSignatureTailW12Test extends TestCase {

	/**
	 * Empty the static coefficient cache.
	 *
	 * @return ReflectionProperty The cache property.
	 */
	private function resetCache(): ReflectionProperty {
		$cache = new ReflectionProperty(TextSignature::class, 'coefficients');
		$cache->setValue(null, null);

		return $cache;
	}//end resetCache()

	/**
	 * A cold cache is rebuilt to HASHES fixed pairs with a non-zero multiplier, and signing is unchanged.
	 *
	 * @return void
	 */
	public function testACachedSetIsRebuiltIdentically(): void {
		$text  = NearDuplicateTexts::letter(seed: 3);
		$warm  = (new TextSignature())->sign($text);
		$cache = $this->resetCache();
		$this->assertNull($cache->getValue());

		$cold = (new TextSignature())->sign($text);

		$this->assertSame($warm, $cold);
		$coefficients = $cache->getValue();
		$this->assertIsArray($coefficients);
		$this->assertCount(TextSignature::HASHES, $coefficients);
		$this->assertSame(
			[1 + (crc32('openregister-minhash-a-0') % 2147483646), crc32('openregister-minhash-b-0') % 2147483647],
			$coefficients[0]
		);
		$last = TextSignature::HASHES - 1;
		$this->assertSame(
			[1 + (crc32('openregister-minhash-a-'.$last) % 2147483646), crc32('openregister-minhash-b-'.$last) % 2147483647],
			$coefficients[$last]
		);
		foreach ($coefficients as [$multiplier, $offset]) {
			$this->assertGreaterThan(0, $multiplier);
			$this->assertLessThan(2147483647, $offset);
		}
	}//end testACachedSetIsRebuiltIdentically()
}//end class
