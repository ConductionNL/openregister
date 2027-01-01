<?php

/**
 * A filter can match one element of an array property: dossiq's case list
 * filters a case type's fields on the answers a case carries in `properties[]`
 * (`{ propertyDefinition, name, value }`), through
 * `_element[properties][propertyDefinition]=…&_element[properties][value][gte]=…`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-filter-can-match-one-element-of-an-array-property
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\ArrayElementFilter;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\NestedPathTarget;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * `_element` blocks: parsing, SQL on both platforms, and the handler's guards.
 */
class ArrayElementFilterTest extends TestCase {

	/**
	 * The case shape the filter is written for.
	 *
	 * @var array<string,mixed>
	 */
	private const PROPERTIES = [
		'title'      => ['type' => 'string'],
		'properties' => ['type' => 'array', 'items' => ['type' => 'object']],
		'secrets'    => ['type' => 'array', 'x-openregister-encrypted' => true],
	];

	/**
	 * Predicates the handler added.
	 *
	 * @var string[]
	 */
	private array $captured = [];

	/**
	 * Bind a value as `:value`.
	 *
	 * @return callable
	 */
	private static function bind(): callable {
		return static fn (string $value): string => ':'.$value;
	}//end bind()

	/**
	 * One unnumbered block is one element; numbered blocks are one element each.
	 *
	 * @return void
	 */
	public function testBlocksAreReadPerElement(): void {
		$filter = new ArrayElementFilter();
		$this->assertSame([], $filter->blocks(query: ['title' => 'x']));
		$this->assertSame(
			[['root' => 'properties', 'fields' => ['propertyDefinition' => 'pd-7', 'value' => ['gte' => '100']]]],
			$filter->blocks(query: ['_element' => ['properties' => ['propertyDefinition' => 'pd-7', 'value' => ['gte' => '100']]]])
		);
		$this->assertCount(
			2,
			$filter->blocks(query: ['_element' => ['properties' => [['propertyDefinition' => 'pd-7'], ['propertyDefinition' => 'pd-8']]]])
		);
	}//end testBlocksAreReadPerElement()

	/**
	 * A block that names no fields refuses rather than matching everything.
	 *
	 * @return void
	 */
	public function testAnEmptyBlockRefuses(): void {
		$this->expectException(InvalidArgumentException::class);
		(new ArrayElementFilter())->blocks(query: ['_element' => ['properties' => []]]);
	}//end testAnEmptyBlockRefuses()

	/**
	 * Every malformed block is the refusal the API answers with HTTP 400, never a 500.
	 *
	 * @return void
	 */
	public function testAMalformedBlockIsTheRefusalTheApiAnswersWith400(): void {
		$malformed = [
			'not a map'               => ['_element' => 'x'],
			'empty map'               => ['_element' => []],
			'property without fields' => ['_element' => ['properties' => 'x']],
			'numbered non-map block'  => ['_element' => ['properties' => ['x']]],
		];
		foreach ($malformed as $case => $query) {
			try {
				(new ArrayElementFilter())->blocks(query: $query);
				$this->fail($case . ' was not refused');
			} catch (RelatedRowFilterNotSupportedException $e) {
				$this->assertStringContainsString('_element', $e->getMessage(), $case);
			}
		}
	}//end testAMalformedBlockIsTheRefusalTheApiAnswersWith400()

	/**
	 * PostgreSQL: one EXISTS over json_array_elements, every field on the same element.
	 *
	 * @return void
	 */
	public function testPostgresMatchesOneElementOnEveryField(): void {
		$sql = (new ArrayElementFilter())->condition(
			column: new NestedPathTarget(expression: 't.properties', bind: self::bind(), isPostgres: true),
			fields: ['propertyDefinition' => 'pd-7', 'value' => ['in' => ['a', 'b']]]
		);

		$this->assertStringStartsWith(
			'EXISTS (SELECT 1 FROM json_array_elements(CASE WHEN json_typeof(t.properties::json)',
			(string)$sql
		);
		$this->assertStringContainsString("(cn_el.e #>> '{propertyDefinition}') = :pd-7 AND ", (string)$sql);
		$this->assertStringContainsString("(cn_el.e #>> '{value}') IN (:a, :b)", (string)$sql);
	}//end testPostgresMatchesOneElementOnEveryField()

	/**
	 * A case-type answer is bounded as a number on the element whose definition matches:
	 * 120 passes `gte 100` and 80 does not, which a text comparison would get wrong.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-a-case-type-field-on-the-case-list
	 *
	 * @return void
	 */
	public function testABoundOnTheAnswerComparesItAsANumberOnTheSameElement(): void {
		$fields = ['propertyDefinition' => 'pd-7', 'value' => ['gte' => 100]];

		$postgres = (string)(new ArrayElementFilter())->condition(
			column: new NestedPathTarget(expression: 't.properties', bind: self::bind(), isPostgres: true),
			fields: $fields
		);
		$this->assertStringEndsWith(
			"WHERE (cn_el.e #>> '{propertyDefinition}') = :pd-7 AND "
			."(CASE WHEN (cn_el.e #>> '{value}') ~ '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST((cn_el.e #>> '{value}') AS NUMERIC) END) >= :100)",
			$postgres
		);
		$this->assertSame(1, substr_count($postgres, 'EXISTS ('));

		$mysql = (string)(new ArrayElementFilter())->condition(
			column: new NestedPathTarget(expression: 't.properties', bind: self::bind(), isPostgres: false),
			fields: $fields
		);
		$this->assertStringEndsWith(
			"WHERE JSON_UNQUOTE(JSON_EXTRACT(cn_el.e, '$.propertyDefinition')) = :pd-7 AND "
			."CAST(JSON_UNQUOTE(JSON_EXTRACT(cn_el.e, '$.value')) AS DECIMAL(30,10)) >= :100)",
			$mysql
		);
	}//end testABoundOnTheAnswerComparesItAsANumberOnTheSameElement()

