<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of MagicTableIdentityIndex naming: the columns an identity
 * constraint names, the hashed index name, and which existing identity
 * indexes are stale (every identity index but the wanted one, none of the
 * table's other indexes).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicTableIdentityIndex;
use OCA\OpenRegister\Db\Schema;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIdentityIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
final class MagicTableIdentityIndexNamesTest extends TestCase {

	private function index(): MagicTableIdentityIndex {
		return new MagicTableIdentityIndex($this->createStub(IDBConnection::class), $this->createStub(LoggerInterface::class));
	}//end index()

	private function schema(array $configuration, array $properties): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	public function testColumnsOfTheIdentityConstraint(): void {
		$schema = $this->schema(
			['uniqueConstraints' => [['properties' => ['kvkNummer', 'vestigingsNummer'], 'identity' => true]]],
			['kvkNummer' => ['type' => 'string'], 'vestigingsNummer' => ['type' => 'string']]
		);

		$this->assertSame(['kvk_nummer', 'vestigings_nummer'], $this->index()->columns($schema));
	}//end testColumnsOfTheIdentityConstraint()

	public function testNoColumnsWithoutAnIdentityOrForAnUndeclaredProperty(): void {
		$index = $this->index();

		$this->assertNull($index->columns($this->schema([], ['a' => ['type' => 'string']])));
		$this->assertNull($index->columns($this->schema(['uniqueConstraints' => [['properties' => ['a']]]], ['a' => ['type' => 'string']])));
		$this->assertNull(
			$index->columns($this->schema(['uniqueConstraints' => [['properties' => ['a', 'b'], 'identity' => true]]], ['a' => ['type' => 'string']]))
		);
	}//end testNoColumnsWithoutAnIdentityOrForAnUndeclaredProperty()

	public function testNameHashesTheColumns(): void {
		$index = $this->index();

		$this->assertSame('t1_identity_' . substr(md5('a,b'), 0, 8) . '_idx', $index->name('t1', ['a', 'b']));
		$this->assertNotSame($index->name('t1', ['a', 'b']), $index->name('t1', ['b', 'a']));
	}//end testNameHashesTheColumns()

	public function testStaleKeepsOnlyTheWantedIdentityIndex(): void {
		$index  = $this->index();
		$schema = $this->schema(
			['uniqueConstraints' => [['properties' => ['code'], 'identity' => true]]],
			['code' => ['type' => 'string']]
		);
		$wanted = $index->name('or_1_2', ['code']);
		$old    = $index->name('or_1_2', ['other']);

		$existing = [
			$wanted,
			$old,
			'or_1_2_code_idx',
			'or_1_20_identity_abcdef12_idx',
			'or_1_2_identity_ABCDEF12_idx',
			'xor_1_2_identity_abcdef12_idx',
		];

		$this->assertSame([$old], $index->stale('or_1_2', $schema, $existing));
	}//end testStaleKeepsOnlyTheWantedIdentityIndex()

	public function testWithoutAnIdentityEveryIdentityIndexIsStale(): void {
		$index = $this->index();
		$old   = $index->name('or_1_2', ['code']);

		$this->assertSame([$old], $index->stale('or_1_2', $this->schema([], []), ['x' => 'or_1_2_lower_idx', 'y' => $old]));
	}//end testWithoutAnIdentityEveryIdentityIndexIsStale()
}//end class
