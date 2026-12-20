<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicFoldedTrigramIndex;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * The trigram indexes on folded text: whether they can be made, and a failed create.
 *
 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
 */
final class MagicFoldedTrigramIndexTest extends TestCase {
	/**
	 * A trigram probe that says yes without asking the database.
	 *
	 * @param IDBConnection   $db     The connection.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return MagicPgTrgmProbe
	 */
	private function trgmAvailable(IDBConnection $db, LoggerInterface $logger): MagicPgTrgmProbe {
		$trgm = new MagicPgTrgmProbe($db, $logger);
		(new ReflectionProperty($trgm, 'available'))->setValue($trgm, true);

		return $trgm;
	}//end trgmAvailable()

	/**
	 * Without pg_trgm nothing folded can be made.
	 *
	 * @return void
	 */
	public function testNoTrigramMeansNotPossible(): void {
		$db = $this->createMock(IDBConnection::class);
		$logger = $this->createMock(LoggerInterface::class);
		$trgm = new MagicPgTrgmProbe($db, $logger);
		(new ReflectionProperty($trgm, 'available'))->setValue($trgm, false);

		$this->assertFalse((new MagicFoldedTrigramIndex($db, $logger, $trgm))->possible());
	}//end testNoTrigramMeansNotPossible()

	/**
	 * With pg_trgm the answer is the unaccent probe's, built from the connection on first use.
	 *
	 * @return void
	 */
	public function testTheUnaccentProbeAnswersWhenTrigramIsThere(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willThrowException(new RuntimeException('no platform'));
		$logger = $this->createMock(LoggerInterface::class);

		$this->assertFalse((new MagicFoldedTrigramIndex($db, $logger, $this->trgmAvailable($db, $logger)))->possible());
	}//end testTheUnaccentProbeAnswersWhenTrigramIsThere()

	/**
	 * A create the database refuses is logged as skipped and does not throw.
	 *
	 * @return void
	 */
	public function testAFailedCreateIsLoggedAndSkipped(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('executeStatement')
			->with($this->stringContains('CREATE INDEX IF NOT EXISTS t_name_foldgin_idx ON oc_t USING GIN'))
			->willThrowException(new RuntimeException('no openregister_fold'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Skipped folded trigram index',
			['tableName' => 't', 'index' => 't_name_foldgin_idx', 'error' => 'no openregister_fold']
		);

		(new MagicFoldedTrigramIndex($db, $logger, $this->trgmAvailable($db, $logger)))
			->create(run: (new MagicTableIndexRun('t', 'oc_t'))->onColumn(column: 'name', quotedColumn: '_name'));
	}//end testAFailedCreateIsLoggedAndSkipped()
}//end class
