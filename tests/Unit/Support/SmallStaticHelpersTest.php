<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for static helpers no test called by name:
 * DetectionPatternValidator::matchAllBounded (offsets, refusal of a pattern
 * that does not compile, the backtrack limit put back), DecisionTableEvaluator::
 * effectiveType (aliases, unknown types read as string),
 * RandomSequenceCode::symbolsOf, DraftService::validKey,
 * MagicBulkUpsertSql::rowSlug / managedRowSlug (an explicit null slug in @self
 * clears it only on the managed path), SchemaCatalogue::isClassification,
 * ReadEventVisibility::groupsFrom and StandardProtocolPaths::appRelative.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkUpsertSql;
use OCA\OpenRegister\Middleware\Support\StandardProtocolPaths;
use OCA\OpenRegister\Service\Audit\ReadEventVisibility;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternValidator;
use OCA\OpenRegister\Service\Schemas\RandomSequenceCode;
use OCA\OpenRegister\Service\Schemas\SchemaCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternValidator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\RandomSequenceCode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftService::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkUpsertSql::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\SchemaCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadEventVisibility::class)]
#[CoversClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\StoredGroupIds::class)]
final class SmallStaticHelpersTest extends TestCase {

	public function testMatchAllBoundedReturnsCountErrorAndOffsets(): void {
		[$result, $error, $matches] = (new DetectionPatternValidator())->matchAllBounded('/\d{4}/', 'ab 1234 cd 5678');

		$this->assertSame(2, $result);
		$this->assertSame(PREG_NO_ERROR, $error);
		$this->assertSame([[['1234', 3], ['5678', 11]]], $matches);
	}

	public function testMatchAllBoundedReportsAPatternThatDoesNotCompile(): void {
		[$result, , $matches] = (new DetectionPatternValidator())->matchAllBounded('/(unclosed/', 'text');

		$this->assertFalse($result);
		$this->assertSame([], $matches);
	}

	public function testMatchAllBoundedPutsTheBacktrackLimitBack(): void {
		$original = ini_get('pcre.backtrack_limit');
		ini_set('pcre.backtrack_limit', '4321');
		try {
			(new DetectionPatternValidator())->matchAllBounded('/a/', 'aaa');
			$this->assertSame('4321', ini_get('pcre.backtrack_limit'));
			(new DetectionPatternValidator())->matchAllBounded('/(/', 'aaa');
			$this->assertSame('4321', ini_get('pcre.backtrack_limit'));
		} finally {
			ini_set('pcre.backtrack_limit', (string) $original);
		}
	}

	public function testEffectiveTypeFoldsAliasesAndReadsUnknownAsString(): void {
		$cases = [
			'string' => 'string', 'number' => 'number', 'boolean' => 'boolean', 'date' => 'date',
			'int' => 'number', 'Integer' => 'number', 'LONG' => 'number', 'float' => 'number',
			'double' => 'number', 'decimal' => 'number', 'bool' => 'boolean', 'DateTime' => 'date',
			'timestamp' => 'date', 'text' => 'string', '' => 'string', 'time' => 'string',
		];
		foreach ($cases as $type => $expected) {
			$this->assertSame($expected, DecisionTableEvaluator::effectiveType($type), $type);
		}
	}

	public function testSymbolsOfSplitsMultibyteAlphabets(): void {
		$this->assertSame(['A', 'B'], RandomSequenceCode::symbolsOf('AB'));
		$this->assertSame(['é', 'ß', '€'], RandomSequenceCode::symbolsOf('éß€'));
	}

