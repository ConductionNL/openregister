<?php

/**
 * The triggering object of a cascade as the indexed `trigger_object` column:
 * written on a cascade row from its context, absent elsewhere, and outside the
 * sealed form so no hash changes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-cascade-evidence-is-findable-and-lasts-as-long-as-the-recovery-window
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailFieldTypes;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-cascade-evidence-is-findable-and-lasts-as-long-as-the-recovery-window
 */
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
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
class AuditTrailTriggerObjectTest extends TestCase {

	private const ROOT = '9c1f0e4b-1d2a-4b3c-8d4e-5f6a7b8c9d01';

	private function mapper(): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new AuditTrailMapper($this->createMock(IDBConnection::class), new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $session, $request));
	}

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => 'Activity']);
		$object->setVersion('1.0.1');

		return $object;
	}

	private function build(?array $cascade): AuditTrail {
		return $this->mapper()->buildEntry(change: new AuditedChange(old: self::object(), new: null, action: 'delete', details: new AuditedChangeDetails(cascadeContext: $cascade)));
	}

	public function testACascadeRowCarriesItsTriggerInTheColumn(): void {
		$row = $this->build(cascade: ['triggerObject' => self::ROOT, 'triggerSchema' => 'lead', 'property' => 'lead']);

		$this->assertSame(self::ROOT, $row->getTriggerObject());
		$this->assertSame(self::ROOT, $row->getChanged()['cascadeContext']['triggerObject'], 'the column projects the sealed payload');
	}

	/**
	 * A cascade the system runs is attributed to System and names what triggered it.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
	 */
	public function testASystemInitiatedCascadeIsAttributedToSystemAndNamesItsTrigger(): void {
		$row = $this->build(cascade: ['triggerObject' => self::ROOT, 'triggerSchema' => 'person', 'property' => 'owner']);

		$this->assertSame('System', $row->getUser());
		$this->assertSame('System', $row->getUserName());
		$this->assertSame('referential_integrity', $row->getChanged()['triggeredBy']);
		$this->assertSame(self::ROOT, $row->getChanged()['cascadeContext']['triggerObject']);
		$this->assertSame('person', $row->getChanged()['cascadeContext']['triggerSchema']);
	}

	public function testARowOutsideACascadeHasNoTrigger(): void {
		$this->assertNull($this->build(cascade: null)->getTriggerObject());
		$this->assertNull($this->build(cascade: ['triggerObject' => '  ', 'triggerSchema' => 'lead'])->getTriggerObject());
	}

	public function testTheColumnIsOutsideTheSealedFormSoNoHashChanges(): void {
		$this->assertArrayHasKey('triggerObject', AuditTrailFieldTypes::types());
		$this->assertNotContains('triggerObject', AuditTrailFieldTypes::SEALED_FIELDS);

		$row = new AuditTrail();
		$row->setUuid('a-1');
		$row->setAction('referential_integrity.set_null');
		$row->setChanged(['triggerObject' => self::ROOT]);
		$without = $row->jsonSerialize();

		$row->setTriggerObject(self::ROOT);

		$this->assertSame($without, $row->jsonSerialize(), 'the serialised (sealed) form is unchanged by the column');
		$this->assertArrayNotHasKey('triggerObject', $row->jsonSerialize());
	}

	public function testTheProjectionReadsOnlyAUsableUuid(): void {
		$this->assertSame(self::ROOT, AuditTrailMapper::triggerObjectOf(cascadeContext: ['triggerObject' => self::ROOT]));
		$this->assertNull(AuditTrailMapper::triggerObjectOf(cascadeContext: null));
		$this->assertNull(AuditTrailMapper::triggerObjectOf(cascadeContext: ['triggerObject' => 42]));
		$this->assertNull(AuditTrailMapper::triggerObjectOf(cascadeContext: []));
	}

	public function testAnIntegrityRowCarriesTheTriggeringObject(): void {
		$withTrigger = AuditTrailMapper::integrityRow(entry: new IntegrityAuditEntry(action: 'referential_integrity.set_null', objectUuid: 'dependant', changed: ['triggerObject' => self::ROOT], userId: 'system'));
		$restrict = AuditTrailMapper::integrityRow(entry: new IntegrityAuditEntry(action: 'referential_integrity.restrict_blocked', objectUuid: 'dependant', changed: [], userId: 'system'));

		$this->assertSame(self::ROOT, $withTrigger->getTriggerObject());
		$this->assertNull($restrict->getTriggerObject());
	}

	public function testTheEvidenceFloorOnlyLengthensAFiniteExpiry(): void {
		$floor = new \DateTimeImmutable('2030-01-01T00:00:00+00:00');

		$short = new AuditTrail();
		$short->setExpires(new \DateTime('2029-01-01T00:00:00+00:00'));
		AuditTrailMapper::keepUntil(auditTrail: $short, until: $floor);
		$this->assertSame($floor->getTimestamp(), $short->getExpires()->getTimestamp(), 'a shorter expiry is pushed out to the floor');

		$long = new AuditTrail();
		$long->setExpires(new \DateTime('2031-01-01T00:00:00+00:00'));
		AuditTrailMapper::keepUntil(auditTrail: $long, until: $floor);
		$this->assertSame((new \DateTime('2031-01-01T00:00:00+00:00'))->getTimestamp(), $long->getExpires()->getTimestamp(), 'a later expiry is kept');

		$forever = new AuditTrail();
		AuditTrailMapper::keepUntil(auditTrail: $forever, until: $floor);
		$this->assertNull($forever->getExpires(), 'an indefinite entry stays indefinite');

		$noFloor = new AuditTrail();
		$noFloor->setExpires(new \DateTime('2029-01-01T00:00:00+00:00'));
		AuditTrailMapper::keepUntil(auditTrail: $noFloor, until: null);
		$this->assertSame((new \DateTime('2029-01-01T00:00:00+00:00'))->getTimestamp(), $noFloor->getExpires()->getTimestamp());
	}
}//end class
