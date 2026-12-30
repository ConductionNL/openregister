<?php

/**
 * AuditTrailMapper: a notIn filter that names nothing, and an empty chunk, touch no query.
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

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailFilterTerm;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailFilterTerm::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
class AuditTrailMapperEmptyInputsTest extends TestCase {

	/**
	 * The mapper over a connection that must not be queried.
	 *
	 * @return AuditTrailMapper The mapper.
	 */
	private function mapper(): AuditTrailMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		return new AuditTrailMapper(
			$db,
			new AuditTrailMapperServices(
				$this->createMock(ContainerInterface::class),
				$this->createMock(LoggerInterface::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IRequest::class)
			)
		);
	}//end mapper()

	/**
	 * A notIn of only blanks leaves the query as it is.
	 *
	 * @return void
	 */
	public function testANotInOfOnlyBlanksAddsNoCondition(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		(new ReflectionMethod(AuditTrailMapper::class, 'applyListFilter'))->invoke($this->mapper(), $qb, new AuditTrailFilterTerm(field: 'action', value: ['notIn' => ' , ']));
	}//end testANotInOfOnlyBlanksAddsNoCondition()

	/**
	 * An empty chunk inserts nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyChunkInsertsNothing(): void {
		$mapper = $this->mapper();

		(new ReflectionMethod(AuditTrailMapper::class, 'insertAuditTrailChunk'))->invoke($mapper, []);

		$this->addToAssertionCount(1);
	}//end testAnEmptyChunkInsertsNothing()
}//end class
