<?php

/**
 * The inline uuid patterns that UuidFormat replaces, against UuidFormat itself.
 *
 * Each pattern below was written inline at the sites listed with it. A site
 * moves to UuidFormat only when its pattern accepts and rejects exactly what the
 * method does, on every string of the corpus. Patterns that answer differently
 * stay inline at their sites; `keptPatterns()` names one string that proves why.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Pins inline patterns against UuidFormat; adds no behaviour.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\UuidFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
class UuidFormatPatternsGoldenTest extends TestCase {

	private const UUID = '550e8400-e29b-41d4-a716-446655440000';

	private const HEX = '550e8400e29b41d4a716446655440000';

	/**
	 * Strings on both sides of every pattern, and on their edges.
	 *
	 * @return list<string>
	 */
	private static function corpus(): array {
		return [
			'',
			' ',
			'0',
			'42',
			'not-a-uuid',
			self::UUID,
			strtoupper(self::UUID),
			'550E8400-e29b-41D4-a716-446655440000',
			' ' . self::UUID,
			self::UUID . ' ',
			self::UUID . "\n",
			"\n" . self::UUID,
			self::UUID . "\n\n",
			self::UUID . '0',
			substr(self::UUID, 1),
			substr(self::UUID, 0, -1),
			'{' . self::UUID . '}',
			'urn:uuid:' . self::UUID,
			'550e8400e29b-41d4-a716-446655440000',
			'g50e8400-e29b-41d4-a716-446655440000',
			'00000000-0000-0000-0000-000000000000',
			'ffffffff-ffff-ffff-ffff-ffffffffffff',
			'٥٥٠e8400-e29b-41d4-a716-446655440000',
			self::HEX,
			strtoupper(self::HEX),
			self::HEX . "\n",
			self::HEX . '0',
			substr(self::HEX, 1),
			'id-' . self::UUID,
			'ID-' . self::UUID,
			'Ref-' . strtoupper(self::UUID),
			'id-' . self::UUID . "\n",
			'id2-' . self::UUID,
			'-' . self::UUID,
			'a-b-' . self::UUID,
			'id-' . self::HEX,
			'ID-' . strtoupper(self::HEX),
			"id\n-" . self::UUID,
		];
	}//end corpus()

	/**
	 * Each replaced pattern, the method that replaces it, and where it was written.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function replacedPatterns(): array {
		$canonical = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

		return [
			'canonical, case-insensitive flag' => [$canonical, 'isCanonical'],
			'canonical, both cases spelled out (ObjectShareLinkController, ShareGrantAttributes)' => [
				'/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/',
				'isCanonical',
			],
			'32 hex (SaveObject::isReference)' => ['/^[0-9a-f]{32}$/i', 'isHex32'],
			'prefixed (SaveObject::isReference)' => [
				'/^[a-z]+-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
				'isPrefixed',
			],
		];
	}//end replacedPatterns()

	/**
	 * Whether a string ends in the one newline the replaced patterns let through.
	 *
	 * The inline patterns had no `D` modifier, so their `$` also matched before a
	 * final newline. UuidFormat refuses that newline on purpose; on every other
	 * string the two still have to agree.
	 *
	 * @param string $value The corpus string.
	 *
	 * @return bool
	 */
	private static function endsInOneNewline(string $value): bool {
		return str_ends_with(haystack: $value, needle: "\n") === true && str_ends_with(haystack: $value, needle: "\n\n") === false;
	}//end endsInOneNewline()

	/**
	 * A replaced pattern and its method agree on the whole corpus.
	 *
	 * @param string $pattern The inline pattern.
	 * @param string $method  The UuidFormat method.
	 *
	 * @return void
	 */
	#[DataProvider('replacedPatterns')]
	public function testAPatternAndItsMethodAcceptAndRejectTheSameStrings(string $pattern, string $method): void {
		$accepted = 0;
		foreach (self::corpus() as $value) {
			$inline = (preg_match($pattern, $value) === 1);
			if (self::endsInOneNewline(value: $value) === true) {
				$this->assertFalse(UuidFormat::$method(value: $value), json_encode(value: $value, flags: JSON_INVALID_UTF8_SUBSTITUTE));
				continue;
			}

			$accepted += (int)$inline;
			$this->assertSame($inline, UuidFormat::$method(value: $value), json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE));
		}

		$this->assertGreaterThan(1, $accepted);
	}//end testAPatternAndItsMethodAcceptAndRejectTheSameStrings()

	/**
	 * The one difference on purpose: a value with a trailing newline matched the
	 * replaced patterns and is no UUID to UuidFormat.
	 *
	 * @param string $pattern The inline pattern.
	 * @param string $method  The UuidFormat method.
	 *
	 * @return void
	 */
	#[DataProvider('replacedPatterns')]
	public function testATrailingNewlinePassedTheInlinePatternAndFailsUuidFormat(string $pattern, string $method): void {
		$valid = array_values(
			array: array_filter(
				array: self::corpus(),
				callback: static fn (string $value): bool => preg_match(pattern: $pattern, subject: $value) === 1
					&& self::endsInOneNewline(value: $value) === false
			)
		);
		$this->assertNotSame([], $valid);

		$withNewline = $valid[0] . "\n";
		$this->assertSame(1, preg_match(pattern: $pattern, subject: $withNewline));
		$this->assertTrue(UuidFormat::$method(value: $valid[0]));
		$this->assertFalse(UuidFormat::$method(value: $withNewline));
	}//end testATrailingNewlinePassedTheInlinePatternAndFailsUuidFormat()

	/**
	 * Why a pattern stays inline: a string it answers differently from every method.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function keptPatterns(): array {
		$uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
		$any = '/^([a-z]+-)?(' . $uuid . '|[0-9a-f]{32})$/i';

		return [
			'UuidPattern::ANY takes a prefix on 32 hex' => [$any, 'id-' . self::HEX, true],
			'SaveObject::isReference takes a prefix on 32 hex' => ['/^[a-z]+-[0-9a-f]{32}$/i', 'id-' . self::HEX, true],
			'SaveObject::isObjectIdentifier takes a prefix on either form' => ['/^[a-z]+-(' . $uuid . '|[0-9a-f]{32})$/i', 'id-' . self::HEX, true],
			'SaveObject::referenceKey is lowercase only' => ['/^[a-z]+-(' . $uuid . '|[0-9a-f]{32})$/', 'ID-' . self::UUID, false],
			'ApiCallRecorder takes digits and long hex' => ['/^(?:[0-9]+|' . $uuid . '|[0-9a-f]{24,})$/i', '42', true],
			'ValidateObject::UUID_REFERENCE_PATTERN takes digits' => ['/^([a-z]+-)?(' . $uuid . '|[0-9a-f]{32}|[0-9]+)$/', '42', true],
			'FormUploadStore token is lowercase only' => ['/^[a-f0-9]{32}$/', strtoupper(self::HEX), false],
			'UrnService finds the UUID inside an object URL' => ['/^https:\/\/nc\.example\.org\/([\w-]+)\/([\w-]+)\/(' . $uuid . ')$/i', 'https://nc.example.org/zaken/zaak/' . self::UUID, true],
			'ObjectPreviewFormatter finds the UUID inside a preview path' => ['/^https:\/\/nc\.example\.org\/apps\/openregister\/objects\/(' . $uuid . ')$/i', 'https://nc.example.org/apps/openregister/objects/' . self::UUID, true],
			'ObjecttypeReference takes a version after the UUID' => ['/^(' . $uuid . ')(?:@([0-9]+))?$/i', self::UUID . '@3', true],
		];
	}//end keptPatterns()

	/**
	 * A kept pattern gives this answer, and no UuidFormat method gives it alone.
	 *
	 * @param string $pattern The inline pattern.
	 * @param string $value   A string that separates it.
	 * @param bool   $accepts What the pattern answers.
	 *
	 * @return void
	 */
	#[DataProvider('keptPatterns')]
	public function testAKeptPatternAnswersDifferentlyFromUuidFormat(string $pattern, string $value, bool $accepts): void {
		$this->assertSame($accepts, preg_match($pattern, $value) === 1);
		$this->assertNotSame($accepts, UuidFormat::isAny(value: $value));
	}//end testAKeptPatternAnswersDifferentlyFromUuidFormat()
	/**
	 * The files under lib/ that may still spell the canonical UUID pattern out, each with the
	 * keptPatterns() row that proves why its pattern differs from UuidFormat.
	 *
	 * @return array<string, string>
	 */
	private static function keptSites(): array {
		return [
			'Formats/UuidFormat.php' => '',
			'Service/Object/UuidPattern.php' => 'UuidPattern::ANY takes a prefix on 32 hex',
			'Service/Object/SaveObject.php' => 'SaveObject::referenceKey is lowercase only',
			'Service/Object/ValidateObject.php' => 'ValidateObject::UUID_REFERENCE_PATTERN takes digits',
			'Service/ApiCaller/ApiCallRecorder.php' => 'ApiCallRecorder takes digits and long hex',
			'Service/UrnService.php' => 'UrnService finds the UUID inside an object URL',
			'Service/Reference/ObjectPreviewFormatter.php' => 'ObjectPreviewFormatter finds the UUID inside a preview path',
			'Service/SchemaImport/Objecttypen/ObjecttypeReference.php' => 'ObjecttypeReference takes a version after the UUID',
		];
	}//end keptSites()

	/**
	 * Scenario "All call sites use the shared validator" of the format-validators spec:
	 * the inline UUID pattern appears only in UuidFormat or at a kept site.
	 *
	 * @return void
	 */
	public function testOnlyUuidFormatAndKeptSitesSpellTheUuidPatternOut(): void {
		$lib   = dirname(__DIR__, 3) . '/lib/';
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$code = (string) file_get_contents($file->getPathname());
			if (preg_match('/\[(?:0-9a-f|a-f0-9|0-9a-fA-F)\]\{4\}-\[(?:0-9a-f|a-f0-9|0-9a-fA-F)\]\{12\}/', $code) === 1) {
				$found[] = substr($file->getPathname(), strlen($lib));
			}
		}

		sort($found);
		$kept = array_keys(self::keptSites());
		sort($kept);
		$this->assertSame($kept, $found, 'A UUID check outside UuidFormat: use UuidFormat, or list the site here with a keptPatterns() row');

		$rows = array_keys(self::keptPatterns());
		foreach (self::keptSites() as $site => $row) {
			if ($row !== '') {
				$this->assertContains($row, $rows, $site);
			}
		}
	}//end testOnlyUuidFormatAndKeptSitesSpellTheUuidPatternOut()
}//end class
