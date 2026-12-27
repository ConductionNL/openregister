<?php
/**
 * WriteValidationMetadataListener: stores the write validators' metadata with the object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Object\WriteValidatorPipeline;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Writes the metadata the write validators held into the object about to be stored.
 *
 * ObjectService runs the validators right before it hands the object to the
 * save handler, so the next creating or updating event is that object's write.
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 */
class WriteValidationMetadataListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param WriteValidatorPipeline $pipeline The shared pipeline that holds the metadata.
	 */
	public function __construct(private readonly WriteValidatorPipeline $pipeline) {
	}//end __construct()

	/**
	 * Put the held metadata into the object being written.
	 *
	 * @param Event $event The inbound event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->pipeline->writeHeldInto(object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->pipeline->writeHeldInto(object: $event->getNewObject());
		}
	}//end handle()
}//end class
