<?php

/**
 * A dangerous detection pattern is refused when it is written (REQ-RPD-004).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\DetectionPatternValidationListener;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternValidator;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use OCA\OpenRegister\Service\RedactionPolicy\RedactionProfileSourceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The write guard over detection patterns of the redaction-policy register.
 */
#[CoversClass(DetectionPatternValidationListener::class)]
#[CoversClass(DetectionPatternValidator::class)]
#[CoversClass(ProfileResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPreWriteObjectEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(ObjectCreatingEvent::class)]
class DetectionPatternValidationListenerTest extends TestCase {

	/**
	 * Saving `(a+)+$` is refused, naming the backtrack limit.
	 *
	 * @return void
	 */
	public function testADangerousPatternIsRefusedOnCreate(): void {
		$event = new ObjectCreatingEvent($this->object(data: ['kind' => 'regex', 'pattern' => '(a+)+$', 'entityType' => 'X']));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame('detection-pattern-invalid', $event->getErrors()['code']);
		self::assertStringContainsString('backtrack limit', $event->getErrors()['message']);
	}//end testADangerousPatternIsRefusedOnCreate()

	/**
	 * An update to an empty-matching pattern is refused too.
	 *
	 * @return void
	 */
	public function testAnUpdateToAnEmptyMatchIsRefused(): void {
		$event = new ObjectUpdatingEvent($this->object(data: ['kind' => 'regex', 'pattern' => '\d*', 'entityType' => 'X']), $this->object(data: []));

		$this->listener()->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertStringContainsString('empty string', $event->getErrors()['message']);
	}//end testAnUpdateToAnEmptyMatchIsRefused()

