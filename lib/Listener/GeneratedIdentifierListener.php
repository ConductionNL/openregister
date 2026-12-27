<?php

/**
 * GeneratedIdentifierListener: the number an object is given, and then keeps.
 *
 * Two jobs, one class, because they are two halves of one rule. On create it
 * fills an empty declared property from its counter. On update it refuses any
 * change to that property. Split across two listeners, the second is the one
 * somebody forgets to register, and a frozen identifier that is not frozen
 * fails in the quietest way available: the number in the letter stops matching
 * the number in the record, and nothing anywhere errors.
 *
 * It runs on ObjectCreatingEvent, beside LifecycleInitialStateListener and for
 * the same reason: the value has to be in the object's body before it is
 * written, not added afterwards, or the object's first version is the one
 * without a number.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Service\Object\ObjectEventGateInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Fills a declared identifier on create, and freezes it afterwards.
 *
 * @spec openspec/specs/computed-fields/spec.md
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 */
class GeneratedIdentifierListener implements IEventListener {

	/**
	 * The error code an update refusal carries.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'generated-identifier-frozen';

	/**
	 * Reads the declared properties of an object's schema.
	 *
	 * @var GeneratedIdentifierDeclarations
	 */
	private readonly GeneratedIdentifierDeclarations $declarations;

	/**
	 * Refuses a change to an issued identifier.
	 *
	 * @var GeneratedIdentifierFreeze
	 */
	private readonly GeneratedIdentifierFreeze $freeze;

	/**
	 * Issues the numbers on create.
	 *
	 * @var GeneratedIdentifierIssuer
	 */
	private readonly GeneratedIdentifierIssuer $issuer;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Resolves the object's schema.
	 * @param RunningNumbersInterface $sequences Reserves a number, atomically.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ObjectEventGateInterface $gate Decides what a draft is held from.
	 * @param IConfig|null $config The instance secret that keys a random sequence.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RunningNumbersInterface $sequences,
		private readonly LoggerInterface $logger,
		private readonly ObjectEventGateInterface $gate,
		private readonly ?IConfig $config=null,
	) {
		$this->declarations = new GeneratedIdentifierDeclarations(schemaMapper: $schemaMapper, logger: $logger);
		$this->freeze = new GeneratedIdentifierFreeze(declarations: $this->declarations);
		$this->issuer = new GeneratedIdentifierIssuer(
			declarations: $this->declarations,
			sequences: $sequences,
			logger: $logger,
			config: $config
		);
	}//end __construct()

	/**
	 * Fill on create, refuse a change on update.
	 *
	 * A draft is not created yet (decisions 201 and 227): it takes no number
	 * on its first save, and the save that leaves draft is its creation, so
	 * the number is issued there. The gate that holds a draft's creation side
	 * effects answers both questions, so "is this a creation" is decided in
	 * one place before a write as after it.
	 *
	 * @param Event $event Dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 * @spec openspec/changes/draft-creation-side-effects/specs/object-events/spec.md#requirement-a-generated-identifier-must-be-issued-when-the-object-leaves-draft
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			if ($this->gate->holdsCreation(object: $event->getObject()) === false) {
				$this->issuer->fill(object: $event->getObject(), event: $event);
			}

			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			if ($this->gate->leavesDraft(new: $event->getNewObject(), old: $event->getOldObject()) === true) {
				$this->issuer->fill(object: $event->getNewObject(), event: $event);

				return;
			}

			$this->freeze->apply(event: $event);
		}

	}//end handle()
}//end class
