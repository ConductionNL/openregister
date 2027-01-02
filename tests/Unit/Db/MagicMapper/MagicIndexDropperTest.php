<?php

/**
 * MagicIndexDropper: an index no property asks for any more is dropped, the rest is kept.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicIndexDropper;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/magic-table-columns/spec.md
 */
#[UsesTrait(\OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicIndexDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIdentityIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectHandling::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicIndexDropper::class)]
class MagicIndexDropperTest extends TestCase {

	/**
	 * The statements the dropper ran, in order.
	 *
	 * @var list<string>
	 */
	private array $sql = [];

	/**
	 * The logger the dropper warns on.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * A dropper on a database of this platform.
	 *
	 * @param AbstractPlatform $platform    The database platform.
	 * @param bool             $trgm        Whether pg_trgm is installed.
	 * @param list<string>     $refusedFor  Index names whose DROP throws.
	 *
	 * @return MagicIndexDropper The dropper.
	 */
	private function dropper(AbstractPlatform $platform, bool $trgm=true, array $refusedFor=[]): MagicIndexDropper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql) use ($refusedFor): int {
				foreach ($refusedFor as $name) {
					if (str_contains($sql, $name) === true) {
						throw new RuntimeException('index is in use');
					}
				}

				$this->sql[] = $sql;
				return 0;
			}
		);
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn((int) $trgm);
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturn($result);
		$db->method('prepare')->willReturn($statement);

		return new MagicIndexDropper(db: $db, logger: $this->logger, trgm: new MagicPgTrgmProbe(db: $db, logger: $this->logger));
	}

	/**
	 * A schema with these properties and required names.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param list<string>         $required   The required property names.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $properties, array $required=[]): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		$schema->setRequired($required);
		return $schema;
	}

	private function indexRun(): MagicTableIndexRun {
		return new MagicTableIndexRun(tableName: 'or_t', fullTableName: 'oc_or_t');
	}

	public function testAnIndexWhoseFlagWasSwitchedOffIsDropped(): void {
		$dropped = $this->dropper(new PostgreSQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(['title' => ['type' => 'string']]),
			existing: ['or_t_title_sort_idx', 'or_t_title_facet_idx', 'or_t_title_lower_idx']
		);

		$this->assertSame(['or_t_title_sort_idx', 'or_t_title_facet_idx', 'or_t_title_lower_idx'], $dropped);
		$this->assertSame(
			['DROP INDEX IF EXISTS or_t_title_sort_idx', 'DROP INDEX IF EXISTS or_t_title_facet_idx', 'DROP INDEX IF EXISTS or_t_title_lower_idx'],
			$this->sql
		);
	}

	public function testIndexesThePropertyStillAsksForAreKept(): void {
		$dropped = $this->dropper(new PostgreSQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(
				[
					'status' => ['type' => 'string', 'facetable' => true],
					'rank' => ['type' => 'integer', 'indexed' => true],
				]
			),
			existing: ['or_t_status_facet_idx', 'or_t_status_lower_idx', 'or_t_rank_sort_idx', 'or_t_rank_lower_idx']
		);

		// An integer is not text, so its lower index is no longer asked for.
		$this->assertSame(['or_t_rank_lower_idx'], $dropped);
	}

	public function testTheEqualityIndexOfARequiredPropertyIsKept(): void {
		$dropped = $this->dropper(new PostgreSQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(['code' => ['type' => 'string'], 'note' => ['type' => 'string']], ['code']),
			existing: ['or_t_code_eq_idx', 'or_t_note_eq_idx']
		);

		$this->assertSame(['or_t_note_eq_idx'], $dropped);
	}

	public function testARelatedObjectKeepsItsRelationIndexAndANestedOneLosesIt(): void {
		$dropped = $this->dropper(new PostgreSQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(
				[
					'owner' => ['type' => 'object', '$ref' => 'person', 'objectConfiguration' => ['handling' => 'related-object']],
					'address' => ['type' => 'object', '$ref' => 'address', 'objectConfiguration' => ['handling' => 'nested-object']],
				]
			),
			existing: ['or_t_owner_rel_idx', 'or_t_address_rel_idx']
		);

		$this->assertSame(['or_t_address_rel_idx'], $dropped);
		$this->assertSame(['DROP INDEX IF EXISTS or_t_address_rel_idx'], $this->sql);
	}

	public function testTheBaseNameLowerIndexAndForeignIndexesAreNeverDropped(): void {
		$dropped = $this->dropper(new PostgreSQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(['name' => ['type' => 'string']]),
			existing: ['or_t_name_lower_idx', 'or_t_pkey', 'or_t_title_trgm_idx', 'or_t_ghost_sort_idx']
		);

		$this->assertSame([], $dropped);
	}

	public function testASearchablePropertyKeepsItsLowerIndexOnlyWhenTrigramIsInstalled(): void {
		$schema = $this->schema(['body' => ['type' => 'string', 'searchable' => true]]);

		$existing = ['or_t_body_lower_idx'];
		$kept     = $this->dropper(new PostgreSQLPlatform(), trgm: true)->dropUnasked(run: $this->indexRun(), schema: $schema, existing: $existing);
		$dropped  = $this->dropper(new PostgreSQLPlatform(), trgm: false)->dropUnasked(run: $this->indexRun(), schema: $schema, existing: $existing);

		$this->assertSame([], $kept);
		$this->assertSame(['or_t_body_lower_idx'], $dropped);
	}

	public function testOnMySqlTheDropNamesTheTable(): void {
		$dropped = $this->dropper(new MySQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(['title' => ['type' => 'string', 'indexed' => true]]),
			existing: ['or_t_title_sort_idx', 'or_t_title_lower_idx']
		);

		// Without PostgreSQL no lower index is asked for.
		$this->assertSame(['or_t_title_lower_idx'], $dropped);
		$this->assertSame(['DROP INDEX or_t_title_lower_idx ON oc_or_t'], $this->sql);
	}

	public function testAStaleIdentityIndexIsDroppedWithTheRest(): void {
		$dropped = $this->dropper(new PostgreSQLPlatform())->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(['title' => ['type' => 'string']]),
			existing: ['or_t_identity_0123abcd_idx', 'or_t_identity_short_idx']
		);

		$this->assertSame(['or_t_identity_0123abcd_idx'], $dropped);
	}

	public function testADropThatFailsIsLoggedAndLeftOutOfTheResult(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Could not drop an index no property asks for',
			['tableName' => 'or_t', 'index' => 'or_t_title_sort_idx', 'error' => 'index is in use']
		);

		$dropped = $this->dropper(new PostgreSQLPlatform(), refusedFor: ['or_t_title_sort_idx'])->dropUnasked(
			run: $this->indexRun(),
			schema: $this->schema(['title' => ['type' => 'string']]),
			existing: ['or_t_title_sort_idx', 'or_t_title_facet_idx']
		);

		$this->assertSame(['or_t_title_facet_idx'], $dropped);
	}

	public function testWantsLowerIndexOnlyForTextWithAFlagOnPostgres(): void {
		$dropper  = $this->dropper(new PostgreSQLPlatform());
		$postgres = $this->indexRun();
		$postgres->isPostgres = true;
		$mysql = $this->indexRun();

		$this->assertTrue($dropper->wantsLowerIndex(run: $postgres, propertyConfig: ['type' => 'string', 'indexed' => true]));
		$this->assertFalse($dropper->wantsLowerIndex(run: $postgres, propertyConfig: ['type' => 'string']));
		$this->assertFalse($dropper->wantsLowerIndex(run: $postgres, propertyConfig: ['type' => 'string', 'format' => 'date', 'indexed' => true]));
		$this->assertFalse($dropper->wantsLowerIndex(run: $mysql, propertyConfig: ['type' => 'string', 'indexed' => true]));
	}
}
