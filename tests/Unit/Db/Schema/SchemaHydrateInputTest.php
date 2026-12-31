<?php

/**
 * SchemaHydrateInputTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use DateTime;
use OCA\OpenRegister\Db\Schema\SchemaHydrateInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The stateless shaping of a schema's hydrate input, moved out of Schema.
 */
#[CoversClass(SchemaHydrateInput::class)]
final class SchemaHydrateInputTest extends TestCase {
	public function testConfigurationIsMovedLastAndOtherInputIsLeftAlone(): void {
		$input = new SchemaHydrateInput();

		self::assertSame(['title', 'properties', 'configuration'], array_keys($input->configurationLast(object: ['configuration' => [], 'title' => 't', 'properties' => []])));
		self::assertSame(['title' => 't'], $input->configurationLast(object: ['title' => 't']));
	}

	public function testDefaultsDropDraftAndFormerSlugsAndKeepGivenValues(): void {
		$out = (new SchemaHydrateInput())->withHydrateDefaults(object: ['draft' => ['x' => 1], 'formerSlugs' => ['a'], 'hardValidation' => false]);

		self::assertSame(['hardValidation' => false, 'metadata' => [], 'required' => []], $out);
		self::assertTrue((new SchemaHydrateInput())->withHydrateDefaults(object: [])['hardValidation']);
	}

	public function testConfigurationTextIsDecodedAndInvalidTextBecomesNull(): void {
		$input = new SchemaHydrateInput();

		self::assertSame(['a' => 1], $input->decodedConfiguration(value: '{"a":1}'));
		self::assertNull($input->decodedConfiguration(value: '{not json'));
		self::assertSame(['b' => 2], $input->decodedConfiguration(value: ['b' => 2]));
	}

	public function testDatesAreParsedAndUnusableValuesBecomeNull(): void {
		$input = new SchemaHydrateInput();
		$now   = new DateTime();

		self::assertSame($now, $input->dateOrNull(value: $now));
		self::assertSame('2026-12-26', $input->dateOrNull(value: '2026-12-26T10:00:00+00:00')?->format('Y-m-d'));
		self::assertNull($input->dateOrNull(value: ''));
		self::assertNull($input->dateOrNull(value: 42));
		self::assertNull($input->dateOrNull(value: 'not a date'));
	}
}
