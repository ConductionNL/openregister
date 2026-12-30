<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\TranslatableValueMatch;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An exact filter on a translatable property finds a stored language map holding the value.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-search-must-support-cross-language-and-language-specific-queries
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\TranslatableValueMatch::class)]
final class TranslatableValueMatchTest extends TestCase {

	private const VALUE = 'Basis/één "A"';

	/**
	 * The ids of the rows the condition selects from a column of stored texts.
	 *
	 * @param array<string, string|null> $rows  Row id to stored column text.
	 * @param string                     $value The value filtered on.
	 *
	 * @return list<string>
	 */
	private static function matching(array $rows, string $value): array {
		$db = new PDO('sqlite::memory:');
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec('CREATE TABLE t (id TEXT, naam TEXT)');
		$insert = $db->prepare('INSERT INTO t VALUES (?, ?)');
		foreach ($rows as $id => $text) {
			$insert->execute([$id, $text]);
		}

		$match    = new TranslatableValueMatch(new SqlitePlatform());
		$patterns = array_map(static fn (string $pattern): string => (string)$db->quote($pattern), $match->patterns($value));
		$sql      = $match->conditionSql('naam', 'naam = ' . $db->quote($value), $patterns);

		return $db->query('SELECT id FROM t WHERE ' . $sql . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
	}

	public function testAMapHoldingTheValueInAnyLanguageMatchesAndNothingElse(): void {
		$rows = [
			'a-plain'           => self::VALUE,
			'b-map-default'     => json_encode(['nl' => self::VALUE]),
			'c-map-second'      => json_encode(['nl' => 'Anders', 'en' => self::VALUE]),
			'd-map-unescaped'   => json_encode(['nl' => self::VALUE], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'e-map-spaced'      => '{"nl": ' . json_encode(self::VALUE, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '}',
			'f-longer-value'    => json_encode(['nl' => self::VALUE . ' extra']),
			'g-value-as-key'    => json_encode([self::VALUE => 'iets']),
			'h-inside-a-string' => json_encode(['nl' => 'x:"' . self::VALUE . '"']),
			'i-other'           => json_encode(['nl' => 'Basis']),
			'j-null'            => null,
		];

		$this->assertSame(['a-plain', 'b-map-default', 'c-map-second', 'd-map-unescaped', 'e-map-spaced'], self::matching($rows, self::VALUE));
	}

	public function testLikeWildcardsInTheValueMatchLiterally(): void {
		$rows = [
			'a-literal' => json_encode(['nl' => '50%_off']),
			'b-wild'    => json_encode(['nl' => '50xyoff']),
		];

		$this->assertSame(['a-literal'], self::matching($rows, '50%_off'));
	}

	public function testThePatternsAreDistinctAndTheConditionFitsEachPlatform(): void {
		$this->assertSame(['{%:"plain"%', '{%: "plain"%'], (new TranslatableValueMatch(new MySQLPlatform()))->patterns('plain'));

		$this->assertSame(
			'(eq OR CAST(c AS TEXT) LIKE :p)',
			(new TranslatableValueMatch(new PostgreSQLPlatform()))->conditionSql('c', 'eq', [':p'])
		);
		$this->assertSame(
			'(eq OR CAST(c AS CHAR) LIKE :p OR CAST(c AS CHAR) LIKE :q)',
			(new TranslatableValueMatch(new MySQLPlatform()))->conditionSql('c', 'eq', [':p', ':q'])
		);
		$this->assertSame(
			"(eq OR CAST(c AS TEXT) LIKE :p ESCAPE '\\')",
			(new TranslatableValueMatch(new SqlitePlatform()))->conditionSql('c', 'eq', [':p'])
		);
	}
}
