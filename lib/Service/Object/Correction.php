<?php

/**
 * OpenRegister correction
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Exception\CorrectionRefusedException;

/**
 * One correction, checked: the record it is made on, the values it corrects
 * and the reason it is recorded under.
 *
 * The constructor refuses an empty reason and a correction with nothing
 * correctable left, so a Correction is never empty and never unexplained.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class Correction {
	/**
	 * The register, schema and object the correction is made on.
	 *
	 * @var CorrectionTarget
	 */
	public readonly CorrectionTarget $target;

	/**
	 * Why the values were wrong, trimmed and non-empty.
	 *
	 * @var string
	 */
	public readonly string $reason;

	/**
	 * The correctable properties, mapped to their corrected values.
	 *
	 * @var array
	 */
	public readonly array $values;

	/**
	 * Build a correction once its reason and its values have passed their checks.
	 *
	 * @param CorrectionTarget $target The register, schema and object the correction is made on.
	 * @param string|null      $reason Why the values are wrong. Required.
	 * @param array            $values The properties to correct, mapped to their corrected values.
	 *
	 * @throws CorrectionRefusedException When there is no reason, or nothing to correct.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function __construct(CorrectionTarget $target, ?string $reason, array $values) {
		$this->target = $target;
		$this->reason = self::requiredReason(reason: $reason);
		$this->values = self::correctableValues(values: $values);
	}//end __construct()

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
	 *
	 * @return array<string, array{old: mixed, new: mixed}>
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function fieldChanges(array $before): array {
		$fields = [];
		foreach ($this->values as $property => $value) {
			$fields[(string)$property] = ['old' => ($before[$property] ?? null), 'new' => $value];
		}

		return $fields;
	}//end fieldChanges()
}//end class
