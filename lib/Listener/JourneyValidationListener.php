<?php

/**
 * JourneyValidationListener: refuse a journey object its author may not save.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Form\JourneyAuthoringValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * On ObjectCreatingEvent and ObjectUpdatingEvent: a `journey` in the `forms` register is judged before it is written.
 *
 * Access, steps, next rules and each write's mapping are checked by
 * JourneyAuthoringValidator; a finding stops the write with the findings
 * attached. An object whose schema or register cannot be read is refused
 * rather than written unchecked.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
class JourneyValidationListener implements IEventListener {

	/**
	 * The register journeys live in.
	 *
	 * @var string
	 */
	public const REGISTER = 'forms';

	/**
	 * The journey schema's slug.
	 *
	 * @var string
	 */
	public const SCHEMA = 'journey';

	/**
	 * The refusal code.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'journey-invalid';

	/**
	 * Wire the listener.
	 *
	 * @param SchemaMapperInterface     $schemas   Reads the written object's schema slug.
	 * @param RegisterMapperInterface   $registers Reads the written object's register slug.
	 * @param JourneyAuthoringValidator $validator Judges the journey.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterMapperInterface $registers,
		private readonly JourneyAuthoringValidator $validator,
	) {
	}//end __construct()

	/**
	 * Validate the object of a create, or the new object of an update; ignore any other event.
	 *
	 * @param Event $event The inbound event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->validate(event: $event, object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->validate(event: $event, object: $event->getNewObject());
		}

	}//end handle()

	/**
	 * The object's data, or the empty list when it holds none.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function writtenData(ObjectEntity $object): array {
		$data = $object->getObject();

		return $data;
	}//end writtenData()

	/**
	 * Judge a journey before it is written; leave every other object alone.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-write event.
	 * @param ObjectEntity                            $object The object about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	protected function validate(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		$schema = $this->schemaSlug(object: $object);
		if (self::isOtherSchema(schema: $schema) === true) {
			return;
		}

		$register = $this->registerSlug(object: $object);
		if (self::isOtherRegister(schema: $schema, register: $register) === true) {
			return;
		}

		if ($schema === null || $register === null) {
			$this->refuseUnreadable(event: $event);
			return;
		}

		$this->judge(event: $event, object: $object);
	}//end validate()

	/**
	 * Refuse a write whose schema or register could not be read, so it cannot be checked.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 *
	 * @return void
	 */
	private function refuseUnreadable(ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$this->refuse(
			event: $event,
			refusal: [
				'message' => 'The object could not be checked against the journey rules, so it was not saved: its schema or register could not be read.',
				'findings' => [],
			]
		);
	}//end refuseUnreadable()

	/**
	 * Whether the object's schema is known and is not the journey schema.
	 *
	 * @param string|null $schema The schema slug, null when it could not be read.
	 *
	 * @return bool
	 */
	private static function isOtherSchema(string|null $schema): bool {
		return $schema !== null && $schema !== self::SCHEMA;
	}//end isOtherSchema()

	/**
	 * Whether, with both slugs known, the object's register is not the journey register.
	 *
	 * @param string|null $schema   The schema slug, null when it could not be read.
	 * @param string|null $register The register slug, null when it could not be read.
	 *
	 * @return bool
	 */
	private static function isOtherRegister(string|null $schema, string|null $register): bool {
		return $schema !== null && $register !== null && $register !== self::REGISTER;
	}//end isOtherRegister()

	/**
	 * The slug of the written object's schema: '' when absent or unknown, null when it cannot be read.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return string|null The slug.
	 */
	private function schemaSlug(ObjectEntity $object): ?string {
		return $this->slugOf(
			find: fn (string $ref) => $this->schemas->find($ref, _rbac: false, _multitenancy: false),
			reference: (string)$object->getSchema()
		);
	}//end schemaSlug()

	/**
	 * The slug of the written object's register: '' when absent or unknown, null when it cannot be read.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return string|null The slug.
	 */
	private function registerSlug(ObjectEntity $object): ?string {
		return $this->slugOf(
			find: fn (string $ref) => $this->registers->find($ref, _rbac: false, _multitenancy: false),
			reference: (string)$object->getRegister()
		);
	}//end registerSlug()

	/**
	 * Refuse a journey the validator finds fault with; let a sound one through.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-write event.
	 * @param ObjectEntity                            $object The journey about to be written.
	 *
	 * @return void
	 */
	private function judge(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		$findings = $this->validator->validate(body: $this->writtenData(object: $object));
		if ($findings === []) {
			return;
		}

		$this->refuse(
			event: $event,
			refusal: ['message' => 'The journey cannot be saved: ' . implode('; ', array_column($findings, 'message')), 'findings' => $findings]
		);
	}//end judge()

	/**
	 * Stop the write with the refusal.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent                            $event   The pre-write event.
	 * @param array{message: string, findings: list<array<string, mixed>>} $refusal What is wrong, and the findings behind it.
	 *
	 * @return void
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $refusal): void {
		$event->setErrors(['code' => self::ERROR_CODE, 'message' => $refusal['message'], 'findings' => $refusal['findings']]);
		$event->stopPropagation();
	}//end refuse()

	/**
	 * A schema's or register's slug: '' when absent or unknown, null when it cannot be read.
	 *
	 * @param callable $find      Finds the entity by reference.
	 * @param string   $reference The id, uuid or slug.
	 *
	 * @return string|null The slug.
	 */
	private function slugOf(callable $find, string $reference): ?string {
		if ($reference === '') {
			return '';
		}

		try {
			return (string)$find($reference)->getSlug();
		} catch (DoesNotExistException) {
			return '';
		} catch (Throwable) {
			return null;
		}
	}//end slugOf()
}//end class
