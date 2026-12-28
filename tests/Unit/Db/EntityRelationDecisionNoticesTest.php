<?php

declare(strict_types=1);

/**
 * Unit tests for EntityRelationDecisionNotices: the listener event and the failure log.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DecisionMetadataChange;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Db\EntityRelationDecisionNotices
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class EntityRelationDecisionNoticesTest extends TestCase {

	private static function change(): DecisionMetadataChange {
		$relation = new EntityRelation();
		$relation->setId(42);
		return new DecisionMetadataChange(relation: $relation, changedFields: ['bases' => [], 'skipAnonymization' => true], actingUser: null);
	}//end change()

	/**
	 * Listeners get the stored relation and the changed fields.
	 *
	 * @return void
	 */
	public function testAnnounceDispatchesTheUpdate(): void {
		$change   = self::change();
		$relation = new EntityRelation();
		$events   = $this->createMock(RecordEventsInterface::class);
		$events->expects($this->once())->method('entityRelationDecisionUpdated')->with(
			$this->callback(fn (RelationDecisionUpdate $update): bool => $update->relation === $relation && $update->changedFields === $change->changedFields)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		(new EntityRelationDecisionNotices(entityEvents: $events, logger: $logger))->announce(relation: $relation, change: $change);
	}//end testAnnounceDispatchesTheUpdate()

	/**
	 * A failing dispatch is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingDispatchIsLogged(): void {
		$events = $this->createMock(RecordEventsInterface::class);
		$events->method('entityRelationDecisionUpdated')->willThrowException(new RuntimeException('listener'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Failed to dispatch'),
			$this->callback(fn (array $context): bool => $context['relation_id'] === 42 && $context['error'] === 'listener')
		);

		(new EntityRelationDecisionNotices(entityEvents: $events, logger: $logger))->announce(relation: new EntityRelation(), change: self::change());
	}//end testAFailingDispatchIsLogged()

	/**
	 * A failed write is logged with the relation, the changed keys and the error.
	 *
	 * @return void
	 */
	public function testWriteFailedLogsTheRolledBackChange(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('rolled back'),
			$this->callback(
				fn (array $context): bool => $context['relation_id'] === 42
					&& $context['changedKeys'] === ['bases', 'skipAnonymization']
					&& $context['error'] === 'db down'
			)
		);

		(new EntityRelationDecisionNotices(entityEvents: $this->createMock(RecordEventsInterface::class), logger: $logger))
			->writeFailed(change: self::change(), error: new RuntimeException('db down'));
	}//end testWriteFailedLogsTheRolledBackChange()
}//end class