	/**
	 * A sound pattern is saved.
	 *
	 * @return void
	 */
	public function testASoundPatternIsSaved(): void {
		$event = new ObjectCreatingEvent($this->object(data: ['kind' => 'regex', 'pattern' => '\bZK-\d{4}-\d{5}\b', 'entityType' => 'CASE_NUMBER']));

		$this->listener()->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testASoundPatternIsSaved()

	/**
	 * Another app's schema of the same slug, and any other schema, are not judged.
	 *
	 * @return void
	 */
	public function testOtherRegistersAndSchemasAreNotJudged(): void {
		$bad = ['kind' => 'regex', 'pattern' => '(a+)+$'];

		$elsewhere = new ObjectCreatingEvent($this->object(data: $bad));
		$this->listener(registerSlug: 'other-app')->handle($elsewhere);

		$otherSchema = new ObjectCreatingEvent($this->object(data: $bad));
		$this->listener(schemaSlug: 'termRule')->handle($otherSchema);

		self::assertFalse($elsewhere->isPropagationStopped());
		self::assertFalse($otherSchema->isPropagationStopped());
	}//end testOtherRegistersAndSchemasAreNotJudged()

	/**
	 * A pattern whose register cannot be read is refused rather than stored unchecked.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterRefusesThePattern(): void {
		$event = new ObjectCreatingEvent($this->object(data: ['kind' => 'regex', 'pattern' => 'x', 'entityType' => 'X']));

		$this->listener(registerFails: true)->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertStringContainsString('could not be checked', $event->getErrors()['message']);
	}//end testAnUnreadableRegisterRefusesThePattern()

	/**
	 * A profile bound to a document type another active profile binds is refused, naming both.
	 *
	 * @return void
	 */
	public function testAProfileBindingATakenDocumentTypeIsRefused(): void {
		$event = new ObjectCreatingEvent($this->object(data: ['name' => 'Nieuw', 'documentTypes' => ['besluit', 'brief']], uuid: 'u-new'));

		$this->listener(schemaSlug: 'redactionProfile', profiles: [self::besluiten()])->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame('redaction-profile-binding-taken', $event->getErrors()['code']);
		self::assertStringContainsString('"besluit" (bound by u-besluiten)', $event->getErrors()['message']);
	}//end testAProfileBindingATakenDocumentTypeIsRefused()

	/**
	 * Updating the profile that holds the binding, or binding a free type, is saved.
	 *
	 * @return void
	 */
	public function testTheSameProfileOrAFreeTypeIsSaved(): void {
		$same = new ObjectUpdatingEvent($this->object(data: ['name' => 'Besluiten', 'documentTypes' => ['besluit']], uuid: 'u-besluiten'), $this->object(data: []));
		$this->listener(schemaSlug: 'redactionProfile', profiles: [self::besluiten()])->handle($same);

		$free = new ObjectCreatingEvent($this->object(data: ['name' => 'Brieven', 'documentTypes' => ['brief']], uuid: 'u-brief'));
		$this->listener(schemaSlug: 'redactionProfile', profiles: [self::besluiten()])->handle($free);

		self::assertFalse($same->isPropagationStopped());
		self::assertFalse($free->isPropagationStopped());
	}//end testTheSameProfileOrAFreeTypeIsSaved()

	/**
	 * Another app's redactionProfile schema is not judged.
	 *
	 * @return void
	 */
	public function testAProfileInAnotherRegisterIsNotJudged(): void {
		$event = new ObjectCreatingEvent($this->object(data: ['documentTypes' => ['besluit']], uuid: 'u-x'));

		$this->listener(schemaSlug: 'redactionProfile', registerSlug: 'other-app', profiles: [self::besluiten()])->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAProfileInAnotherRegisterIsNotJudged()

	/**
	 * A listener whose schema lookup answers with the given failure.
	 *
	 * @param \Throwable $failure What the schema lookup throws.
	 *
	 * @return DetectionPatternValidationListener The listener.
	 */
	private function listenerWhoseSchemaFails(\Throwable $failure): DetectionPatternValidationListener {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException($failure);
		$register = new Register();
		$register->setSlug('redaction-policy');
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		return new DetectionPatternValidationListener(schemas: $schemas, registers: $registers);
	}//end listenerWhoseSchemaFails()

	/**
	 * A schema that cannot be read refuses the pattern rather than saving it unchecked; one that does not exist is no pattern.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaRefusesAndAMissingOneIsNotJudged(): void {
		$dangerous = ['kind' => 'regex', 'pattern' => '(a+)+$', 'entityType' => 'X'];

		$unreadable = new ObjectCreatingEvent($this->object(data: $dangerous));
		$this->listenerWhoseSchemaFails(new RuntimeException('database gone'))->handle($unreadable);
		self::assertTrue($unreadable->isPropagationStopped());
		self::assertStringContainsString('could not be read', $unreadable->getErrors()['message']);

		$missing = new ObjectCreatingEvent($this->object(data: $dangerous));
		$this->listenerWhoseSchemaFails(new \OCP\AppFramework\Db\DoesNotExistException('no schema 7'))->handle($missing);
		self::assertFalse($missing->isPropagationStopped());
	}//end testAnUnreadableSchemaRefusesAndAMissingOneIsNotJudged()

	/**
	 * An object naming no schema is not judged.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsNotJudged(): void {
		$object = $this->object(data: ['kind' => 'regex', 'pattern' => '(a+)+$', 'entityType' => 'X']);
		$object->setSchema('');
		$event = new ObjectCreatingEvent($object);

		$this->listenerWhoseSchemaFails(new RuntimeException('must not be asked'))->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAnObjectWithoutASchemaIsNotJudged()

	/**
	 * Without a profile source, a redaction profile is saved unchecked: there is nothing to compare it with.
	 *
	 * @return void
	 */
	public function testAProfileIsSavedWhenNoProfileSourceIsWired(): void {
		$event = new ObjectCreatingEvent($this->object(data: self::besluiten(), uuid: 'p-2'));

		$this->listener(schemaSlug: 'redactionProfile')->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAProfileIsSavedWhenNoProfileSourceIsWired()

	/**
	 * The profile already bound to `besluit`.
	 *
	 * @return array<string, mixed>
	 */
	private static function besluiten(): array {
		return ['@self' => ['uuid' => 'u-besluiten', 'slug' => 'besluiten'], 'name' => 'Besluiten', 'documentTypes' => ['besluit'], 'active' => true];
	}//end besluiten()

	/**
	 * The listener over mappers that answer these slugs.
	 *
	 * @param string $schemaSlug    The schema slug.
	 * @param string $registerSlug  The register slug.
	 * @param bool   $registerFails Whether the register lookup throws.
	 * @param array<int, array<string, mixed>>|null $profiles The profiles the source answers; no source when null.
	 *
	 * @return DetectionPatternValidationListener The listener.
	 */
	private function listener(
		string $schemaSlug = 'detectionPattern',
		string $registerSlug = 'redaction-policy',
		bool $registerFails = false,
		?array $profiles = null,
	): DetectionPatternValidationListener {
		$schema = new Schema();
		$schema->setSlug($schemaSlug);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setSlug($registerSlug);
		$registers = $this->createMock(RegisterMapperInterface::class);
		if ($registerFails === true) {
			$registers->method('find')->willThrowException(new RuntimeException('database gone'));
		} else {
			$registers->method('find')->willReturn($register);
		}

		$source = null;
		if ($profiles !== null) {
			$source = $this->createMock(RedactionProfileSourceInterface::class);
			$source->method('redactionProfileObjects')->willReturn($profiles);
		}

		return new DetectionPatternValidationListener(schemas: $schemas, registers: $registers, profiles: $source);
	}//end listener()

	/**
	 * An object in register 3, schema 7 with this data.
	 *
	 * @param array<string, mixed> $data The data.
	 * @param string               $uuid The object's uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(array $data, string $uuid = ''): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setObject($data);

		return $object;
	}//end object()
}//end class
