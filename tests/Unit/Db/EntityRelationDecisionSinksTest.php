<?php

declare(strict_types=1);

/**
 * Unit tests for EntityRelationDecisionSinks: it hands out the audit and the notices it was given.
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

use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationDecisionSinks;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\EntityRelationDecisionSinks
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class EntityRelationDecisionSinksTest extends TestCase {

	/**
	 * The sinks carry exactly the audit and notices they were built with.
	 *
	 * @return void
	 */
	public function testTheSinksCarryTheirAuditAndNotices(): void {
		$audit   = new EntityRelationDecisionAudit(auditTrailMapper: $this->createMock(RetainedAuditRowInterface::class), userSession: $this->createMock(IUserSession::class));
		$notices = new EntityRelationDecisionNotices(entityEvents: $this->createMock(RecordEventsInterface::class), logger: $this->createMock(LoggerInterface::class));

		$sinks = new EntityRelationDecisionSinks(audit: $audit, notices: $notices);

		$this->assertSame($audit, $sinks->audit);
		$this->assertSame($notices, $sinks->notices);
	}//end testTheSinksCarryTheirAuditAndNotices()
}//end class
