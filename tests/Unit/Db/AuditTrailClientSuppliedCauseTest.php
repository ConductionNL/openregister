<?php

/**
 * A request that supplies its own audit cause leaves a mark on the sealed row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditFlowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AuditTrailClientSuppliedCauseTest extends TestCase {

	/**
	 * The ambient cause stack is shared, so every test starts from empty.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
	}//end setUp()

	/**
	 * And leaves nothing behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new WriteCause())->reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The mapper, with nothing registered in its container.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));

		return new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);
	}//end mapper()

	/**
	 * A stored object.
	 *
	 * @param string $title Its title.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $title): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => $title]);

		return $object;
	}//end object()

	/**
	 * A client cannot claim to be a migration: the cause is derived, and the attempt is on the row.
	 *
	 * @return void
	 */
	public function testAClientSuppliedCauseIsIgnoredAndRecorded(): void {
		(new WriteCause())->noteClientAttempt(objectUuid: 'u-7');

		$trail = $this->mapper()->buildEntry(change: new AuditedChange(old: $this->object(title: 'A'), new: $this->object(title: 'B')));

		$this->assertSame(WriteCause::PERSON, $trail->getCause(), 'the cause is the one derived from the acting context');
		$this->assertTrue($trail->getChanged()['clientSuppliedCause'] ?? false, 'the attempt is recorded on the entry');
	}//end testAClientSuppliedCauseIsIgnoredAndRecorded()

	/**
	 * The control: a request that supplied no cause carries no marker.
	 *
	 * @return void
	 */
	public function testNoAttemptLeavesNoMarker(): void {
		$trail = $this->mapper()->buildEntry(change: new AuditedChange(old: $this->object(title: 'A'), new: $this->object(title: 'B')));

		$this->assertArrayNotHasKey('clientSuppliedCause', (array)$trail->getChanged());
	}//end testNoAttemptLeavesNoMarker()

	/**
	 * The marker rides every row the request writes, a create included.
	 *
	 * @return void
	 */
	public function testACreateCarriesTheMarkerToo(): void {
		(new WriteCause())->noteClientAttempt(objectUuid: 'u-7');

		$trail = $this->mapper()->buildEntry(change: new AuditedChange(new: $this->object(title: 'B')));

		$this->assertSame('create', $trail->getAction());
		$this->assertTrue($trail->getChanged()['clientSuppliedCause'] ?? false);
	}//end testACreateCarriesTheMarkerToo()

	/**
	 * A row for another object written later in the same request carries no marker.
	 *
	 * @return void
	 */
	public function testAnotherObjectsRowCarriesNoMarker(): void {
		(new WriteCause())->noteClientAttempt(objectUuid: 'u-7');

		$other = $this->object(title: 'C');
		$other->setId(8);
		$other->setUuid('u-8');
		$trail = $this->mapper()->buildEntry(change: new AuditedChange(new: $other));

		$this->assertArrayNotHasKey('clientSuppliedCause', (array)$trail->getChanged());
	}//end testAnotherObjectsRowCarriesNoMarker()
}//end class
