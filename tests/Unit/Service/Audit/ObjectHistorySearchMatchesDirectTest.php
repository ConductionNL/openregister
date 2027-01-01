<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * ObjectHistoryForReaders::matches called directly (the audit trail lister's search calls
 * it): a history entry matches when its changes, as JSON, hold the search text, any case,
 * slashes and accented letters as written.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class ObjectHistorySearchMatchesDirectTest extends TestCase {

	private static function history(): ObjectHistoryForReaders {
		// matches() reads nothing the constructor sets.
		return (new ReflectionClass(ObjectHistoryForReaders::class))->newInstanceWithoutConstructor();
	}//end history()

	/**
	 * @return array<string, array{array<string, mixed>, string, bool}>
	 */
	public static function entries(): array {
		$changed = ['changed' => ['title' => ['old' => 'Parkeervergunning', 'new' => 'Café vergunning'], 'link' => 'https://example.org/a/b']];
		return [
			'a value'                   => [$changed, 'parkeer', true],
			'any case'                  => [$changed, 'PARKEERVERGUNNING', true],
			'an accented letter'        => [$changed, 'café', true],
			'a slash as written'        => [$changed, 'org/a/b', true],
			'a field name'              => [$changed, 'title', true],
			'absent text'               => [$changed, 'bezoekers', false],
			'no changes'                => [['action' => 'read'], 'read', false],
			'empty changes, empty list' => [['changed' => []], '[]', true],
		];
	}//end entries()

	#[DataProvider('entries')]
	public function testMatchesSearchesTheChangesAsJson(array $entry, string $search, bool $expected): void {
		$this->assertSame($expected, self::history()->matches($entry, $search));
	}//end testMatchesSearchesTheChangesAsJson()

	public function testChangesThatCannotBeEncodedMatchNothing(): void {
		$this->assertFalse(self::history()->matches(['changed' => ['bad' => "\xB1\x31"]], '1'));
	}//end testChangesThatCannotBeEncodedMatchNothing()
}//end class
