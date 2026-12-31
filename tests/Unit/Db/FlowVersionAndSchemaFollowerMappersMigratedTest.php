<?php

/**
 * The flow version and schema follower mappers against their migrated tables.
 *
 * Both only ran on mocked query builders. These tests run them as SQL on the
 * migrated `openregister_flow_versions`, `openregister_flows` and
 * `openregister_schema_followers` tables: one version, the newest published
 * one, a flow's versions newest first, its highest version number, deleting a
 * flow's versions and those whose flow is gone; following a schema once,
 * unfollowing, its followers in follow order and their count.
 *
 * It needs a Nextcloud server's classes for the migrated tables, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Db\SchemaFollowerMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowVersionMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaFollowerMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaFollower::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowVersionAndSchemaFollowerMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private FlowVersionMapper $versions;

	private SchemaFollowerMapper $followers;

	protected function setUp(): void {
		$this->database  = new MigratedSqliteDatabase($this, ['openregister_flow_versions', 'openregister_flows', SchemaFollowerMapper::TABLE]);
		$this->versions  = new FlowVersionMapper(db: $this->database->idbConnection());
		$this->followers = new SchemaFollowerMapper(db: $this->database->idbConnection());

		// [flow, version, status], stored out of version order.
		$rows = [
			['flow-a', 2, FlowVersion::STATUS_PUBLISHED],
			['flow-a', 1, FlowVersion::STATUS_DEPRECATED],
			['flow-a', 4, FlowVersion::STATUS_DRAFT],
			['flow-a', 3, FlowVersion::STATUS_PUBLISHED],
			['flow-b', 1, FlowVersion::STATUS_DRAFT],
		];
		foreach ($rows as [$flow, $version, $status]) {
			$row = new FlowVersion();
			$row->setFlowUuid($flow);
			$row->setVersion($version);
			$row->setStatus($status);
			$row->setDefinitionHash($flow . '@' . $version);
			$row->setCreated(new DateTime('2026-12-01 09:00:00'));
			$this->versions->insert($row);
		}
	}//end setUp()

	/**
	 * The version numbers of the given rows, in the order they came back.
	 *
	 * @param FlowVersion[] $rows The versions.
	 *
	 * @return int[]
	 */
	private static function numbers(array $rows): array {
		return array_map(static fn (FlowVersion $row): int => (int) $row->getVersion(), $rows);
	}//end numbers()

	/**
	 * One version, the newest published one, all versions newest first, the highest number.
	 *
	 * @return void
	 */
	public function testFlowVersionReaders(): void {
		$this->assertSame('flow-a@2', $this->versions->find(flowUuid: 'flow-a', version: 2)?->getDefinitionHash());
		$this->assertNull($this->versions->find(flowUuid: 'flow-b', version: 2));

		$this->assertSame(3, $this->versions->findPublished(flowUuid: 'flow-a')?->getVersion());
		$this->assertNull($this->versions->findPublished(flowUuid: 'flow-b'));

		$this->assertSame([4, 3, 2, 1], self::numbers($this->versions->findAllForFlow(flowUuid: 'flow-a')));
		$this->assertSame(4, $this->versions->highestVersion(flowUuid: 'flow-a'));
		$this->assertSame(1, $this->versions->highestVersion(flowUuid: 'flow-b'));
		$this->assertSame(0, $this->versions->highestVersion(flowUuid: 'flow-none'));
	}//end testFlowVersionReaders()

	/**
	 * Deleting a flow's versions, and the versions whose flow no longer exists.
	 *
	 * @return void
	 */
	public function testFlowVersionDeletes(): void {
		$this->assertSame(1, $this->versions->deleteByFlow(flowUuid: 'flow-b'));
		$this->assertSame([], $this->versions->findAllForFlow(flowUuid: 'flow-b'));

		$this->database->insert('openregister_flows', ['uuid' => 'flow-a', 'name' => 'Flow A']);
		$orphan = new FlowVersion();
		$orphan->setFlowUuid('flow-gone');
		$orphan->setVersion(1);
		$orphan->setStatus(FlowVersion::STATUS_DRAFT);
		$orphan->setDefinitionHash('flow-gone@1');
		$orphan->setCreated(new DateTime('2026-12-01 09:00:00'));
		$this->versions->insert($orphan);

		$this->assertSame(1, $this->versions->deleteOrphaned());
		$this->assertSame(0, $this->versions->highestVersion(flowUuid: 'flow-gone'));
		$this->assertSame(4, $this->versions->highestVersion(flowUuid: 'flow-a'));
	}//end testFlowVersionDeletes()

	/**
	 * Following is once per user; unfollowing reports whether there was anything to remove.
	 *
	 * @return void
	 */
	public function testFollowAndUnfollow(): void {
		$this->assertFalse($this->followers->isFollowing(schemaId: 7, uid: 'ines'));
		$this->assertTrue($this->followers->follow(schemaId: 7, uid: 'ines'));
		$this->assertFalse($this->followers->follow(schemaId: 7, uid: 'ines'));
		$this->assertTrue($this->followers->isFollowing(schemaId: 7, uid: 'ines'));
		$this->assertFalse($this->followers->isFollowing(schemaId: 8, uid: 'ines'));

		$this->followers->follow(schemaId: 7, uid: 'karel');
		$this->followers->follow(schemaId: 8, uid: 'piet');
		$this->followers->follow(schemaId: 7, uid: 'anna');

		$this->assertSame(['ines', 'karel', 'anna'], $this->followers->findUids(schemaId: 7));
		$this->assertSame(['ines', 'karel'], $this->followers->findUids(schemaId: 7, limit: 2));
		$this->assertSame(['ines'], $this->followers->findUids(schemaId: 7, limit: 0));
		$this->assertSame(3, $this->followers->countFollowers(schemaId: 7));

		$this->assertTrue($this->followers->unfollow(schemaId: 7, uid: 'karel'));
		$this->assertFalse($this->followers->unfollow(schemaId: 7, uid: 'karel'));
		$this->assertFalse($this->followers->unfollow(schemaId: 7, uid: 'piet'));
		$this->assertSame(2, $this->followers->countFollowers(schemaId: 7));
		$this->assertSame(1, $this->followers->countFollowers(schemaId: 8));
	}//end testFollowAndUnfollow()
}//end class
