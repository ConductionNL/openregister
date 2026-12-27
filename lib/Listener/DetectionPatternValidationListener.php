<?php

/**
 * OpenRegister DetectionPatternValidationListener
 *
 * Refuses, at write time, a detection pattern that would not run safely (REQ-RPD-004).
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
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectWriteValidatorInterface;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use OCA\OpenRegister\Service\RedactionPolicy\RedactionProfileSourceInterface;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use Throwable;

/**
 * Runs {@see DetectionPatternValidator} on every write of a `detectionPattern`
 * in the `redaction-policy` register, so the objects API, the policy pages and
 * an import refuse the same pattern with the same message. Registered through
 * ObjectWriteValidatorInterface, which ContractBindings aliases to this class.
 *
 * @template-implements ObjectWriteValidatorInterface<Event>
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
 */
class DetectionPatternValidationListener implements ObjectWriteValidatorInterface {

	public const ERROR_CODE = 'detection-pattern-invalid';

	public const REGISTER = 'redaction-policy';

	public const SCHEMA = 'detectionPattern';

	/**
	 * The redactionProfile schema: a profile may not bind a document type another profile binds.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	public const PROFILE_SCHEMA = 'redactionProfile';

	/**
	 * The error code of a profile refused for a document type another profile binds.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	public const PROFILE_ERROR_CODE = 'redaction-profile-binding-taken';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface                $schemas   Resolves the written object's schema.
	 * @param RegisterMapperInterface              $registers Resolves its register.
	 * @param RedactionProfileSourceInterface|null $profiles  The other redaction profiles, for the binding check.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterMapperInterface $registers,
		private readonly ?RedactionProfileSourceInterface $profiles = null,
	) {
	}//end __construct()

	/**
	 * Check the object a create or an update is about to write.
	 *
	 * @param Event $event The pre-write event; any other event is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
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
	 * Refuse the write when the object is a detection pattern with problems.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-write event.
	 * @param ObjectEntity                            $object The object about to be written.
	 *
	 * @return void
	 *
	 * @listener-placement inline cheap-bounded — one schema lookup, and for a pattern one register lookup and a
	 *   bounded regex check; deferred, the bad pattern would already be stored.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 */
	private function validate(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		$findSchema = fn (string $ref) => $this->schemas->find($ref, _rbac: false, _multitenancy: false);
		$schemaSlug = $this->slugOf(find: $findSchema, reference: (string)$object->getSchema());
		if ($schemaSlug === self::PROFILE_SCHEMA) {
			$this->validatePolicyProfile(event: $event, object: $object);
			return;
		}

		$isPattern = $this->isDetectionPattern(schemaSlug: $schemaSlug, register: (string)$object->getRegister());
		$problems  = self::patternProblems(isPattern: $isPattern, object: $object);
		if ($problems === []) {
			return;
		}

		$event->setErrors(['code' => self::ERROR_CODE, 'message' => 'The detection pattern cannot be saved: '.implode('; ', $problems).'.']);
		$event->stopPropagation();
	}//end validate()

	/**
	 * Check a profile when it lives in the redaction policy register; a profile elsewhere is not ours.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-write event.
	 * @param ObjectEntity                            $object The profile about to be written.
	 *
	 * @return void
	 */
	private function validatePolicyProfile(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		if ($this->inPolicyRegister(register: (string)$object->getRegister()) === true) {
			$this->validateProfile(event: $event, object: $object);
		}
	}//end validatePolicyProfile()

	/**
	 * What is wrong with the object as a detection pattern: nothing when it is none,
	 * one problem when that could not be read, else the validator's problems.
	 *
	 * @param bool|null    $isPattern Whether it is a pattern; null when that could not be read.
	 * @param ObjectEntity $object    The object about to be written.
	 *
	 * @return array<int, string>
	 */
	private static function patternProblems(bool|null $isPattern, ObjectEntity $object): array {
		if ($isPattern === false) {
			return [];
		}

		if ($isPattern === null) {
			return ['its schema or register could not be read, so it could not be checked'];
		}

		return (new DetectionPatternValidator())->problemsOf(pattern: (array)($object->getObject()));
	}//end patternProblems()

	/**
	 * Refuse a profile that binds a document type another active profile already binds.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-write event.
	 * @param ObjectEntity                            $object The profile about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private function validateProfile(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		if ($this->profiles === null) {
			return;
		}

		$profile          = (array)($object->getObject());
		$profile['@self'] = ['uuid' => (string)$object->getUuid(), 'slug' => (string)$object->getSlug()];
		$conflicts        = (new ProfileResolver())->bindingConflicts(profile: $profile, others: $this->profiles->redactionProfileObjects());
		if ($conflicts === []) {
			return;
		}

		$event->setErrors(['code' => self::PROFILE_ERROR_CODE, 'message' => self::conflictMessage(conflicts: $conflicts)]);
		$event->stopPropagation();
	}//end validateProfile()

	/**
	 * The refusal naming each document type that another profile already binds.
	 *
	 * @param array<string, string> $conflicts The holder per document type.
	 *
	 * @return string
	 */
	private static function conflictMessage(array $conflicts): string {
		$named = [];
		foreach ($conflicts as $type => $holder) {
			$named[] = '"'.$type.'" (bound by '.$holder.')';
		}

		return 'The redaction profile cannot be saved: another profile is already bound to document type '.implode(', ', $named).'.';
	}//end conflictMessage()

	/**
	 * Whether a register reference is the redaction policy register; an unreadable one is not.
	 *
	 * @param string $register The register reference.
	 *
	 * @return bool
	 */
	private function inPolicyRegister(string $register): bool {
		$findRegister = fn (string $ref) => $this->registers->find($ref, _rbac: false, _multitenancy: false);

		return $this->slugOf(find: $findRegister, reference: $register) === self::REGISTER;
	}//end inPolicyRegister()

	/**
	 * Whether the object is a detection pattern of the redaction policy register.
	 *
	 * @param string|null $schemaSlug The schema's slug, null when it could not be read.
	 * @param string      $register   The register reference.
	 *
	 * @return bool|null True or false, or null when a reference that might be one cannot be read.
	 */
	private function isDetectionPattern(string|null $schemaSlug, string $register): bool|null {
		if ($schemaSlug === null) {
			return null;
		}

		if ($schemaSlug !== self::SCHEMA) {
			return false;
		}

		// Another app may hold a schema of the same slug in its own register; its rows are not this policy.
		$registerSlug = $this->slugOf(find: fn (string $ref) => $this->registers->find($ref, _rbac: false, _multitenancy: false), reference: $register);
		if ($registerSlug === null) {
			return null;
		}

		return $registerSlug === self::REGISTER;
	}//end isDetectionPattern()

	/**
	 * The slug a reference resolves to: '' when there is none, null when it cannot be read.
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
		} catch (DoesNotExistException $unresolved) {
			return '';
		} catch (Throwable $unreadable) {
			return null;
		}
	}//end slugOf()
}//end class
