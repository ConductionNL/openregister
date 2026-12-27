<?php

/**
 * The write validators' held metadata is stored in the object's own write (REQ-SHV-017).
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
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteContext;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidationOutcome;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidatorInterface;
use OCA\OpenRegister\Listener\WriteValidationMetadataListener;
use OCA\OpenRegister\Service\Object\WriteValidatorPipeline;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Listener\WriteValidationMetadataListener
 * @covers \OCA\OpenRegister\Service\Object\WriteValidatorPipeline
 */
class WriteValidationMetadataListenerTest extends TestCase {

	/**
	 * A pipeline holding `shacl` metadata for a write in register 3, schema 7, of the stored object `uuid` (null: a create).
	 *
	 * @param string|null $uuid The stored object's uuid, or null for a create.
	 *
	 * @return WriteValidatorPipeline The pipeline.
	 */
	private static function holding(?string $uuid=null): WriteValidatorPipeline {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(
			validator: new class implements WriteValidatorInterface {
				/** @return string The key. */
				public function key(): string {
					return 'shacl';
				}

				/**
				 * @param ObjectWriteContext $context The write.
				 *
				 * @return WriteValidationOutcome The outcome.
				 */
				public function validate(ObjectWriteContext $context): WriteValidationOutcome {
					return WriteValidationOutcome::record(entries: [], metadata: ['conforms' => true]);
				}
			}
		);

		$stored = null;
		if ($uuid !== null) {
			$stored = ['@self' => ['id' => $uuid]];
		}

		$pipeline->run(context: new ObjectWriteContext(object: ['name' => 'a'], facts: ['schemaId' => 7, 'registerId' => 3, 'stored' => $stored]));

		return $pipeline;
	}//end holding()

	/**
	 * An object in register 3, schema 7.
	 *
	 * @param string|null $uuid The uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function entity(?string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setUuid($uuid);
		return $object;
	}//end entity()

	/**
	 * The creating event writes the metadata into the object being created.
	 *
	 * @return void
	 */
	public function testTheCreatingEventWritesIntoTheNewObject(): void {
		$object = self::entity(uuid: 'new-uuid');

		(new WriteValidationMetadataListener(pipeline: self::holding()))->handle(new ObjectCreatingEvent(object: $object));

		self::assertSame(['shacl' => ['conforms' => true]], $object->getValidation());
	}//end testTheCreatingEventWritesIntoTheNewObject()

	/**
	 * The updating event writes into the new version, not the old one.
	 *
	 * @return void
	 */
	public function testTheUpdatingEventWritesIntoTheNewVersion(): void {
		$new = self::entity(uuid: 'stored-uuid');
		$old = self::entity(uuid: 'stored-uuid');

		(new WriteValidationMetadataListener(pipeline: self::holding(uuid: 'stored-uuid')))->handle(new ObjectUpdatingEvent(newObject: $new, oldObject: $old));

		self::assertSame(['shacl' => ['conforms' => true]], $new->getValidation());
		self::assertSame([], $old->getValidation());
	}//end testTheUpdatingEventWritesIntoTheNewVersion()

	/**
	 * Any other event is ignored and the metadata keeps waiting for its write.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$pipeline = self::holding();
		$object   = self::entity(uuid: 'new-uuid');

		(new WriteValidationMetadataListener(pipeline: $pipeline))->handle(new ObjectCreatedEvent(object: $object));
		self::assertSame([], $object->getValidation());

		(new WriteValidationMetadataListener(pipeline: $pipeline))->handle(new ObjectCreatingEvent(object: $object));
		self::assertSame(['shacl' => ['conforms' => true]], $object->getValidation());
	}//end testOtherEventsAreIgnored()
}//end class
