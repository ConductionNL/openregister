<?php

/**
 * OpenRegister W3cSyntaxSuiteTest.
 *
 * The parser against the W3C SPARQL 1.1 syntax tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\SparqlSyntaxException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\Sparql\Parser\QueryParser;

/**
 * Every positive W3C syntax test on the pass list parses; every negative test is refused,
 * except those still listed in negative-accepted.txt, a list that may only shrink.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
 */
final class W3cSyntaxSuiteTest extends TestCase {
	private const ROOT   = __DIR__.'/../../../../fixtures/sparql11-syntax';
	private const SUITES = ['syntax-query', 'syntax-update-1', 'syntax-update-2', 'syntax-fed'];

	/**
	 * A positive test on the pass list parses.
	 *
	 * @param string $file   The test file, relative to the fixtures.
	 * @param bool   $update Whether it is an update.
	 *
	 * @return void
	 */
	#[DataProvider('positiveTests')]
	public function testAPositiveTestOnThePassListParses(string $file, bool $update): void {
		$parsed = self::parse(file: $file, update: $update);

		$this->assertArrayHasKey(key: 'form', array: $parsed);
	}//end testAPositiveTestOnThePassListParses()

	/**
	 * A negative test that is not listed as still accepted is refused.
	 *
	 * @param string $file   The test file, relative to the fixtures.
	 * @param bool   $update Whether it is an update.
	 *
	 * @return void
	 */
	#[DataProvider('negativeTests')]
	public function testANegativeTestIsRefused(string $file, bool $update): void {
		$this->expectException(exception: SparqlSyntaxException::class);

		self::parse(file: $file, update: $update);
	}//end testANegativeTestIsRefused()

	/**
	 * A negative test listed as still accepted is in fact accepted, so the list cannot hold a test
	 * the parser already refuses and can only shrink.
	 *
	 * @param string $file   The test file, relative to the fixtures.
	 * @param bool   $update Whether it is an update.
	 *
	 * @return void
	 */
	#[DataProvider('acceptedNegativeTests')]
	public function testAListedNegativeTestIsStillAccepted(string $file, bool $update): void {
		$parsed = self::parse(file: $file, update: $update);

		$this->assertArrayHasKey(key: 'form', array: $parsed, message: $file.' is refused now: remove it from negative-accepted.txt');
	}//end testAListedNegativeTestIsStillAccepted()

	/**
	 * Every listed test exists in a manifest, the pass list covers at least 109 positive tests and the accepted negatives at most 18.
	 *
	 * @return void
	 */
	public function testTheListsNameRealTests(): void {
		$known = array_column(self::manifestTests(kind: 'Positive'), 0);
		$pass  = self::listed(name: 'pass-list.txt');

		$this->assertSame(expected: [], actual: array_values(array_diff($pass, $known)));
		$this->assertGreaterThanOrEqual(expected: 109, actual: count($pass));
		$this->assertSame(
			expected: [],
			actual: array_values(array_diff(self::listed(name: 'negative-accepted.txt'), array_column(self::manifestTests(kind: 'Negative'), 0)))
		);
		$this->assertLessThanOrEqual(expected: 18, actual: count(self::listed(name: 'negative-accepted.txt')));
	}//end testTheListsNameRealTests()

	/**
	 * The positive tests on the pass list.
	 *
	 * @return array<string,array{0: string, 1: bool}>
	 */
	public static function positiveTests(): array {
		$pass = self::listed(name: 'pass-list.txt');

		return self::keyed(tests: array_filter(self::manifestTests(kind: 'Positive'), fn (array $test): bool => in_array($test[0], $pass, true)));
	}//end positiveTests()

	/**
	 * The negative tests not listed as still accepted.
	 *
	 * @return array<string,array{0: string, 1: bool}>
	 */
	public static function negativeTests(): array {
		$accepted = self::listed(name: 'negative-accepted.txt');

		$refused = fn (array $test): bool => in_array($test[0], $accepted, true) === false;

		return self::keyed(tests: array_filter(self::manifestTests(kind: 'Negative'), $refused));
	}//end negativeTests()

	/**
	 * The negative tests listed as still accepted.
	 *
	 * @return array<string,array{0: string, 1: bool}>
	 */
	public static function acceptedNegativeTests(): array {
		$accepted = self::listed(name: 'negative-accepted.txt');

		$listed = fn (array $test): bool => in_array($test[0], $accepted, true) === true;

		return self::keyed(tests: array_filter(self::manifestTests(kind: 'Negative'), $listed));
	}//end acceptedNegativeTests()

	/**
	 * The syntax tests of one kind from the four manifests.
	 *
	 * @param string $kind `Positive` or `Negative`.
	 *
	 * @return list<array{0: string, 1: bool}>
	 */
	private static function manifestTests(string $kind): array {
		$tests = [];
		foreach (self::SUITES as $suite) {
			$manifest = (string) file_get_contents(self::ROOT.'/'.$suite.'/manifest.ttl');
			preg_match_all('/mf:'.$kind.'(Update)?SyntaxTest11\b.*?mf:action\s*<([^>]+)>/s', $manifest, $found, PREG_SET_ORDER);
			foreach ($found as $match) {
				$tests[] = [$suite.'/'.$match[2], $match[1] !== ''];
			}
		}

		return $tests;
	}//end manifestTests()

	/**
	 * The test names in one of the list files.
	 *
	 * @param string $name The list file.
	 *
	 * @return list<string>
	 */
	private static function listed(string $name): array {
		return array_values(array_filter(array_map('trim', (array) file(self::ROOT.'/'.$name))));
	}//end listed()

	/**
	 * Tests keyed by file name, for readable data set names.
	 *
	 * @param array<int,array{0: string, 1: bool}> $tests The tests.
	 *
	 * @return array<string,array{0: string, 1: bool}>
	 */
	private static function keyed(array $tests): array {
		return array_combine(array_column($tests, 0), array_values($tests));
	}//end keyed()

	/**
	 * Parse one test file as a query or an update.
	 *
	 * @param string $file   The test file, relative to the fixtures.
	 * @param bool   $update Whether it is an update.
	 *
	 * @return array<string,mixed>
	 */
	private static function parse(string $file, bool $update): array {
		$text = (string) file_get_contents(self::ROOT.'/'.$file);
		if ($update === true) {
			return (new QueryParser())->parseUpdate(text: $text);
		}

		return (new QueryParser())->parse(text: $text);
	}//end parse()
}//end class
