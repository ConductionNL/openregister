<?php
/**
 * WriteValidatorPipeline: runs every registered write validator on an object write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\WriteValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteContext;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidationOutcome;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidatorInterface;

/**
 * The write-validator port's engine side.
 *
 * A validator registers itself once (the container shares this service, so a
 * registration in the app's boot or by another app holds for the request).
 * ObjectService calls run() after JSON Schema has accepted the object: every
 * validator runs, in registration order, and their outcomes are merged. Any
 * `refuse` refuses the write with every validator's entries; otherwise the
 * metadata blocks are held until the object is written and then put into its
 * `validation` envelope under each validator's key. With no validator
 * registered, run() returns at once and the write is as before.
 */
class WriteValidatorPipeline {

	/**
	 * The registered validators, by key, in registration order.
	 *
	 * @var array<string, WriteValidatorInterface>
	 */
	private array $validators = [];

	/**
	 * The metadata blocks waiting for the write they belong to, by validator key; null when none waits.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $held = null;

	/**
	 * The object the held metadata belongs to: register id, schema id, and uuid on an update (null on a create).
	 *
	 * @var array{register: string, schema: string, uuid: string|null}|null
	 */
	private ?array $heldFor = null;

	/**
	 * Register a validator. A second registration under the same key replaces the first.
	 *
	 * @param WriteValidatorInterface $validator The validator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
	 */
	public function register(WriteValidatorInterface $validator): void {
		$this->validators[$validator->key()] = $validator;
	}//end register()

	/**
	 * Whether any validator is registered.
	 *
	 * @return bool True when at least one is.
	 */
	public function hasValidators(): bool {
		return $this->validators !== [];
	}//end hasValidators()

	/**
	 * Run every validator on one write and hold the metadata they return.
	 *
	 * @param ObjectWriteContext $context The write.
	 *
	 * @return array<string, array<string, mixed>> The metadata blocks, by validator key.
	 *
	 * @throws WriteValidationException When any validator refuses.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
	 */
	public function run(ObjectWriteContext $context): array {
		$this->release();
		if ($this->validators === []) {
			return [];
		}

		$outcomes = $this->outcomesOf(context: $context);

		self::refuseOnAny(outcomes: $outcomes);

		$metadata = self::metadataOf(outcomes: $outcomes);
		if ($metadata !== []) {
			$this->held    = $metadata;
			$this->heldFor = self::targetOf(context: $context);
		}

		return $metadata;
	}//end run()

	/**
	 * The object a write's metadata belongs to.
	 *
	 * @param ObjectWriteContext $context The write.
	 *
	 * @return array{register: string, schema: string, uuid: string|null} The target.
	 */
	private static function targetOf(ObjectWriteContext $context): array {
		$uuid = ($context->stored['@self']['id'] ?? $context->stored['id'] ?? null);
		if (is_string($uuid) === false) {
			$uuid = null;
		}

		return ['register' => (string) $context->registerId, 'schema' => (string) $context->schemaId, 'uuid' => $uuid];
	}//end targetOf()

	/**
	 * Whether an object about to be written is the one the held metadata belongs to.
	 *
	 * Another object written in between (a related object the save handler
	 * creates or updates on the way) has another register, schema or uuid.
	 *
	 * @param ObjectEntity $object The object about to be written.
	 *
	 * @return bool True when the held metadata is for this object.
	 */
	private function isHeldFor(ObjectEntity $object): bool {
		$target = $this->heldFor;
		if ($target === null || (string) $object->getRegister() !== $target['register'] || (string) $object->getSchema() !== $target['schema']) {
			return false;
		}

		return $target['uuid'] === null || $target['uuid'] === $object->getUuid();
	}//end isHeldFor()

	/**
	 * Every validator's outcome on one write, by validator key, in registration order.
	 *
	 * @param ObjectWriteContext $context The write.
	 *
	 * @return array<string, WriteValidationOutcome> The outcomes.
	 */
	private function outcomesOf(ObjectWriteContext $context): array {
		$outcomes = [];
		foreach ($this->validators as $key => $validator) {
			$outcomes[$key] = $validator->validate(context: $context);
		}

		return $outcomes;
	}//end outcomesOf()

	/**
	 * Refuse the write when any outcome refuses it, with the entries of every outcome.
	 *
	 * @param array<string, WriteValidationOutcome> $outcomes The outcomes, by validator key, in run order.
	 *
	 * @return void
	 *
	 * @throws WriteValidationException When an outcome refuses; the first refusing key names the error.
	 */
	private static function refuseOnAny(array $outcomes): void {
		$entries = [];
		$refuser = null;
		foreach ($outcomes as $key => $outcome) {
			array_push($entries, ...array_values($outcome->entries));
			if ($outcome->refuses() === true && $refuser === null) {
				$refuser = $key;
			}
		}

		if ($refuser !== null) {
			throw new WriteValidationException(error: $refuser.'_violation', entries: $entries);
		}
	}//end refuseOnAny()

	/**
	 * The metadata blocks of the outcomes that returned one, by validator key.
	 *
	 * @param array<string, WriteValidationOutcome> $outcomes The outcomes, by validator key.
	 *
	 * @return array<string, array<string, mixed>> The blocks.
	 */
	private static function metadataOf(array $outcomes): array {
		$metadata = [];
		foreach ($outcomes as $key => $outcome) {
			if ($outcome->metadata !== null) {
				$metadata[$key] = $outcome->metadata;
			}
		}

		return $metadata;
	}//end metadataOf()

	/**
	 * Put the held metadata into the object about to be written, and let it go.
	 *
	 * Called from the creating and updating events, so the blocks are stored in
	 * the same write as the object. Only the object the metadata was held for
	 * takes it (same register and schema, and on an update the same uuid); a
	 * related object the save handler writes on the way is left alone. Each
	 * block replaces the validator's previous block; other keys of the
	 * envelope stay.
	 *
	 * @param ObjectEntity $object The object about to be written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
	 */
	public function writeHeldInto(ObjectEntity $object): void {
		if ($this->held === null || $this->isHeldFor(object: $object) === false) {
			return;
		}

		$validation = $object->getValidation();
		if (is_array($validation) === false) {
			$validation = [];
		}

		$object->setValidation(array_merge($validation, $this->held));
		$this->release();
	}//end writeHeldInto()

	/**
	 * Let held metadata go without writing it (the write failed or ended).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
	 */
	public function release(): void {
		$this->held    = null;
		$this->heldFor = null;
	}//end release()
}//end class
