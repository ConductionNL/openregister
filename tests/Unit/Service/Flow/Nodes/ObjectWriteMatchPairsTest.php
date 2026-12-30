<?php

/**
 * Direct tests for ObjectWriteConfigValidator::matchPairs(): a step's `match`, written as a list of pairs or as a
 * map, comes back as trimmed property/value pairs; every malformed shape is refused by name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteConfigValidator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteConfigValidator::class)]
final class ObjectWriteMatchPairsTest extends TestCase {

	/**
	 * A validator whose translator fills in %s placeholders.
	 *
	 * @return ObjectWriteConfigValidator
	 */
	private function validator(): ObjectWriteConfigValidator {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));

		return new ObjectWriteConfigValidator($l10n);
	}

	/**
	 * A list of pairs comes back with trimmed properties, values untouched.
	 *
	 * @return void
	 */
	public function testAListOfPairsIsTrimmed(): void {
		$this->assertSame(
			[['property' => 'status', 'value' => 'flagged'], ['property' => 'owner', 'value' => null]],
			$this->validator()->matchPairs(['match' => [['property' => ' status ', 'value' => 'flagged'], ['property' => 'owner', 'value' => null]]])
		);
	}

	/**
	 * A map is read as property => value pairs, in order.
	 *
	 * @return void
	 */
	public function testAMapIsReadAsPairs(): void {
		$this->assertSame(
			[['property' => 'status', 'value' => 'flagged'], ['property' => 'priority', 'value' => 2]],
			$this->validator()->matchPairs(['match' => ['status' => 'flagged', 'priority' => 2]])
		);
	}

	/**
	 * No match, or an empty one, gives no pairs.
	 *
	 * @return void
	 */
	public function testNoMatchGivesNoPairs(): void {
		$this->assertSame([], $this->validator()->matchPairs([]));
		$this->assertSame([], $this->validator()->matchPairs(['match' => []]));
	}

	/**
	 * Every malformed shape is refused with its own message.
	 *
	 * @param mixed  $match   The configured match.
	 * @param string $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedMatchIsRefusedByName(mixed $match, string $message): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($message);

		$this->validator()->matchPairs(['match' => $match]);
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function malformed(): array {
		return [
			'not an array'     => ['status=flagged', '"match" must be a list of property and value pairs.'],
			'entry not array'  => [['status'], 'Every match entry must name a property and a value.'],
			'no property'      => [[['value' => 'x']], 'Every match entry must name a property.'],
			'blank property'   => [[['property' => '  ', 'value' => 'x']], 'Every match entry must name a property.'],
			'numeric property' => [[['property' => 7, 'value' => 'x']], 'Every match entry must name a property.'],
			'no value'         => [[['property' => 'status']], 'The match on "status" has no value.'],
			'map, blank key'   => [['' => 'x'], 'Every match entry must name a property.'],
		];
	}
}//end class
