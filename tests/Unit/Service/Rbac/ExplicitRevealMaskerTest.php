<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasker;
use OCA\OpenRegister\Service\Rbac\RevealMaskRun;
use OCA\OpenRegister\Service\Rbac\PropertyReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\RevealRecording;
use OCA\OpenRegister\Service\SchemaProperty;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The masker on its own: which explicit-reveal values read as their mask, which a granted read keeps,
 * and which kept values are recorded as reveals.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class ExplicitRevealMaskerTest extends TestCase {

	private const UUID = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

	private const OTHER_UUID = '9b2d6c1e-7a4f-4e3b-8c5d-1f0a2b3c4d5e';

	/** @var ExplicitReveal The request's grants. */
	private ExplicitReveal $reveal;

	/** @var PropertyRbacHandlerInterface&MockObject */
	private PropertyRbacHandlerInterface $properties;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * A fresh request: no grants, the reader may read every property.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reveal     = new ExplicitReveal();
		$this->properties = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->properties->method('canReadProperty')->willReturn(true);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The masker under test, recording into the given collector.
	 *
	 * @param RevealCollector|null $collector The request's reveal collector, null when none is collected.
	 *
	 * @return ExplicitRevealMasker
	 */
	private function masker(?RevealCollector $collector = null): ExplicitRevealMasker {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ExplicitRevealMasker(
			reveal: $this->reveal,
			properties: $this->properties,
			userSession: $session,
			recording: new RevealRecording(logger: $this->logger, reveals: $collector)
		);
	}//end masker()

	/**
	 * A schema with an explicit-reveal `bsn` (audited when asked) and a plain `naam`.
	 *
	 * @param bool $audited Whether reveals of `bsn` are audited.
	 *
	 * @return Schema
	 */
	private static function schema(bool $audited = false): Schema {
		$rules = ['reveal' => 'explicit'];
		if ($audited === true) {
			$rules['audit'] = true;
		}

		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(
			[
				'bsn'  => ['type' => 'string', 'authorization' => $rules],
				'naam' => ['type' => 'string'],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * Without a grant the explicit-reveal value reads as its mask and is named; other values stay.
	 *
	 * @return void
	 */
	public function testAnUngrantedValueIsMaskedAndNamed(): void {
		[$object, $masked] = $this->masker()->maskObject(
			schema: self::schema(),
			object: ['uuid' => self::UUID, 'bsn' => '123456789', 'naam' => 'Jan']
		);

		$this->assertSame('*****6789', $object['bsn']);
		$this->assertSame('Jan', $object['naam']);
		$this->assertSame(['bsn'], $masked);
	}//end testAnUngrantedValueIsMaskedAndNamed()

	/**
	 * An empty or absent value has nothing to hide, so it is left as it is and not named.
	 *
	 * @return void
	 */
	public function testAnEmptyValueIsNotMasked(): void {
		$masker = $this->masker();

		foreach (['', null] as $empty) {
			$object = ['uuid' => self::UUID, 'bsn' => $empty];
			$this->assertSame([$object, []], $masker->maskObject(schema: self::schema(), object: $object));
		}
		$this->assertSame([['uuid' => self::UUID], []], $masker->maskObject(schema: self::schema(), object: ['uuid' => self::UUID]));
	}//end testAnEmptyValueIsNotMasked()

	/**
	 * No schema, a schema without explicit-reveal properties, or a trusted operation: the object passes unchanged.
	 *
	 * @return void
	 */
	public function testNothingIsMaskedWithoutExplicitPropertiesOrWhenTrusted(): void {
		$object = ['uuid' => self::UUID, 'bsn' => '123456789'];
		$masker = $this->masker();

		$this->assertSame([$object, []], $masker->maskObject(schema: null, object: $object));

		$plain = new Schema();
		$plain->setProperties(['bsn' => ['type' => 'string']]);
		$this->assertSame([$object, []], $masker->maskObject(schema: $plain, object: $object));

		$trusted = $this->reveal->trustedDuring(
			fn (): array => $masker->maskObject(schema: self::schema(), object: $object)
		);
		$this->assertSame([$object, []], $trusted);
	}//end testNothingIsMaskedWithoutExplicitPropertiesOrWhenTrusted()

	/**
	 * A grant on the object's uuid keeps the value, whether the uuid sits in `uuid`, `id` or `@self.id`.
	 *
	 * @return void
	 */
	public function testAGrantOnTheObjectsUuidKeepsTheValue(): void {
		$this->reveal->grantFor(objectId: self::UUID, reveal: 'bsn');
		$masker = $this->masker();

		foreach ([['uuid' => self::UUID], ['id' => self::UUID], ['@self' => ['id' => self::UUID]]] as $ids) {
			[$object, $masked] = $masker->maskObject(schema: self::schema(), object: $ids + ['bsn' => '123456789']);
			$this->assertSame('123456789', $object['bsn']);
			$this->assertSame([], $masked);
		}
	}//end testAGrantOnTheObjectsUuidKeepsTheValue()

	/**
	 * A grant on another object, or on a slug or numeric id, does not reveal this object's value.
	 *
	 * @return void
	 */
	public function testAGrantOnAnythingButThisObjectsUuidIsIgnored(): void {
		$this->reveal->grantFor(objectId: self::OTHER_UUID, reveal: 'bsn');
		$this->reveal->grantFor(objectId: 'mijn-zaak', reveal: 'bsn');
		$this->reveal->grantFor(objectId: '42', reveal: 'bsn');
		$masker = $this->masker();

		[$object, $masked] = $masker->mask(
			run: new RevealMaskRun(schema: self::schema(), object: ['uuid' => self::UUID, 'bsn' => '123456789'], objectIds: ['mijn-zaak', '42'])
		);

		$this->assertSame('*****6789', $object['bsn']);
		$this->assertSame(['bsn'], $masked);
	}//end testAGrantOnAnythingButThisObjectsUuidIsIgnored()

	/**
	 * A uuid passed in by the caller counts too, even when the object itself carries none.
	 *
	 * @return void
	 */
	public function testAGrantOnAGivenUuidKeepsTheValue(): void {
		$this->reveal->grantFor(objectId: self::UUID, reveal: 'bsn');

		[$object, $masked] = $this->masker()->mask(
			run: new RevealMaskRun(schema: self::schema(), object: ['bsn' => '123456789'], objectIds: [self::UUID])
		);

		$this->assertSame('123456789', $object['bsn']);
		$this->assertSame([], $masked);
	}//end testAGrantOnAGivenUuidKeepsTheValue()

	/**
	 * A granted read still needs the property read rule: a reader who may not read the property gets the mask.
	 *
	 * @return void
	 */
	public function testAGrantedReadTheReaderMayNotMakeIsMasked(): void {
		$this->reveal->grantFor(objectId: self::UUID, reveal: 'bsn');
		$this->properties = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->properties->expects($this->once())->method('canReadProperty')->with(
			$this->callback(static fn (SchemaProperty $property): bool => $property->name === 'bsn'),
			$this->isInstanceOf(PropertyAccessRequest::class)
		)->willReturn(false);

		[$object, $masked] = $this->masker()->maskObject(schema: self::schema(), object: ['uuid' => self::UUID, 'bsn' => '12']);

		$this->assertSame('*****', $object['bsn']);
		$this->assertSame(['bsn'], $masked);
	}//end testAGrantedReadTheReaderMayNotMakeIsMasked()

	/**
	 * A kept value of an audited property is recorded: who read which property of which object, in which schema.
	 *
	 * @return void
	 */
	public function testARevealOfAnAuditedPropertyIsRecorded(): void {
		$this->reveal->grantFor(objectId: self::UUID, reveal: 'bsn');
		$collector = $this->createMock(RevealCollector::class);
		$collector->method('isAudited')->willReturnCallback(static fn (?array $rules): bool => ($rules['audit'] ?? false) === true);
		$collector->expects($this->once())->method('recordReveal')->with(
			$this->callback(
				static fn (PropertyReveal $reveal): bool => $reveal->userId === 'anna'
					&& $reveal->objectUuid === self::UUID
					&& $reveal->property === 'bsn'
					&& $reveal->schemaId === 7
			)
		);

		[$object] = $this->masker(collector: $collector)->maskObject(
			schema: self::schema(audited: true),
			object: ['uuid' => self::UUID, 'bsn' => '123456789']
		);

		$this->assertSame('123456789', $object['bsn']);
	}//end testARevealOfAnAuditedPropertyIsRecorded()

	/**
	 * A kept value of a property that is not audited, or with no collector this request, records nothing.
	 *
	 * @return void
	 */
	public function testARevealThatIsNotAuditedRecordsNothing(): void {
		$this->reveal->grantFor(objectId: self::UUID, reveal: 'bsn');
		$collector = $this->createMock(RevealCollector::class);
		$collector->method('isAudited')->willReturnCallback(static fn (?array $rules): bool => ($rules['audit'] ?? false) === true);
		$collector->expects($this->never())->method('recordReveal');

		[$object] = $this->masker(collector: $collector)->maskObject(schema: self::schema(), object: ['uuid' => self::UUID, 'bsn' => '123456789']);
		$this->assertSame('123456789', $object['bsn']);

		[$object] = $this->masker()->maskObject(schema: self::schema(audited: true), object: ['uuid' => self::UUID, 'bsn' => '123456789']);
		$this->assertSame('123456789', $object['bsn']);
	}//end testARevealThatIsNotAuditedRecordsNothing()

	/**
	 * A recording that fails is logged as a warning and never blocks the read.
	 *
	 * @return void
	 */
	public function testAFailedRecordingIsLoggedAndTheReadGoesOn(): void {
		$this->reveal->grantFor(objectId: self::UUID, reveal: 'bsn');
		$collector = $this->createMock(RevealCollector::class);
		$collector->method('isAudited')->willReturn(true);
		$collector->method('recordReveal')->willThrowException(new RuntimeException('trail down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not record a reveal'),
			$this->callback(static fn (array $context): bool => $context['property'] === 'bsn' && $context['error'] === 'trail down')
		);

		[$object, $masked] = $this->masker(collector: $collector)->maskObject(
			schema: self::schema(audited: true),
			object: ['uuid' => self::UUID, 'bsn' => '123456789']
		);

		$this->assertSame('123456789', $object['bsn']);
		$this->assertSame([], $masked);
	}//end testAFailedRecordingIsLoggedAndTheReadGoesOn()
}//end class
