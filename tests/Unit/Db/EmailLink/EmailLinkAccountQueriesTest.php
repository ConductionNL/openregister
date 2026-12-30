<?php

/**
 * EmailLinkAccountQueries: the links of one Mail account, and repointing one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\EmailLink
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\EmailLink;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLink\EmailLinkAccountQueries;
use OCA\OpenRegister\Tests\Unit\Db\RecordsQueries;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\EmailLink\EmailLinkAccountQueries::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class EmailLinkAccountQueriesTest extends TestCase {
	use RecordsQueries;

	public function testFindByMailAccountSkipsLinksWithoutALocalMessage(): void {
		$db = $this->recordingDb();
		$db->expects($this->once())->method('tableExists')->with('openregister_email_links')->willReturn(true);
		$this->results[] = [['id' => 4], ['id' => 6]];
		$queries = new EmailLinkAccountQueries(db: $db);

		$links = $queries->findByMailAccount(3);
		$queries->findByMailAccount(3);

		$this->assertSame([4, 6], array_map(static fn (EmailLink $l): int => $l->getId(), $links));
		$this->assertSame(
			'select(*) from(openregister_email_links) where(eq(mail_account_id, :p0)) andWhere(gt(mail_message_id, :p1)) orderBy(id, ASC) executeQuery()',
			$this->sql()
		);
		$this->assertSame([3, IQueryBuilder::PARAM_INT], $this->params[':p0']);
		$this->assertSame([0, IQueryBuilder::PARAM_INT], $this->params[':p1']);
	}

	public function testFindByMailAccountWithoutTheTableIsEmpty(): void {
		$db = $this->recordingDb();
		$db->method('tableExists')->willReturn(false);

		$this->assertSame([], (new EmailLinkAccountQueries(db: $db))->findByMailAccount(3));
		$this->assertSame([], $this->queries);
	}

	public function testATableCheckThatFailsCountsAsNoTable(): void {
		$db = $this->recordingDb();
		$db->method('tableExists')->willThrowException(new RuntimeException('no schema'));

		$this->assertSame([], (new EmailLinkAccountQueries(db: $db))->findByMailAccount(3));
	}

	public function testRepointToMessageWritesIdAndUid(): void {
		$this->assertSame(1, (new EmailLinkAccountQueries(db: $this->recordingDb()))->repointToMessage(linkId: 7, copy: ['id' => 91, 'uid' => '15']));
		$this->assertSame(
			'update(openregister_email_links) set(mail_message_id, :p0) set(mail_message_uid, :p1) where(eq(id, :p2)) executeStatement()',
			$this->sql()
		);
		$this->assertSame([91, IQueryBuilder::PARAM_INT], $this->params[':p0']);
		$this->assertSame('15', $this->bound(':p1'));
		$this->assertSame([7, IQueryBuilder::PARAM_INT], $this->params[':p2']);
	}
}
