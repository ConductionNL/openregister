<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A property may carry `title:<language>` and `description:<language>`;
 * only those two bases, and only a language tag after the colon.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
#[CoversClass(PropertyValidatorHandler::class)]
final class LocalisedKeyTest extends TestCase {

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function localised(): array {
		return [
			'Dutch title' => ['title:nl'],
			'English description' => ['description:en'],
			'a three-letter language' => ['title:fry'],
			'a region' => ['title:en-GB'],
			'a script and region' => ['description:zh-Hant-TW'],
		];
	}//end localised()

	#[DataProvider('localised')]
	public function testALocalisedTitleOrDescriptionIsKnown(string $key): void {
		$this->assertTrue(PropertyValidatorHandler::isLocalisedKey(key: $key));
	}//end testALocalisedTitleOrDescriptionIsKnown()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function notLocalised(): array {
		return [
			'no colon' => ['title'],
			'another base' => ['format:nl'],
			'an upper-case base' => ['Title:nl'],
			'an empty language' => ['title:'],
			'an upper-case language' => ['title:NL'],
			'a one-letter language' => ['title:n'],
			'a four-letter language' => ['title:nldu'],
			'an underscore region' => ['title:en_GB'],
			'an underscore inside a subtag' => ['title:en-G_B'],
			'a trailing newline' => ["title:nl\n"],
			'two colons' => ['title:nl:be'],
		];
	}//end notLocalised()

	#[DataProvider('notLocalised')]
	public function testAnythingElseIsNot(string $key): void {
		$this->assertFalse(PropertyValidatorHandler::isLocalisedKey(key: $key));
	}//end testAnythingElseIsNot()
}//end class
