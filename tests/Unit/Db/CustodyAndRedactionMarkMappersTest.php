<?php

/**
 * OriginalCustodyMapper and RedactionReviewMarkMapper: the statements they build and what they answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTimeImmutable;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Db\RedactionReviewMarkMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Neither mapper had a test that built it: the services that use them mock them.
 */
#[CoversClass(\OCA\OpenRegister\Db\OriginalCustodyMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\RedactionReviewMarkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\OriginalCustody::class)]
#[UsesClass(\OCA\OpenRegister\Db\RedactionReviewMark::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CustodyAndRedactionMarkMappersTest extends TestCase {
	use RecordsQueries;

	public function testTheLatestCustodyOfAFileMatchesItAsOriginalOrAsCopy(): void {
		$this->results[] = [['id' => 12], ['id' => 7]];
		$this->results[] = [];
		$mapper = new OriginalCustodyMapper($this->recordingDb());

		$this->assertSame(12, $mapper->findLatestForFile(301)?->getId());
		$this->assertNull($mapper->findLatestForFile(302), 'a file never kept has no custody');

		$this->assertSame(
			'select(*) from(openregister_custody) where(orX(eq(original_file_id, :p0), eq(copy_file_id, :p1))) orderBy(id, DESC) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame([301, IQueryBuilder::PARAM_INT], $this->params[':p0']);
		$this->assertSame([301, IQueryBuilder::PARAM_INT], $this->params[':p1']);
	}//end testTheLatestCustodyOfAFileMatchesItAsOriginalOrAsCopy()

	public function testDueCustodyIsScheduledWithADeleteDatePassedOldestFirst(): void {
		$this->results[] = [['id' => 4], ['id' => 9]];
		$now = new DateTimeImmutable('2026-12-06');
		$mapper = new OriginalCustodyMapper($this->recordingDb());

		$due = $mapper->findDue($now);
		$mapper->findDue($now, 5);

		$this->assertSame([4, 9], array_map(static fn (OriginalCustody $c): int => $c->getId(), $due));
		$this->assertSame(
			'select(*) from(openregister_custody) where(eq(status, :p0)) andWhere(isNotNull(delete_after)) andWhere(lte(delete_after, :p1)) orderBy(delete_after, ASC) addOrderBy(id, ASC) setMaxResults(200) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(OriginalCustody::STATUS_SCHEDULED, $this->bound(':p0'));
		$this->assertSame([$now, IQueryBuilder::PARAM_DATE], $this->params[':p1']);
		$this->assertStringContainsString('setMaxResults(5)', $this->sql(1));
	}//end testDueCustodyIsScheduledWithADeleteDatePassedOldestFirst()

	public function testTheLatestRedactionReviewMarkOfAFile(): void {
		$this->results[] = [['id' => 3]];
		$this->results[] = [];
		$mapper = new RedactionReviewMarkMapper($this->recordingDb());

		$this->assertSame(3, $mapper->findLatestForFile(55)?->getId());
		$this->assertNull($mapper->findLatestForFile(56), 'an unreviewed file has no mark');

		$this->assertSame(
			'select(*) from(openregister_redaction_review_marks) where(eq(file_id, :p0)) orderBy(checked_at, DESC) addOrderBy(id, DESC) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame([55, IQueryBuilder::PARAM_INT], $this->params[':p0']);
	}//end testTheLatestRedactionReviewMarkOfAFile()
}//end class
