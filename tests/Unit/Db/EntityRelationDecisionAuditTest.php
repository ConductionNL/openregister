<?php

declare(strict_types=1);

/**
 * Unit tests for EntityRelationDecisionAudit: the acting user and the stored audit entry.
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

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\DecisionMetadataChange;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\EntityRelationDecisionAudit
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class EntityRelationDecisionAuditTest extends TestCase {

	/**
	 * An explicit acting user wins over the session user.
	 *
	 * @return void
	 */
	public function testTheExplicitActingUserWins(): void {
		$explicit = $this->createMock(IUser::class);
		$session  = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		$audit = new EntityRelationDecisionAudit(auditTrailMapper: $this->createMock(RetainedAuditRowInterface::class), userSession: $session);

		$this->assertSame($explicit, $audit->actor(actingUser: $explicit));
	}//end testTheExplicitActingUserWins()

	/**
	 * Without an explicit acting user the session user acts.
	 *
	 * @return void
	 */
	public function testTheSessionUserActsWhenNoneIsGiven(): void {
		$sessionUser = $this->createMock(IUser::class);
		$session     = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($sessionUser);

		$audit = new EntityRelationDecisionAudit(auditTrailMapper: $this->createMock(RetainedAuditRowInterface::class), userSession: $session);

		$this->assertSame($sessionUser, $audit->actor(actingUser: null));
	}//end testTheSessionUserActsWhenNoneIsGiven()

	/**
	 * The change's audit entry is inserted with the given diff.
	 *
	 * @return void
	 */
	public function testRecordInsertsTheChangesAuditEntry(): void {
		$stored = null;
		$port   = $this->createMock(RetainedAuditRowInterface::class);
		$port->expects($this->once())->method('insert')->willReturnCallback(
			function (AuditTrail $entry) use (&$stored): AuditTrail {
				$stored = $entry;
				return $entry;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$change = new DecisionMetadataChange(relation: new EntityRelation(), changedFields: ['skipAnonymization' => true], actingUser: $user);

		(new EntityRelationDecisionAudit(auditTrailMapper: $port, userSession: $this->createMock(IUserSession::class)))
			->record(change: $change, changed: ['subjectId' => 7]);

		$this->assertSame('bob', $stored->getUser());
		$this->assertSame(['subjectId' => 7], $stored->getChanged());
	}//end testRecordInsertsTheChangesAuditEntry()
}//end class