	public function testSymbolsOfRefusesShortOrRepeatingAlphabets(): void {
		foreach (['', 'A', 'ABA', 'éé'] as $alphabet) {
			try {
				RandomSequenceCode::symbolsOf($alphabet);
				$this->fail('alphabet '.var_export($alphabet, true).' should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('The alphabet needs at least two characters, none repeated.', $e->getMessage());
			}
		}
	}

	public function testValidDraftKeys(): void {
		foreach (['a', 'v2', 'next-release', 'a-1-b', str_repeat('a', 64)] as $key) {
			$this->assertSame($key, DraftService::validKey($key));
		}
	}

	public function testReservedAndMalformedDraftKeysAreRefused(): void {
		try {
			DraftService::validKey('main');
			$this->fail('main should be reserved');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The key "main" is reserved for the published version.', $e->getMessage());
		}

		$sentence = 'A draft key is lower-case letters and digits joined by single hyphens, at most 64 characters.';
		foreach (['', 'Main', 'a--b', '-a', 'a-', 'a_b', 'a b', "a\n", str_repeat('a', 65)] as $key) {
			try {
				DraftService::validKey($key);
				$this->fail('key '.var_export($key, true).' should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame($sentence, $e->getMessage());
			}
		}
	}

	public function testRowSlugPrefersSelfThenObject(): void {
		$this->assertSame('self', MagicBulkUpsertSql::rowSlug(['slug' => 'self'], ['slug' => 'object']));
		$this->assertSame('object', MagicBulkUpsertSql::rowSlug([], ['slug' => 'object']));
		$this->assertSame('object', MagicBulkUpsertSql::rowSlug(['slug' => null], ['slug' => 'object']));
		$this->assertNull(MagicBulkUpsertSql::rowSlug([], []));
	}

	public function testManagedRowSlugKeepsAnExplicitNull(): void {
		$this->assertNull(MagicBulkUpsertSql::managedRowSlug(['slug' => null], ['slug' => 'object']));
		$this->assertSame('', MagicBulkUpsertSql::managedRowSlug(['slug' => ''], ['slug' => 'object']));
		$this->assertSame('self', MagicBulkUpsertSql::managedRowSlug(['slug' => 'self'], ['slug' => 'object']));
		$this->assertSame('object', MagicBulkUpsertSql::managedRowSlug([], ['slug' => 'object']));
		$this->assertNull(MagicBulkUpsertSql::managedRowSlug([], []));
	}

	public function testClassificationIsOneOfFourExactStrings(): void {
		foreach (['open', 'internal', 'confidential', 'strictly-confidential'] as $value) {
			$this->assertTrue(SchemaCatalogue::isClassification($value), $value);
		}

		foreach (['Open', 'secret', 'strictly confidential', '', null, 1, ['open']] as $value) {
			$this->assertFalse(SchemaCatalogue::isClassification($value), var_export($value, true));
		}
	}

	public function testGroupsFromKeepsNonEmptyStringsOnly(): void {
		$this->assertSame(['admin', 'auditors'], ReadEventVisibility::groupsFrom('["admin","auditors"]'));
		$this->assertSame(['admin', 'x'], ReadEventVisibility::groupsFrom('["admin","",null,3,["nested"],"x"]'));
		$this->assertSame(['a', 'b'], ReadEventVisibility::groupsFrom('{"first":"a","second":"b"}'));
		foreach (['', 'not json', '"admin"', '42', 'null', '[]'] as $raw) {
			$this->assertSame([], ReadEventVisibility::groupsFrom($raw), $raw);
		}
	}

	public function testAppRelativeStripsEverythingUpToTheAppRoot(): void {
		$cases = [
			'/apps/openregister/api/objects' => '/api/objects',
			'/index.php/apps/openregister/api/objects' => '/api/objects',
			'index.php/apps/openregister/api/x' => '/api/x',
			'/subdir/index.php/apps/openregister/' => '/',
			'/apps/openregister' => '/apps/openregister',
			'/apps/openregisterx/api' => '/apps/openregisterx/api',
			'/custom_apps/openregister/api' => '/custom_apps/openregister/api',
			'ocs/v2.php/apps/files' => '/ocs/v2.php/apps/files',
			'' => '/',
			'///api' => '/api',
		];
		foreach ($cases as $path => $expected) {
			$this->assertSame($expected, StandardProtocolPaths::appRelative($path), $path);
		}
	}
}
