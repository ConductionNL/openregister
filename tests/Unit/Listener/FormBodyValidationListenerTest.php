<?php

/**
 * FormBodyValidationListenerTest: a form object's config is judged by the manifest validator on write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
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
use OCA\OpenRegister\Listener\FormBodyValidationListener;
use OCA\OpenRegister\Service\Form\FormBodyValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The listener refuses a form whose config the validator rejects, with the validator's own words.
 */
class FormBodyValidationListenerTest extends TestCase {

	/**
	 * A listener whose schema and register lookups answer these slugs (null: the lookup fails).
	 *
	 * @param string|null $schemaSlug   The schema slug.
	 * @param string|null $registerSlug The register slug.
	 *
	 * @return FormBodyValidationListener
	 */
	private function listener(?string $schemaSlug, ?string $registerSlug='forms'): FormBodyValidationListener {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($schemaSlug === null) {
			$schemas->method('find')->willThrowException(new RuntimeException('database down'));
		} else {
			$schema = new Schema();
			$schema->setSlug($schemaSlug);
			$schemas->method('find')->willReturn($schema);
		}

		$registers = $this->createMock(RegisterMapperInterface::class);
		if ($registerSlug === null) {
			$registers->method('find')->willThrowException(new RuntimeException('database down'));
		} else {
			$register = new Register();
			$register->setSlug($registerSlug);
			$registers->method('find')->willReturn($register);
		}

		return new FormBodyValidationListener(schemas: $schemas, registers: $registers, validator: new FormBodyValidator());
	}//end listener()

