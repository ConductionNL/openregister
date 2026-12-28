<?php

/**
 * EntityRelationMapper: the decision vocabulary, and an edit that names nothing to edit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationDecisionRules;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\EntityRelationDecisionWriter;
use OCA\OpenRegister\Db\EntityRelationDecisionSinks;
use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Db\EntityRelationMapper
 */
class EntityRelationMapperDecisionTest extends TestCase {

	/**
	 * Release and redact map to the skip flag and back; undecided has no flag.
	 *
	 * @return void
	 */
	public function testTheDecisionVocabularyRoundTrips(): void {
		$skipOf     = new ReflectionMethod(EntityRelationDecisionRules::class, 'skipOf');
		$decisionOf = new ReflectionMethod(EntityRelationDecisionRules::class, 'decisionOf');
		$rules      = new EntityRelationDecisionRules();

		$this->assertTrue($skipOf->invoke($rules, EntityRelation::DECISION_RELEASE));
		$this->assertFalse($skipOf->invoke($rules, EntityRelation::DECISION_REDACT));
		$this->assertNull($skipOf->invoke($rules, 'undecided'));
		$this->assertSame(EntityRelation::DECISION_RELEASE, $decisionOf->invoke($rules, true));
		$this->assertSame(EntityRelation::DECISION_REDACT, $decisionOf->invoke($rules, false));
	}//end testTheDecisionVocabularyRoundTrips()

	/**
	 * An edit with neither a DecisionMetadataEdit nor a relation and fields is refused.
	 *
	 * @return void
	 */
	public function testAnEditNamingNothingIsRefused(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$mapper = new EntityRelationMapper(
			$db,
			new EntityRelationDecisionWriter(
				$db,
				new EntityRelationDecisionSinks(
					new EntityRelationDecisionAudit($this->createMock(AuditTrailMapperInterface::class), $this->createMock(IUserSession::class)),
					new EntityRelationDecisionNotices($this->createMock(EntityEventsInterface::class), $this->createMock(LoggerInterface::class))
				)
			)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('updateDecisionMetadata() needs a relation and fields, or a DecisionMetadataEdit.');

		$mapper->updateDecisionMetadata(fields: ['decision' => 'redact']);
	}//end testAnEditNamingNothingIsRefused()
}//end class
