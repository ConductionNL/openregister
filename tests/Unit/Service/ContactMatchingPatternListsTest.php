<?php

/**
 * The name pattern lists ContactMatchingService reads from contact-matching-patterns.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ContactMatchingService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the lists moved out of ContactMatchingService unchanged, no capability of their own
 */
class ContactMatchingPatternListsTest extends TestCase {

	/**
	 * Read one list through the service's own reader.
	 *
	 * @param string $name The list.
	 *
	 * @return list<string> The patterns.
	 */
	private static function patterns(string $name): array {
		$reader = new ReflectionMethod(ContactMatchingService::class, 'patterns');

		return $reader->invoke(null, $name);
	}

	public function testEveryListIsANonEmptyListOfLowercasePatterns(): void {
		foreach (['emailProperties', 'nameProperties', 'organisationProperties', 'organisationSchemas'] as $name) {
			$patterns = self::patterns($name);

			$this->assertTrue(array_is_list($patterns), $name);
			$this->assertNotSame([], $patterns, $name);
			foreach ($patterns as $pattern) {
				$this->assertSame(strtolower($pattern), $pattern, $name);
			}
		}
	}

	public function testTheDutchAndEnglishSpellingsAreBothMatched(): void {
		$this->assertContains('emailadres', self::patterns('emailProperties'));
		$this->assertContains('email', self::patterns('emailProperties'));
		$this->assertContains('achternaam', self::patterns('nameProperties'));
		$this->assertContains('last_name', self::patterns('nameProperties'));
		$this->assertContains('bedrijf', self::patterns('organisationProperties'));
		$this->assertContains('company', self::patterns('organisationProperties'));
	}

	public function testAnOrganisationSchemaIsMatchedOnTheStemOfBothSpellings(): void {
		$this->assertSame(
			['organisat', 'company', 'bedrijf', 'organization', 'organisation'],
			self::patterns('organisationSchemas')
		);
	}
}
