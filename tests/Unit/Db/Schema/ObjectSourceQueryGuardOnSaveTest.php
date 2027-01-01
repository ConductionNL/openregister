<?php

/**
 * A database source's query is guarded when the schema configuration is saved.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectSourceQueryRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
final class ObjectSourceQueryGuardOnSaveTest extends TestCase {

	/**
	 * A configuration whose object source reads the given query.
	 *
	 * @param string $query    The query.
	 * @param string $provider The provider.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private static function sourced(string $query, string $provider = 'dbal-source'): array {
		return [
			'x-openregister-object-source' => [
				'provider' => $provider,
				'readOnly' => true,
				'config' => ['sourceId' => 4, 'query' => $query],
			],
		];
	}//end sourced()

	public function testAJoinIsSaved(): void {
		$query = 'SELECT p.id, p.name, o.title FROM people p JOIN orgs o ON o.id = p.org_id';
		$schema = new Schema();

		$schema->setConfiguration(self::sourced($query));
		CheckedSchema::settled($schema);

		$this->assertSame($query, $schema->getObjectSource()['config']['query']);
	}//end testAJoinIsSaved()

	public function testADataChangingQueryFailsTheWholeSaveAndKeepsTheStoredConfiguration(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => ['sourceId' => 4, 'table' => 'people']]]);
		CheckedSchema::settled($schema);

		try {
			$schema->setConfiguration(self::sourced('WITH gone AS (DELETE FROM people RETURNING id) SELECT * FROM gone'));
			CheckedSchema::settled($schema);
			$this->fail('A query that deletes must not be saved.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(
				'x-openregister-object-source.config.query was refused: A query-backed schema may not use "DELETE".',
				$e->getMessage()
			);
		}

		$this->assertSame('people', $schema->getObjectSource()['config']['table'], 'The stored source is left as it was.');
		$this->assertArrayNotHasKey('query', $schema->getObjectSource()['config']);
	}//end testADataChangingQueryFailsTheWholeSaveAndKeepsTheStoredConfiguration()

	/**
	 * The scenario's own statement: an UPDATE hidden in a CTE behind a SELECT
	 * refuses the save, and the refusal names UPDATE.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md#scenario-a-statement-that-writes-is-refused
	 */
	public function testAnUpdateInsideACteRefusesTheSaveNamingUpdate(): void {
		$schema = new Schema();

		try {
			$schema->setConfiguration(self::sourced("WITH x AS (UPDATE permit SET status = 'x' RETURNING *) SELECT * FROM x"));
			CheckedSchema::settled($schema);
			$this->fail('A query that updates must not be saved.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(
				'x-openregister-object-source.config.query was refused: A query-backed schema may not use "UPDATE".',
				$e->getMessage()
			);
		}

		$this->assertArrayNotHasKey('query', ($schema->getObjectSource()['config'] ?? []));
	}//end testAnUpdateInsideACteRefusesTheSaveNamingUpdate()

	/**
	 * The scenario's own join is saved as the schema's source.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md#scenario-a-makers-join-becomes-a-table
	 */
	public function testTheMakersJoinIsSaved(): void {
		$query  = 'SELECT p.id, p.status, a.naam FROM permit p JOIN applicant a ON a.id = p.applicant_id';
		$schema = new Schema();
		$schema->setConfiguration(self::sourced($query));
		CheckedSchema::settled($schema);

		$this->assertSame($query, $schema->getObjectSource()['config']['query']);
	}//end testTheMakersJoinIsSaved()

	public function testTwoStatementsAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('only one statement');

		$schema = new Schema();
		$schema->setConfiguration(self::sourced('SELECT 1; DROP TABLE people'));
		CheckedSchema::settled($schema);
	}//end testTwoStatementsAreRefused()

	public function testAKeywordInsideALiteralOrAHashCommentIsNotARefusal(): void {
		$query = "SELECT id FROM people WHERE note = 'update later' # delete when migrated\n";
		$schema = new Schema();

		$schema->setConfiguration(self::sourced($query));
		CheckedSchema::settled($schema);

		$this->assertSame($query, $schema->getObjectSource()['config']['query']);
	}//end testAKeywordInsideALiteralOrAHashCommentIsNotARefusal()

	public function testAnotherProvidersConfigIsNotReadAsSql(): void {
		$schema = new Schema();

		$schema->setConfiguration(self::sourced('update the list weekly', 'tables'));
		CheckedSchema::settled($schema);

		$this->assertSame('tables', $schema->getObjectSource()['provider']);
	}//end testAnotherProvidersConfigIsNotReadAsSql()

	public function testATableSourceWithoutAQueryIsSaved(): void {
		$schema = new Schema();

		$config = ['sourceId' => 4, 'table' => 'people', 'query' => ' '];
		$schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => $config]]);
		CheckedSchema::settled($schema);

		$this->assertSame('people', $schema->getObjectSource()['config']['table']);
	}//end testATableSourceWithoutAQueryIsSaved()
	public function testHydrateFailsOnARefusedQueryAndKeepsTheStoredConfiguration(): void {
		// The create/update path (SchemaMapper -> Schema::hydrate) must not
		// turn the refusal into a null configuration: the schema would lose
		// its object source and read as an ordinary, writable one.
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => ['sourceId' => 4, 'table' => 'people']]]);
		CheckedSchema::settled($schema);

		try {
			CheckedSchema::settled($schema->hydrate(['configuration' => self::sourced('SELECT 1; DROP TABLE people')]));
			$this->fail('hydrate() must refuse a query that is not a single read.');
		} catch (ObjectSourceQueryRefusedException $e) {
			$this->assertStringStartsWith('x-openregister-object-source.config.query was refused: ', $e->getMessage());
		}

		$this->assertSame('people', $schema->getObjectSource()['config']['table'], 'The stored source is left as it was.');
		$this->assertArrayNotHasKey('query', $schema->getObjectSource()['config']);
	}//end testHydrateFailsOnARefusedQueryAndKeepsTheStoredConfiguration()

	public function testHydrateFromJsonTextAlsoFailsOnARefusedQuery(): void {
		$this->expectException(ObjectSourceQueryRefusedException::class);

		CheckedSchema::settled((new Schema())->hydrate(['configuration' => json_encode(self::sourced('UPDATE people SET name = 1'))]));
	}//end testHydrateFromJsonTextAlsoFailsOnARefusedQuery()

	public function testHydrateStillSavesAReadQuery(): void {
		$query = 'SELECT id, name FROM people';
		$schema = CheckedSchema::settled((new Schema())->hydrate(['configuration' => self::sourced($query)]));

		$this->assertSame($query, $schema->getObjectSource()['config']['query']);
	}//end testHydrateStillSavesAReadQuery()

	public function testHydrateStillNullsAnUnreadableConfiguration(): void {
		$schema = CheckedSchema::settled((new Schema())->hydrate(['configuration' => '{not json']));

		$this->assertNull($schema->getConfiguration());
	}//end testHydrateStillNullsAnUnreadableConfiguration()

}//end class
