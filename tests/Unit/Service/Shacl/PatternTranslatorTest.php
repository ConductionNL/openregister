<?php

/**
 * PatternTranslator: XPath regular expressions of sh:pattern as PCRE.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Service\Shacl\PatternEscapes;
use OCA\OpenRegister\Service\Shacl\PatternTranslator;
use OCA\OpenRegister\Service\Shacl\UnsupportedPatternException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The translated pattern matches what fn:matches matches, and a pattern PCRE
 * cannot express is refused with its reason.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.5
 */
#[CoversClass(PatternTranslator::class)]
#[CoversClass(PatternEscapes::class)]
#[CoversClass(UnsupportedPatternException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PatternTranslatorTest extends TestCase {

	/**
	 * Whether a value matches a pattern with flags, through the translation.
	 *
	 * @param string $pattern The XPath pattern.
	 * @param string $value   The value.
	 * @param string $flags   The XPath flags.
	 *
	 * @return bool
	 */
	private function translatedMatches(string $pattern, string $value, string $flags=''): bool {
		return preg_match((new PatternTranslator())->translate(pattern: $pattern, flags: $flags), $value) === 1;
	}//end matches()

	/**
	 * Cases where XPath and plain PCRE disagree, with what XPath says.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
	 */
	public static function xpathCases(): array {
		return [
			'a Dutch postcode'                         => ['^[1-9][0-9]{3} ?[A-Z]{2}$', '1234 AB', '', true],
			'the postcode refuses a short form'        => ['^[1-9][0-9]{3} ?[A-Z]{2}$', '1234A', '', false],
			'$ is the end, not before a final newline' => ['^abc$', "abc\n", '', false],
			'dot stops at a carriage return'           => ['^a.b$', "a\rb", '', false],
			'dot takes a carriage return with s'       => ['^a.b$', "a\rb", 's', true],
			'\d takes an Arabic-Indic digit'           => ['^\d$', '٣', '', true],
			'\s is not a form feed'                    => ['^\s$', "\f", '', false],
			'\S is a form feed'                        => ['^\S$', "\f", '', true],
			'\w is not an underscore'                  => ['^\w$', '_', '', false],
			'\w is a symbol'                           => ['^\w$', '€', '', true],
			'\w inside a class'                        => ['^[\w.]+$', 'a.€', '', true],
			'\i is an XML name start'                  => ['^\i\c*$', 'ns:a-1', '', true],
			'\i is not a digit'                        => ['^\i$', '1', '', false],
			'\I is everything but a name start'        => ['^\I$', '1', '', true],
			'a slash is literal'                       => ['^a/b$', 'a/b', '', true],
			'a slash in a class is literal'            => ['^[/]$', '/', '', true],
			'x drops whitespace but keeps #'           => ['^a b # c$', 'ab#c', 'x', true],
			'x keeps whitespace in a class'            => ['^[ ]$', ' ', 'x', true],
			'i ignores case'                           => ['^abc$', 'ABC', 'i', true],
			'q matches literally'                      => ['a.b*', 'a.b*', 'q', true],
			'q does not read metacharacters'           => ['a.b*', 'axbb', 'q', false],
			'm anchors per line'                       => ['^b$', "a\nb", 'm', true],
			'a category escape'                        => ['^\p{Lu}+$', 'ÉA', '', true],
			'a negated category escape'                => ['^\P{Lu}$', 'é', '', true],
			'a back-reference'                         => ['^(a)\1$', 'aa', '', true],
			'a non-capturing group'                    => ['^(?:ab)+$', 'abab', '', true],
			'an escaped metacharacter'                 => ['^\.\-\$$', '.-$', '', true],
		];
	}//end xpathCases()

	/**
	 * The translation matches as fn:matches does.
	 *
	 * @param string $pattern  The XPath pattern.
	 * @param string $value    The value.
	 * @param string $flags    The XPath flags.
	 * @param bool   $expected What fn:matches answers.
	 *
	 * @return void
	 */
	#[DataProvider('xpathCases')]
	public function testTheTranslationMatchesAsXpathDoes(string $pattern, string $value, string $flags, bool $expected): void {
		$this->assertSame($expected, $this->translatedMatches($pattern, $value, $flags));
	}//end testTheTranslationMatchesAsXpathDoes()

	/**
	 * Character class subtraction is refused with its reason and the code.
	 *
	 * @return void
	 */
	public function testSubtractionIsRefused(): void {
		try {
			(new PatternTranslator())->translate(pattern: '[a-z-[aeiou]]+');
			$this->fail('A class subtraction must be refused.');
		} catch (UnsupportedPatternException $refusal) {
			$this->assertSame('[a-z-[aeiou]]+', $refusal->pattern);
			$this->assertSame('character class subtraction has no PCRE form', $refusal->reason);
			$this->assertSame('shapes_unsupported_pattern', UnsupportedPatternException::ERROR_CODE);
		}
	}//end testSubtractionIsRefused()

	/**
	 * Patterns PCRE cannot express as XPath means them, with the reason.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function refusedCases(): array {
		return [
			'a Unicode block'        => ['\p{IsBasicLatin}', '', 'the Unicode block escape "IsBasicLatin" has no PCRE form'],
			'an unknown category'    => ['\p{Foo}', '', 'XPath has no category "Foo"'],
			'a category without {}'  => ['\pL', '', 'a "\p" escape needs a category in braces'],
			'\I inside a class'      => ['[\Ia]', '', '"\I" inside a character class has no PCRE form'],
			'a lookahead'            => ['a(?=b)', '', 'XPath has no "(?" group other than "(?:"'],
			'an escape XPath lacks'  => ['\b', '', 'XPath has no escape "\b"'],
			'an open class'          => ['[abc', '', 'a character class is not closed'],
			'an unknown flag'        => ['a', 'g', 'the flags "g" are not XPath flags'],
			'an invalid expression'  => ['a{2,1}', '', 'it is not a valid regular expression'],
		];
	}//end refusedCases()

	/**
	 * Each refused pattern names why.
	 *
	 * @param string $pattern The XPath pattern.
	 * @param string $flags   The XPath flags.
	 * @param string $reason  The reason the refusal carries.
	 *
	 * @return void
	 */
	#[DataProvider('refusedCases')]
	public function testAnUntranslatablePatternIsRefused(string $pattern, string $flags, string $reason): void {
		try {
			(new PatternTranslator())->translate(pattern: $pattern, flags: $flags);
			$this->fail('The pattern '.$pattern.' must be refused.');
		} catch (UnsupportedPatternException $refusal) {
			$this->assertSame($reason, $refusal->reason);
			$this->assertStringContainsString($pattern, $refusal->getMessage());
		}
	}//end testAnUntranslatablePatternIsRefused()
}//end class
