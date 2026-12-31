<?php

/**
 * A single-table search takes every form of `_order`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use LogicException;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\EncryptedFieldSortException;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SortRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableSearch::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterLanguages::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EncryptedOrderRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FieldOrder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
class MagicSearchHandlerOrderFormsTest extends TestCase {
	/**
	 * The ORDER BY the search built.
	 *
	 * @var array<int, string>
	 */
	private array $orderBy = [];

	/**
	 * The forms, and the ORDER BY each gives.
	 *
	 * @return array<string, array{0: mixed, 1: array<int, string>}>
	 */
	public static function forms(): array {
		return [
			'a map' => [['title' => 'desc'], ['LOWER(CAST("t"."title" AS TEXT)) DESC', '"t"."title" DESC', '"t"."_id" ASC']],
			'a map as JSON' => ['{"title":"desc"}', ['LOWER(CAST("t"."title" AS TEXT)) DESC', '"t"."title" DESC', '"t"."_id" ASC']],
			'a list of names' => [['title'], ['LOWER(CAST("t"."title" AS TEXT)) ASC', '"t"."title" ASC', '"t"."_id" ASC']],
			'the list GraphQL sends' => [
				'[{"field":"title","direction":"DESC"}]',
				['LOWER(CAST("t"."title" AS TEXT)) DESC', '"t"."title" DESC', '"t"."_id" ASC'],
			],
			'one name' => ['title', ['LOWER(CAST("t"."title" AS TEXT)) ASC', '"t"."title" ASC', '"t"."_id" ASC']],
			'a list for a direction' => [['title' => ['desc']], ['LOWER(CAST("t"."title" AS TEXT)) ASC', '"t"."title" ASC', '"t"."_id" ASC']],
			'a digit-only property' => [[7 => 'desc'], ['LOWER(CAST("t"."7" AS TEXT)) DESC', '"t"."7" DESC', '"t"."_id" ASC']],
			'nothing usable keeps the stable default' => [[5], ['"t"."_id" ASC']],
		];
	}//end forms()

	/**
	 * Each form orders the search, and none ends in a TypeError.
	 *
	 * The map form `_order[title]=desc` orders on that field descending (the first row of the provider).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-sort-direction-is-expressed-with-order
	 * @e2e zoeken-filteren::sort-direction-is-expressed-with-order
	 *
	 * @param mixed              $order    The `_order` value.
	 * @param array<int, string> $expected The ORDER BY.
	 *
	 * @return void
	 */
	#[DataProvider('forms')]
	public function testEveryFormOrdersTheSearch(mixed $order, array $expected): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string'], '7' => ['type' => 'string']]);

		try {
			$this->handler()->searchTable(query: ['_order' => $order], tableSearch: new TableSearch(table: new RegisterSchema(register: new Register(), schema: $schema), tableName: 'magic'));
			$this->fail('The builder stops the search right after the order.');
		} catch (LogicException $stopped) {
			$this->assertSame('ordered', $stopped->getMessage());
		}

		$this->assertSame($expected, $this->orderBy);
	}//end testEveryFormOrdersTheSearch()

	/**
	 * A handler whose filtered query is a builder that records the order.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(): MagicSearchHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		$handler = $this->getMockBuilder(MagicSearchHandler::class)
			->setConstructorArgs(
				[
					new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
						db: $db,
						logger: $logger,
						schemaTypeConverter: new SchemaTypeConverter(),
						dateTimeNormalizer: new DateTimeNormalizer($logger)
					),
					new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
						rbacHandler: $this->createMock(MagicRbacHandler::class),
						organizationHandler: $this->createMock(MagicOrganizationHandler::class),
						relatedRows: $this->createMock(RelatedRowQueryApplier::class)
					)
				]
			)
			->onlyMethods(['buildFilteredQuery'])
			->getMock();
		$handler->method('buildFilteredQuery')->willReturn($this->queryBuilder());

		return $handler;
	}//end handler()

	/**
	 * A builder that records ORDER BY and stops at the page limit.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('getColumnName')->willReturnCallback(
			static fn (string $column, string $alias = ''): string => "\"{$alias}\".\"{$column}\""
		);
		$qb->method('createFunction')->willReturnCallback(
			function (string $call): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($call);
				return $function;
			}
		);
		$qb->method('addOrderBy')->willReturnCallback(
			function ($sort, $direction = null) use ($qb) {
				$this->orderBy[] = trim(self::quoted($sort) . ' ' . (string) $direction);
				return $qb;
			}
		);
		$qb->method('setMaxResults')->willThrowException(new LogicException('ordered'));

		return $qb;
	}//end queryBuilder()

	/**
	 * Quote an order term the way Nextcloud's QueryBuilder::addOrderBy() does on
	 * PostgreSQL: a function is used as it is, a string is quoted again.
	 *
	 * @param mixed $sort The order term.
	 *
	 * @return string
	 */
	private static function quoted(mixed $sort): string {
		if ($sort instanceof IQueryFunction) {
			return (string) $sort;
		}

		if (str_contains((string) $sort, '.') === true) {
			[$alias, $column] = explode('.', (string) $sort, 2);
			return '"' . $alias . '"."' . $column . '"';
		}

		return '"' . $sort . '"';
	}//end quoted()
	/**
	 * The ORDER BY one `_order` value gives on a schema with a string, a date-time and an encrypted property.
	 *
	 * @param mixed $order The `_order` value.
	 *
	 * @return array<int, string>
	 */
	private function orderOf(mixed $order): array {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'status' => ['type' => 'string'],
				'aanmaakdatum' => ['type' => 'string', 'format' => 'date-time'],
				'secret' => ['type' => 'string', 'x-openregister-encrypted' => true],
			]
		);
		$this->orderBy = [];

		try {
			$this->handler()->searchTable(query: ['_order' => $order], tableSearch: new TableSearch(table: new RegisterSchema(register: new Register(), schema: $schema), tableName: 'magic'));
			$this->fail('The builder stops the search right after the order.');
		} catch (LogicException $stopped) {
			$this->assertSame('ordered', $stopped->getMessage(), 'the order is set before the page limit');
		}

		return $this->orderBy;
	}//end orderOf()

	/**
	 * `_order={"aanmaakdatum":"DESC"}` orders on that column descending.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-single-field-sort-on-schema-property
	 *
	 * @return void
	 */
	public function testASingleFieldSortsOnItsColumn(): void {
		$this->assertSame(['"t"."aanmaakdatum" DESC', '"t"."_id" ASC'], $this->orderOf(['aanmaakdatum' => 'DESC']));
	}//end testASingleFieldSortsOnItsColumn()

	/**
	 * Two fields order in the given sequence, each in its own direction, before the page limit.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-multi-field-sort
	 *
	 * @return void
	 */
	public function testSeveralFieldsSortInTheGivenSequence(): void {
		$this->assertSame(
			['LOWER(CAST("t"."status" AS TEXT)) ASC', '"t"."status" ASC', '"t"."aanmaakdatum" DESC', '"t"."_id" ASC'],
			$this->orderOf(['status' => 'ASC', 'aanmaakdatum' => 'DESC'])
		);
	}//end testSeveralFieldsSortInTheGivenSequence()

	/**
	 * `@self.created` sorts on the `_created` metadata column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-sort-by-metadata-field-using-self-prefix
	 *
	 * @return void
	 */
	public function testASelfPrefixedFieldSortsOnTheMetadataColumn(): void {
		$this->assertSame(['"t"."_created" DESC', '"t"."_id" ASC'], $this->orderOf(['@self.created' => 'DESC']));
	}//end testASelfPrefixedFieldSortsOnTheMetadataColumn()

	/**
	 * `field:direction` in any case orders like the map, an entry naming no field
	 * is left out, and an encrypted property is refused in every form.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-every-form-of-order-orders-the-same
	 *
	 * @return void
	 */
	public function testEveryFormAgreesSkipsBlanksAndRefusesTheSameField(): void {
		$descending = ['LOWER(CAST("t"."title" AS TEXT)) DESC', '"t"."title" DESC', '"t"."_id" ASC'];
		$this->assertSame($descending, $this->orderOf(['title' => 'desc']));
		$this->assertSame($descending, $this->orderOf('title:desc'));
		$this->assertSame($descending, $this->orderOf(['', 'title:Desc']));
		$this->assertSame($descending, $this->orderOf([['field' => '', 'direction' => 'desc'], ['field' => 'title', 'direction' => 'DESC']]));

		foreach ([['secret' => 'asc'], 'secret', 'secret:desc', '[{"field":"secret"}]', ['secret']] as $form) {
			try {
				$this->orderOf($form);
				$this->fail('an encrypted property was sorted on: '.json_encode($form));
			} catch (EncryptedFieldSortException $refused) {
				$this->assertStringContainsString('"secret"', $refused->getMessage());
			}
		}
	}//end testEveryFormAgreesSkipsBlanksAndRefusesTheSameField()
}//end class
