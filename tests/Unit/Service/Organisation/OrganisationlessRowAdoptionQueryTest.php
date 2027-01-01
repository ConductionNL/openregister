<?php

/**
 * Direct tests of OrganisationlessRowAdoption::count() and ::adopt(), read off
 * the recording query builder: only rows with no organisation (null or empty)
 * are counted and written.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Service\Organisation\OrganisationlessRowAdoption;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Organisation\OrganisationlessRowAdoption::class)]
class OrganisationlessRowAdoptionQueryTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The adoption over a connection that hands out recording builders.
	 *
	 * @return OrganisationlessRowAdoption
	 */
	private function adoption(): OrganisationlessRowAdoption {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new OrganisationlessRowAdoption(db: $db, appConfig: $this->createMock(IAppConfig::class));
	}

	/**
	 * The rows without an organisation: null or the empty string.
	 *
	 * @return array<int, string>
	 */
	private static function organisationless(): array {
		return [
			'#1 expr.isNull(_organisation)',
			'#1 param :p1 = , 2',
			'#1 expr.eq(_organisation, :p1, NULL)',
			'#1 expr.orX(isNull(_organisation), eq(_organisation, :p1, NULL))',
		];
	}

	/**
	 * The count reads only organisationless rows of the named table and answers an int.
	 *
	 * @return void
	 */
	public function testCountReadsOnlyRowsWithoutAnOrganisation(): void {
		$this->queuedRows = [[['cnt' => '12']]];

		$count = $this->adoption()->count(tableName: 'openregister_table_4_9');

		$this->assertSame(12, $count);
		$this->assertSame(
			[
				'#1 func.count(*, cnt)',
				'#1 select(count(*, cnt))',
				'#1 from(openregister_table_4_9, NULL)',
				...self::organisationless(),
				'#1 where(orX(isNull(_organisation), eq(_organisation, :p1, NULL)))',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
	}

	/**
	 * No row back counts as zero.
	 *
	 * @return void
	 */
	public function testNoRowCountsZero(): void {
		$this->assertSame(0, $this->adoption()->count(tableName: 'openregister_table_4_9'));
	}

	/**
	 * Adoption writes the organisation onto organisationless rows only, and answers the rows written.
	 *
	 * @return void
	 */
	public function testAdoptWritesOnlyRowsWithoutAnOrganisation(): void {
		$written = $this->adoption()->adopt(tableName: 'openregister_table_4_9', organisation: 'org-uuid-1');

		$this->assertSame(1, $written);
		$this->assertSame(
			[
				'#1 update(openregister_table_4_9, NULL)',
				"#1 param :p1 = org-uuid-1, 2",
				'#1 set(_organisation, :p1)',
				'#1 expr.isNull(_organisation)',
				'#1 param :p2 = , 2',
				'#1 expr.eq(_organisation, :p2, NULL)',
				'#1 expr.orX(isNull(_organisation), eq(_organisation, :p2, NULL))',
				'#1 where(orX(isNull(_organisation), eq(_organisation, :p2, NULL)))',
				'#1 executeStatement()',
			],
			$this->queryLog
		);
	}
}
