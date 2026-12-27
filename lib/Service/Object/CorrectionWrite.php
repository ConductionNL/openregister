<?php

/**
 * OpenRegister correction write.
 *
 * Checks a correction's reason and values and writes it through the ordinary
 * save path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\CorrectionRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The write half of a correction: the checks on what is sent, and the save.
 *
 * The caller has already checked the correction right; this class reads the
 * stored record without RBAC for that reason.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-a-correction-is-its-own-act-with-a-required-reason-req-rgc-003
 */
final class CorrectionWrite {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The write path a correction goes through.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Check the reason and the values, then save the corrected record.
	 *
	 * @param string           $actor  The id of the correcting user, who holds the right.
	 * @param CorrectionTarget $target The register, schema and object the correction is made on.
	 * @param array            $values The properties to correct, mapped to their corrected values.
	 * @param string|null      $reason Why the values are wrong. Required.
	 *
	 * @return array{object: ObjectEntity, context: array} The corrected record and the correction context.
	 *
	 * @throws CorrectionRefusedException When there is no reason, or nothing to correct.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function apply(string $actor, CorrectionTarget $target, array $values, ?string $reason): array {
		$correction = new Correction(target: $target, reason: self::requiredReason(reason: $reason), values: self::correctableValues(values: $values));

		return $this->save(actor: $actor, correction: $correction);
	}//end apply()

	/**
	 * Write a checked correction through the save path and record it on the audit trail.
	 *
	 * @param string     $actor      The id of the correcting user, who holds the right.
	 * @param Correction $correction The record, the reason and the values.
	 *
	 * @return array{object: ObjectEntity, context: array} The corrected record and the correction context.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function save(string $actor, Correction $correction): array {
		$target    = $correction->target;
		$existing  = $this->storedRecord(target: $target);
		$before    = $existing->getObject();
		$corrected = $this->saveOver(existing: $existing, target: $target, values: array_merge($before, $correction->values));

		$fields  = self::fieldChanges(before: $before, values: $correction->values);
		$context = ['correction' => ['reason' => $correction->reason, 'right' => CorrectionService::RIGHT, 'actor' => $actor, 'fields' => $fields]];
		return ['object' => $corrected, 'context' => $context];
	}//end save()

	/**
	 * Save the merged values over the stored record, through the normal save path.
	 *
	 * @param ObjectEntity     $existing The stored record.
	 * @param CorrectionTarget $target   The register, schema and object id.
	 * @param array            $values   The stored values with the corrections merged in.
	 *
	 * @return ObjectEntity The corrected record.
	 */
	private function saveOver(ObjectEntity $existing, CorrectionTarget $target, array $values): ObjectEntity {
		return $this->objectService->saveObject(
			object: $values,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target->register, schema: $target->schema),
				uuid: $existing->getUuid()
			)
		);
	}//end saveOver()

	/**
	 * The record as stored, read without RBAC: the right was checked on the caller.
	 *
	 * @param CorrectionTarget $target The register, schema and object id.
	 *
	 * @return ObjectEntity The stored record.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function storedRecord(CorrectionTarget $target): ObjectEntity {
		$this->objectService->setRegister(register: $target->register);
		$this->objectService->setSchema(schema: $target->schema);

		return $this->objectService->findSilent(
			id: $target->id,
			options: new ObjectFindOptions(register: $target->register, schema: $target->schema),
			_rbac: false,
			_multitenancy: false
		);
	}//end storedRecord()

	/**
	 * The trimmed reason, which a correction cannot do without.
	 *
	 * @param string|null $reason Why the values are wrong.
	 *
	 * @return string
	 *
	 * @throws CorrectionRefusedException When there is no reason.
	 */
	private static function requiredReason(?string $reason): string {
		$reason = trim((string)$reason);
		if ($reason === '') {
			throw new CorrectionRefusedException(message: 'A correction needs a reason. Say why the recorded value is wrong.');
		}

		return $reason;
	}//end requiredReason()

	/**
	 * The values a correction may change: no metadata, internal or identity keys.
	 *
	 * @param array $values The values sent.
	 *
	 * @return array The values to correct.
	 *
	 * @throws CorrectionRefusedException When none is left.
	 */
	private static function correctableValues(array $values): array {
		$values = array_filter($values, self::isCorrectable(...), ARRAY_FILTER_USE_KEY);
		if ($values === []) {
			throw new CorrectionRefusedException(message: 'A correction needs at least one value to correct.');
		}

		return $values;
	}//end correctableValues()

	/**
	 * Whether a key names a value a correction may change.
	 *
	 * @param int|string $key The key.
	 *
	 * @return bool
	 */
	private static function isCorrectable(int|string $key): bool {
		return str_starts_with((string)$key, '@') === false
			&& str_starts_with((string)$key, '_') === false
			&& in_array((string)$key, ['id', 'uuid', 'register', 'schema'], true) === false;
	}//end isCorrectable()

	/**
	 * Each corrected property with its stored and its corrected value.
	 *
	 * @param array $before The values as they were stored.
	 * @param array $values The values as corrected.
	 *
	 * @return array<string, array{old: mixed, new: mixed}>
	 */
	private static function fieldChanges(array $before, array $values): array {
		$fields = [];
		foreach ($values as $property => $value) {
			$fields[(string)$property] = ['old' => ($before[$property] ?? null), 'new' => $value];
		}

		return $fields;
	}//end fieldChanges()
}//end class
