<?php

/**
 * GdprEntityMapper::findOneInOrganisation and EntityRelationMapper::findDetectionsForReview on the migrated tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\EntityRelationDecisionWriter;
use OCA\OpenRegister\Db\EntityRelationDecisionSinks;
use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Db\GdprEntityMapper
 * @covers \OCA\OpenRegister\Db\EntityRelationMapper
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses   \OCA\OpenRegister\Db\GdprEntity
 */
final class GdprCatalogueAndReviewDetectionsMigratedTest extends TestCase {

	private const ENTITIES = 'openregister_entities';

	private const RELATIONS = 'openregister_entity_relations';

	public function testACatalogueRowIsFoundInItsOwnOrganisationOrAmongTheUnscopedOnes(): void {
		$database = new MigratedSqliteDatabase($this, [self::ENTITIES]);
		$database->insert(self::ENTITIES, ['id' => 1, 'uuid' => 'e-1', 'type' => 'PERSON', 'value' => 'Jan Jansen', 'organisation' => null]);
		$database->insert(self::ENTITIES, ['id' => 2, 'uuid' => 'e-2', 'type' => 'PERSON', 'value' => 'Jan Jansen', 'organisation' => 'org-a']);
		$database->insert(self::ENTITIES, ['id' => 3, 'uuid' => 'e-3', 'type' => 'EMAIL', 'value' => 'Jan Jansen', 'organisation' => 'org-a']);
		$mapper = new GdprEntityMapper($database->idbConnection());

		$this->assertSame(2, $mapper->findOneInOrganisation('Jan Jansen', 'PERSON', 'org-a')?->getId());
		$this->assertSame(1, $mapper->findOneInOrganisation('Jan Jansen', 'PERSON', null)?->getId());
		$this->assertSame(3, $mapper->findOneInOrganisation('Jan Jansen', 'EMAIL', 'org-a')?->getId());
		$this->assertNull($mapper->findOneInOrganisation('Jan Jansen', 'PERSON', 'org-b'));
		$this->assertNull($mapper->findOneInOrganisation('Jan Jansen', 'EMAIL', null));
		$this->assertNull($mapper->findOneInOrganisation('Piet', 'PERSON', 'org-a'));
	}//end testACatalogueRowIsFoundInItsOwnOrganisationOrAmongTheUnscopedOnes()

	public function testTwoRowsForOneValueReturnTheOldestAndAreLogged(): void {
		$database = new MigratedSqliteDatabase($this, [self::ENTITIES]);
		$database->insert(self::ENTITIES, ['id' => 9, 'uuid' => 'e-9', 'type' => 'PERSON', 'value' => 'Jan', 'organisation' => 'org-a']);
		$database->insert(self::ENTITIES, ['id' => 4, 'uuid' => 'e-4', 'type' => 'PERSON', 'value' => 'Jan', 'organisation' => 'org-a']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('dedup invariant violated'),
			$this->callback(static fn (array $context): bool => $context['collidingIds'] === [4, 9] && $context['type'] === 'PERSON')
		);

		$this->assertSame(4, (new GdprEntityMapper($database->idbConnection(), $logger))->findOneInOrganisation('Jan', 'PERSON', 'org-a')?->getId());
		$this->assertSame(4, (new GdprEntityMapper($database->idbConnection()))->findOneInOrganisation('Jan', 'PERSON', 'org-a')?->getId());
	}//end testTwoRowsForOneValueReturnTheOldestAndAreLogged()

	public function testAFilesDetectionsComeWithTheirDecisionInTextOrder(): void {
		$database = new MigratedSqliteDatabase($this, [self::ENTITIES, self::RELATIONS]);
		$database->insert(self::ENTITIES, ['id' => 1, 'uuid' => 'e-1', 'type' => 'PERSON', 'value' => 'Jan', 'category' => 'personal_data']);
		$database->insert(self::ENTITIES, ['id' => 2, 'uuid' => 'e-2', 'type' => 'EMAIL', 'value' => 'jan@example.org', 'category' => 'contact']);
		$database->insert(self::RELATIONS, ['id' => 10, 'entity_id' => 1, 'file_id' => 301, 'position_start' => 40, 'position_end' => 43, 'confidence' => 0.9, 'redaction_decision' => 'released']);
		$database->insert(self::RELATIONS, ['id' => 11, 'entity_id' => 2, 'file_id' => 301, 'position_start' => 5, 'position_end' => 20, 'confidence' => 0.8, 'redaction_decision' => 'undecided']);
		$database->insert(self::RELATIONS, ['id' => 12, 'entity_id' => 1, 'file_id' => 302, 'position_start' => 0, 'position_end' => 3, 'confidence' => 0.7]);
		$mapper = new EntityRelationMapper(
			$database->idbConnection(),
			new EntityRelationDecisionWriter(
				$database->idbConnection(),
				new EntityRelationDecisionSinks(
					new EntityRelationDecisionAudit($this->createMock(AuditTrailMapperInterface::class), $this->createMock(IUserSession::class)),
					new EntityRelationDecisionNotices($this->createMock(EntityEventsInterface::class), new NullLogger())
				)
			)
		);

		$rows = $mapper->findDetectionsForReview(301);

		$this->assertSame([11, 10], array_map(static fn (array $row): int => (int) $row['relation_id'], $rows));
		$this->assertSame(['EMAIL', 'PERSON'], array_column($rows, 'entity_type'));
		$this->assertSame(['jan@example.org', 'Jan'], array_column($rows, 'entity_value'));
		$this->assertSame(['undecided', 'released'], array_column($rows, 'redaction_decision'));
		$this->assertSame([], $mapper->findDetectionsForReview(999));
	}//end testAFilesDetectionsComeWithTheirDecisionInTextOrder()
}//end class
