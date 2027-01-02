<?php

/**
 * MagicTableIndexer failures that must never fail table creation: a stemmed
 * metadata index that cannot be made, and a folding check that throws.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexOptions;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchSql::class)]
class MagicTableIndexerFailureBranchesTest extends TestCase {

	/**
	 * A stemmed metadata index that cannot be created is skipped with a debug line.
	 *
	 * @return void
	 */
	public function testAFailedStemmedMetadataIndexIsSkipped(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->expects($this->once())->method('executeStatement')
			->with($this->stringContains('oc_openregister_table_1_2'))
			->willThrowException(new RuntimeException('column _summary missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'[MagicMapper] Skipped the stemmed metadata index',
			['tableName' => 'openregister_table_1_2', 'error' => 'column _summary missing']
		);
		$indexer = new MagicPostgresIndexes($db, $logger, new MagicPgTrgmProbe($db, $logger), new MagicPostgresIndexOptions(textSearchConfig: 'dutch'));

		(new ReflectionMethod(MagicPostgresIndexes::class, 'createStemmedMetadataIndex'))->invoke(
			$indexer,
			new MagicTableIndexRun('openregister_table_1_2', 'oc_openregister_table_1_2')
		);
	}//end testAFailedStemmedMetadataIndexIsSkipped()

	/**
	 * A folding check that throws counts as "no folded indexes".
	 *
	 * @return void
	 */
	public function testAThrowingFoldingCheckMeansNoFoldedIndexes(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willThrowException(new RuntimeException('connection lost'));
		$logger = $this->createMock(LoggerInterface::class);
		$trgm = new MagicPgTrgmProbe($db, $logger);
		(new ReflectionProperty($trgm, 'available'))->setValue($trgm, true);
		$indexer = new MagicPostgresIndexes($db, $logger, $trgm);

		$this->assertFalse((new ReflectionMethod(MagicPostgresIndexes::class, 'foldedIndexesPossible'))->invoke($indexer));
	}//end testAThrowingFoldingCheckMeansNoFoldedIndexes()
}//end class
