<?php

/**
 * An invitation on one private object reaches that object and not its siblings.
 *
 * Runs the reachable-row predicate of the private scope on a small table,
 * so the test checks the rows it lets through rather than its SQL text.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-level-sharing/spec.md#scenario-an-invited-user-reaches-one-object-and-not-its-siblings
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\AuthorizationColumn;
use OCA\OpenRegister\Service\Rbac\GrantedRows;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The private scope with one invitation, evaluated on rows.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[RequiresPhpExtension('pdo_sqlite')]
class ObjectScopeInvitedReachTest extends TestCase {

	/**
	 * An invited user reaches the one private object they were invited on, and
	 * none of the other private objects of the same schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md#scenario-an-invited-user-reaches-one-object-and-not-its-siblings
	 */
	public function testAnInvitedUserReachesOneObjectAndNotItsSiblings(): void {
		$this->assertSame(expected: ['invited'], actual: $this->reachableUuids(grantedUuids: ['invited']));
	}//end testAnInvitedUserReachesOneObjectAndNotItsSiblings()

	/**
	 * Without the invitation, none of the private objects is reached.
	 *
	 * @return void
	 */
	public function testWithoutAnInvitationNoPrivateObjectIsReached(): void {
		$this->assertSame(expected: [], actual: $this->reachableUuids(grantedUuids: []));
	}//end testWithoutAnInvitationNoPrivateObjectIsReached()

	/**
	 * The private objects the predicate lets through, for a caller granted the given uuids.
	 *
	 * Three private objects of one schema (explicit private scope, and one with no
	 * authorization under a schema whose default is private). The predicate is the
	 * resolver's SQLite form, so it runs on an in-memory table.
	 *
	 * @param string[] $grantedUuids The uuids of the objects the caller is invited on.
	 *
	 * @return string[] The reached uuids, sorted.
	 */
	private function reachableUuids(array $grantedUuids): array {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->exec('CREATE TABLE t (_uuid TEXT, _authorization TEXT)');
		$insert = $pdo->prepare('INSERT INTO t (_uuid, _authorization) VALUES (?, ?)');
		$insert->execute(['invited', '{"scope":"private"}']);
		$insert->execute(['sibling', '{"scope":"private"}']);
		$insert->execute(['sibling-by-default', null]);

		$resolver = new ObjectScopeResolver();
		$column   = new AuthorizationColumn(name: 't._authorization', isPostgres: false, isSqlite: true);
		$where    = $resolver->notPrivateOrGrantedSql(
			notPrivateSql: $resolver->notPrivateSql(column: $column, defaultPrivate: true),
			granted: new GrantedRows(
				uuidColumn: 't._uuid',
				quotedUuids: array_map(static fn (string $uuid): string => (string)$pdo->quote($uuid), $grantedUuids)
			)
		);

		$uuids = $pdo->query('SELECT _uuid FROM t WHERE '.$where)->fetchAll(PDO::FETCH_COLUMN);
		sort($uuids);

		return $uuids;
	}//end reachableUuids()
}//end class
