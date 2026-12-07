<?php

/**
 * The unread, following and registry lenses narrow the search in its own query.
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
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RegistryLensException;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\ArrayElementFilter
 * @uses \OCA\OpenRegister\Db\MagicMapper\DeletedLens
 * @uses \OCA\OpenRegister\Db\MagicMapper\DraftListRequest
 * @uses \OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift
 * @uses \OCA\OpenRegister\Db\MagicMapper\LifecycleColumns
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicReadTable
 * @uses \OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun
 * @uses \OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacAccessCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacFilterCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\ReadPosture
 * @uses \OCA\OpenRegister\Db\MagicMapper\RegistryLens
 * @uses \OCA\OpenRegister\Db\MagicMapper\TableFilterRun
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\DateTimeNormalizer
 * @uses \OCA\OpenRegister\Service\Object\DraftListLens
 * @uses \OCA\OpenRegister\Service\Object\DraftListing
 * @uses \OCA\OpenRegister\Service\Object\DraftStatusPolicy
 * @uses \OCA\OpenRegister\Service\Object\PreservedListLens
 * @uses \OCA\OpenRegister\Service\Object\PreservedListing
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\Search\SearchGrammar
 */
class MagicSearchHandlerPersonalLensesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A handler on a recording connection.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(): MagicSearchHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new MagicSearchHandler(
			$db,
			$logger,
			$this->createMock(MagicRbacHandler::class),
			$this->createMock(MagicOrganizationHandler::class),
			new SchemaTypeConverter(),
			new DateTimeNormalizer($logger),
			$this->createMock(RelatedRowQueryApplier::class)
		);
	}//end handler()

	/**
	 * The filtered query of the table `magic` for the given request.
	 *
	 * @param array<string, mixed> $query The request query.
	 *
	 * @return void
	 */
	private function filter(array $query): void {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setProperties(['title' => ['type' => 'string']]);
		$this->handler()->buildFilteredQuery(query: $query, table: new MagicReadTable(schema: $schema, registerId: 7, tableName: 'magic'));
	}//end filter()

	/**
	 * The lines of the log that mention a text.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, string> The lines.
	 */
	private function linesWith(string $text): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, $text)));
	}//end linesWith()

	/**
	 * The unread lens keeps rows the reader has no read state for; the reader is bound on the outer query.
	 *
	 * @return void
	 */
	public function testTheUnreadLensBindsTheReaderOnTheOuterQuery(): void {
		$this->filter(['_unreadFor' => 'pieter']);

		$this->assertSame(['#1 param :p1 = pieter, 2'], $this->linesWith('pieter'));
		$this->assertSame(['#2 expr.eq(rs.user_id, :p1, NULL)', '#2 where(eq(rs.user_id, :p1, NULL))'], $this->linesWith('rs.user_id'));
		$this->assertSame(['#1 andWhere(NOT EXISTS ((subquery #2)))'], $this->linesWith('EXISTS'));
	}//end testTheUnreadLensBindsTheReaderOnTheOuterQuery()

	/**
	 * The following lens keeps the rows the user follows; the user is bound on the outer query.
	 *
	 * @return void
	 */
	public function testTheFollowingLensBindsTheUserOnTheOuterQuery(): void {
		$this->filter(['_watchingFor' => 'pieter']);

		$this->assertSame(['#1 param :p1 = pieter, 2'], $this->linesWith('pieter'));
		$this->assertSame(['#2 expr.eq(pl.user_id, :p1, NULL)', '#2 where(eq(pl.user_id, :p1, NULL))'], $this->linesWith('pl.user_id'));
		$this->assertSame(['#1 andWhere(EXISTS ((subquery #2)))'], $this->linesWith('EXISTS'));
	}//end testTheFollowingLensBindsTheUserOnTheOuterQuery()

	/**
	 * Without a uid neither lens adds anything.
	 *
	 * @return void
	 */
	public function testAnEmptyUidAddsNoLens(): void {
		$this->filter(['_unreadFor' => '', '_watchingFor' => ['pieter']]);

		$this->assertSame([], $this->linesWith('EXISTS'));
	}//end testAnEmptyUidAddsNoLens()

	/**
	 * The registry lens binds its states as a list on the outer query; an unknown key is refused.
	 *
	 * @return void
	 */
	public function testTheRegistryLensBindsItsStatesOnTheOuterQuery(): void {
		$this->filter(['_registry' => ['state' => 'active']]);

		$this->assertSame(['#1 param :p1 = ["active"], 102'], $this->linesWith('active'), 'one list parameter on the outer query');
		$this->assertSame(
			['#1 andWhere(EXISTS (SELECT 1 FROM *PREFIX*openregister_registry_subs cn_rs WHERE cn_rs.object_uuid = t._uuid AND cn_rs.state IN (:p1)))'],
			$this->linesWith('registry_subs')
		);

		$this->expectException(RegistryLensException::class);
		$this->filter(['_registry' => ['colour' => 'blue']]);
	}//end testTheRegistryLensBindsItsStatesOnTheOuterQuery()
}//end class