	/**
	 * MariaDB/MySQL: the same through JSON_TABLE.
	 *
	 * @return void
	 */
	public function testMysqlReadsTheElementsThroughJsonTable(): void {
		$sql = (new ArrayElementFilter())->condition(
			column: new NestedPathTarget(expression: 't.properties', bind: self::bind(), isPostgres: false),
			fields: ['propertyDefinition' => 'pd-7']
		);

		$this->assertStringContainsString("JSON_TABLE(CASE WHEN JSON_TYPE(t.properties) = 'ARRAY'", (string)$sql);
		$this->assertStringContainsString("JSON_UNQUOTE(JSON_EXTRACT(cn_el.e, '$.propertyDefinition')) = :pd-7", (string)$sql);
	}//end testMysqlReadsTheElementsThroughJsonTable()

	/**
	 * A field name that could leave the JSON path writes no SQL.
	 *
	 * @return void
	 */
	public function testAFieldNameOutsideAPlainNameWritesNothing(): void {
		$sql = (new ArrayElementFilter())->condition(
			column: new NestedPathTarget(expression: 't.properties', bind: self::bind(), isPostgres: true),
			fields: ["value') OR 1=1 --" => 'x']
		);
		$this->assertNull($sql);
	}//end testAFieldNameOutsideAPlainNameWritesNothing()

	/**
	 * The handler narrows a list by a block on a readable array property.
	 *
	 * @return void
	 */
	public function testTheListIsNarrowedByABlock(): void {
		$captured = $this->apply(query: ['_element' => ['properties' => ['propertyDefinition' => 'pd-7', 'value' => 'ja']]]);

		$this->assertCount(1, $captured);
		$this->assertStringContainsString("(cn_el.e #>> '{value}') = :ja", $captured[0]);
	}//end testTheListIsNarrowedByABlock()

	/**
	 * A property that is not an array, or one the caller may not read, matches nothing.
	 *
	 * @return void
	 */
	public function testANonArrayOrUnreadablePropertyMatchesNothing(): void {
		$this->assertSame(['1 = 0'], $this->apply(query: ['_element' => ['title' => ['x' => 'y']]]));
		$this->assertSame(['1 = 0'], $this->apply(query: ['_element' => ['properties' => ['value' => 'ja']]], mayRead: false));
	}//end testANonArrayOrUnreadablePropertyMatchesNothing()

	/**
	 * An encrypted array property refuses: its column holds ciphertext.
	 *
	 * @return void
	 */
	public function testAnEncryptedPropertyRefuses(): void {
		$this->expectException(EncryptedFieldFilterException::class);
		$this->apply(query: ['_element' => ['secrets' => ['value' => 'x']]]);
	}//end testAnEncryptedPropertyRefuses()

	/**
	 * The raw UNION path refuses `_element` instead of answering the unfiltered set.
	 *
	 * @return void
	 */
	public function testTheUnionPathRefuses(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->handler(mayRead: true, postgres: true)->refuseRelatedRowFilters(query: ['_element' => ['properties' => ['value' => 'x']]]);
	}//end testTheUnionPathRefuses()

	/**
	 * The raw UNION path refuses `_ref` too, so a cross-schema query never answers without it.
	 *
	 * @return void
	 */
	public function testTheUnionPathRefusesARefBlock(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage("'_ref' filters are not supported on a query across several schemas");
		$this->handler(mayRead: true, postgres: true)->refuseRelatedRowFilters(query: ['_ref' => ['aanvrager' => ['woonplaats' => 'x']]]);
	}//end testTheUnionPathRefusesARefBlock()

	/**
	 * Run applyArrayElementFilters() and return what it added.
	 *
	 * @param array<string,mixed> $query   The request query.
	 * @param bool                $mayRead Whether the caller may read the property.
	 *
	 * @return string[]
	 */
	private function apply(array $query, bool $mayRead=true): array {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);

		$this->captured = [];

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => ':'.$value);
		$qb->method('andWhere')->willReturnCallback(
			function (...$predicates) use ($qb) {
				foreach ($predicates as $predicate) {
					$this->captured[] = (string)$predicate;
				}

				return $qb;
			}
		);

		$method = new ReflectionMethod(MagicSearchHandler::class, 'applyArrayElementFilters');
		$method->invoke($this->handler(mayRead: $mayRead, postgres: true), new TableFilterRun(qb: $qb, query: $query, table: new MagicReadTable(schema: $schema)));

		return $this->captured;
	}//end apply()

	/**
	 * The handler on a connection double.
	 *
	 * @param bool $mayRead  Whether the caller may read the property.
	 * @param bool $postgres Whether the platform is PostgreSQL.
	 *
	 * @return MagicSearchHandler
	 */
	private function handler(bool $mayRead, bool $postgres): MagicSearchHandler {
		$db = $this->createMock(IDBConnection::class);
		$platform = $this->createMock(PostgreSQL120Platform::class);
		if ($postgres === false) {
			$platform = $this->createMock(MySQL80Platform::class);
		}

		$db->method('getDatabasePlatform')->willReturn($platform);
		$logger  = $this->createMock(LoggerInterface::class);
		$related = $this->createMock(RelatedRowQueryApplier::class);
		$related->method('mayReadProperty')->willReturn($mayRead);

		return new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer(logger: $logger)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $related
			)
		);
	}//end handler()
}//end class
