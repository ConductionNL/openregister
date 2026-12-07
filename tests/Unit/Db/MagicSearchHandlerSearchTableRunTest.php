<?php

/**
 * A single-table search runs to the end: the count, the page offset and the relevance score.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\SearchFolding;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler
 * @uses   \OCA\OpenRegister\Support\OrderParameter
 * @uses   \OCA\OpenRegister\Support\QueryLimit
 * @uses   \OCA\OpenRegister\Db\MagicMapper\SortRequest
 * @uses   \OCA\OpenRegister\Db\MagicMapper\SearchFolding
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\DateTimeNormalizer
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicReadTable
 * @uses \OCA\OpenRegister\Db\MagicMapper\TableSearch
 * @uses \OCA\OpenRegister\Db\RegisterSchema
 * @uses \OCA\OpenRegister\Db\Register\RegisterLanguages
 * @uses \OCA\OpenRegister\Service\Search\SearchGrammar
 * @uses   \OCA\OpenRegister\Db\MagicMapper\EncryptedOrderRefusal
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Service\Object\SchemaTypeConverter
 */
class MagicSearchHandlerSearchTableRunTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A handler whose filtered query is a recording builder.
	 *
	 * @param bool              $trigram Whether pg_trgm is available.
	 * @param SearchFolding|null $folding The accent folding of the search.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(bool $trigram = false, ?SearchFolding $folding = null): MagicSearchHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		$handler = $this->getMockBuilder(MagicSearchHandler::class)
			->setConstructorArgs(
				[
					$db,
					$logger,
					$this->createMock(MagicRbacHandler::class),
					$this->createMock(MagicOrganizationHandler::class),
					new SchemaTypeConverter(),
					new DateTimeNormalizer($logger),
					$this->createMock(RelatedRowQueryApplier::class),
				]
			)
			->onlyMethods(['buildFilteredQuery', 'hasPgTrgmExtension', 'searchFolding'])
			->getMock();
		$handler->method('buildFilteredQuery')->willReturnCallback(fn () => $this->recordingBuilder());
		$handler->method('hasPgTrgmExtension')->willReturn($trigram);
		$handler->method('searchFolding')->willReturn($folding);

		return $handler;
	}//end handler()

	/**
	 * A search of the table `magic` of a schema with a title.
	 *
	 * @return TableSearch The search.
	 */
	private static function table(): TableSearch {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);

		return new TableSearch(table: new RegisterSchema(register: new Register(), schema: $schema), tableName: 'magic');
	}//end table()

	/**
	 * The logged calls whose method is one of the given names.
	 *
	 * @param array<int, string> $names The method names.
	 *
	 * @return array<int, string> The calls, without the builder tag.
	 */
	private function calls(array $names): array {
		$pattern = '/^#\d+ (' . implode('|', $names) . ')\(/';

		return array_values(array_map(static fn (string $line): string => (string) preg_replace('/^#\d+ /', '', $line), preg_grep($pattern, $this->queryLog)));
	}//end calls()

	/**
	 * `_count: true` runs the count query and answers its one number.
	 *
	 * @return void
	 */
	public function testACountAnswersTheNumberTheCountQueryReturns(): void {
		$this->queuedRows = [[['count' => '42']]];

		$this->assertSame(42, $this->handler()->searchTable(query: ['_count' => true, '_limit' => 5], tableSearch: self::table()));
		$this->assertSame(['selectAlias(COUNT(*), count)', 'executeQuery()'], $this->calls(['selectAlias', 'select', 'setMaxResults', 'executeQuery']));
	}//end testACountAnswersTheNumberTheCountQueryReturns()

	/**
	 * A page without an offset starts at the rows of the pages before it, and an empty page is an empty list.
	 *
	 * @return void
	 */
	public function testAPageWithoutAnOffsetStartsAfterThePagesBeforeIt(): void {
		$this->assertSame([], $this->handler()->searchTable(query: ['_page' => 3, '_limit' => 10], tableSearch: self::table()));
		$this->assertSame(['select(t.*)', 'setMaxResults(10)', 'setFirstResult(20)', 'executeQuery()'], $this->calls(['select', 'setMaxResults', 'setFirstResult', 'executeQuery']));

		$this->queryLog = [];
		$this->handler()->searchTable(query: ['_page' => 3, '_limit' => 10, '_offset' => 4], tableSearch: self::table());
		$this->assertSame(['setFirstResult(4)'], $this->calls(['setFirstResult']), 'an offset given wins over the page');
	}//end testAPageWithoutAnOffsetStartsAfterThePagesBeforeIt()

	/**
	 * A fuzzy search with pg_trgm selects the relevance of the name, folded like the search.
	 *
	 * @return void
	 */
	public function testAFuzzySearchSelectsTheRelevanceOfTheName(): void {
		$this->handler(true)->searchTable(query: ['_search' => ' Zaak ', '_fuzzy' => 'true'], tableSearch: self::table());
		$this->assertSame(['addSelect(ROUND(similarity(t._name::text, :p1) * 100)::integer AS _relevance)'], $this->calls(['addSelect']));
		$this->assertContains('#1 param :p1 = Zaak, 2', $this->queryLog);

		$this->queryLog = [];
		$this->handler(true, new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true))
			->searchTable(query: ['_search' => 'Zaak', '_fuzzy' => true], tableSearch: self::table());
		$this->assertSame(
			['addSelect(ROUND(similarity(openregister_fold(t._name::text), openregister_fold(:p2)) * 100)::integer AS _relevance)'],
			$this->calls(['addSelect'])
		);

		$this->queryLog = [];
		$this->handler(false)->searchTable(query: ['_search' => 'Zaak', '_fuzzy' => '1'], tableSearch: self::table());
		$this->assertSame([], $this->calls(['addSelect']), 'without pg_trgm there is no score');
	}//end testAFuzzySearchSelectsTheRelevanceOfTheName()
	/**
	 * Each row becomes an object, and on a `_recent` page each object read before carries when.
	 *
	 * @return void
	 */
	public function testRowsBecomeObjectsAndARecentPageSaysWhenEachWasRead(): void {
		$this->queuedRows = [[['_uuid' => 'zaak-1', 'title' => 'Eerste'], ['_uuid' => 'zaak-2', 'title' => 'Tweede']]];

		$objects = $this->handler()->searchTable(
			query: ['_recentViews' => ['zaak-1' => '2026-12-07T08:00:00+00:00', 'zaak-2' => 17]],
			tableSearch: self::table()
		);

		$this->assertSame(['zaak-1', 'zaak-2'], array_map(static fn ($object): ?string => $object->getUuid(), $objects));
		$this->assertSame(['title' => 'Eerste'], array_intersect_key($objects[0]->getObject(), ['title' => true]));
		$viewedAt = new \ReflectionProperty($objects[0], 'viewedAt');
		$this->assertSame('2026-12-07T08:00:00+00:00', $viewedAt->getValue($objects[0]));
		$this->assertNull($viewedAt->getValue($objects[1]), 'a moment that is not text is not shown');
	}//end testRowsBecomeObjectsAndARecentPageSaysWhenEachWasRead()
}//end class