	/**
	 * A stored object with this data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private function row(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('f-1');
		$object->setSchema('8');
		$object->setRegister('3');
		$object->setObject($data);

		return $object;
	}//end row()

	/**
	 * A valid manifest form page config is a valid form body.
	 *
	 * @return void
	 */
	public function testAValidManifestFormPageIsAValidFormBody(): void {
		$config = ['fields' => [['key' => 'naam', 'type' => 'text', 'label' => 'Naam']]];
		$event  = new ObjectCreatingEvent($this->row(data: ['title' => 'Melding', 'config' => $config]));
		$this->listener(schemaSlug: 'form')->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAValidManifestFormPageIsAValidFormBody()

	/**
	 * The write is refused with the error the manifest validator emits for that input.
	 *
	 * @return void
	 */
	public function testTheValidatorRejectsWhatItRejectsInAManifest(): void {
		$config   = ['smartPaste' => ['enabled' => true]];
		$expected = (new FormBodyValidator())->validate(config: $config);
		$event    = new ObjectUpdatingEvent($this->row(data: ['title' => 'Melding', 'config' => $config]), $this->row(data: ['title' => 'Melding']));
		$this->listener(schemaSlug: 'form')->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(FormBodyValidationListener::ERROR_CODE, $event->getErrors()['code']);
		$this->assertSame($expected, $event->getErrors()['findings']);
		$this->assertStringContainsString("config/smartPaste: must have required property 'fields'", $event->getErrors()['message']);
	}//end testTheValidatorRejectsWhatItRejectsInAManifest()

	/**
	 * A form without a config, and objects that are not forms, are left alone.
	 *
	 * @return void
	 */
	public function testOtherObjectsAndFormsWithoutConfigAreLeftAlone(): void {
		$bad = ['config' => ['smartPaste' => ['enabled' => true]]];
		foreach ([['journey', 'forms', $bad], ['form', 'crm', $bad], ['', 'forms', $bad], ['form', 'forms', ['title' => 'Draft']]] as [$schema, $register, $data]) {
			$event = new ObjectCreatingEvent($this->row(data: $data));
			$this->listener(schemaSlug: $schema, registerSlug: $register)->handle($event);

			$this->assertFalse($event->isPropagationStopped(), $schema . '/' . $register);
		}
	}//end testOtherObjectsAndFormsWithoutConfigAreLeftAlone()

	/**
	 * An unreadable schema refuses the save rather than skipping the check.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaRefusesTheSave(): void {
		$event = new ObjectCreatingEvent($this->row(data: ['config' => ['fields' => []]]));
		$this->listener(schemaSlug: null)->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('could not be checked', $event->getErrors()['message']);
	}//end testAnUnreadableSchemaRefusesTheSave()

	/**
	 * An empty object stored as [] does not fail a "must be object" rule.
	 *
	 * @return void
	 */
	public function testAnEmptyObjectReadBackAsAnArrayIsNotAFinding(): void {
		$findings = [
			['path' => 'config/smartPaste', 'keyword' => 'type', 'message' => 'config/smartPaste: must be object'],
			['path' => 'config/fields', 'keyword' => 'type', 'message' => 'config/fields: must be array'],
		];

		$kept = FormBodyValidationListener::withoutEmptyObjects(findings: $findings, config: ['smartPaste' => [], 'fields' => 'x']);

		$this->assertSame([$findings[1]], $kept);
	}//end testAnEmptyObjectReadBackAsAnArrayIsNotAFinding()
	public function testATypeFindingOnAPathTheConfigLacksStands(): void {
		$findings = [
			['path' => 'config/smartPaste/rules', 'keyword' => 'type', 'message' => 'config/smartPaste/rules: must be object'],
			['path' => 'config/fields/0', 'keyword' => 'type', 'message' => 'config/fields/0: must be object'],
		];

		$kept = FormBodyValidationListener::withoutEmptyObjects(findings: $findings, config: ['smartPaste' => 'x', 'fields' => []]);

		$this->assertSame($findings, $kept);
	}//end testATypeFindingOnAPathTheConfigLacksStands()

	public function testAnObjectWithoutASchemaIsNotAForm(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');
		$object = $this->row(data: ['config' => ['smartPaste' => ['enabled' => true]]]);
		$object->setSchema(null);
		$event = new ObjectCreatingEvent($object);

		(new FormBodyValidationListener(schemas: $schemas, registers: $registers, validator: new FormBodyValidator()))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAnObjectWithoutASchemaIsNotAForm()

	public function testASchemaThatNoLongerExistsIsNotAForm(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('8')->willThrowException(new DoesNotExistException('gone'));
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');
		$event = new ObjectCreatingEvent($this->row(data: ['config' => ['smartPaste' => ['enabled' => true]]]));

		(new FormBodyValidationListener(schemas: $schemas, registers: $registers, validator: new FormBodyValidator()))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testASchemaThatNoLongerExistsIsNotAForm()

	/**
	 * An unreadable register on a form schema refuses the save.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterRefusesTheSave(): void {
		$event = new ObjectCreatingEvent($this->row(data: ['config' => ['fields' => []]]));
		$this->listener(schemaSlug: 'form', registerSlug: null)->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(FormBodyValidationListener::ERROR_CODE, $event->getErrors()['code']);
		$this->assertSame([], $event->getErrors()['findings']);
	}//end testAnUnreadableRegisterRefusesTheSave()

	/**
	 * An unreadable schema in a register that is not `forms` is not a form, so nothing is refused.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaInAnotherRegisterIsLeftAlone(): void {
		$event = new ObjectCreatingEvent($this->row(data: ['config' => ['fields' => []]]));
		$this->listener(schemaSlug: null, registerSlug: 'crm')->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAnUnreadableSchemaInAnotherRegisterIsLeftAlone()

	/**
	 * A schema that is readable and not `form` settles it: the register is never read.
	 *
	 * @return void
	 */
	public function testAnotherSchemaDoesNotReadTheRegister(): void {
		$schema = new Schema();
		$schema->setSlug('journey');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');
		$event = new ObjectCreatingEvent($this->row(data: ['config' => ['smartPaste' => ['enabled' => true]]]));

		(new FormBodyValidationListener(schemas: $schemas, registers: $registers, validator: new FormBodyValidator()))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testAnotherSchemaDoesNotReadTheRegister()
}//end class
