<?php

/**
 * HistoryWriteOnlyStripper - a history change set without its nested write-only values
 *
 * A secret nested inside an untyped property is removed from the object body
 * by `PropertyRbacHandler::stripWriteOnlyProperties()`. Its old and new values
 * in the history are removed by the same rule: the change set's before and
 * after values are rebuilt as two object bodies, stripped, and written back.
 * HistoryEntryRedactor uses it for every entry it gives a reader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-objects-history-withholds-from-its-reader-what-the-object-withholds
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;

/**
 * Strips declared nested write-only paths from a change set's old and new values.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-objects-history-withholds-from-its-reader-what-the-object-withholds
 */
class HistoryWriteOnlyStripper {

	/**
	 * Constructor.
	 *
	 * @param PropertyAccessInterface $properties The render path's property read rules.
	 */
	public function __construct(
		private readonly PropertyAccessInterface $properties,
	) {
	}//end __construct()

	/**
	 * Strip declared nested write-only paths from the old and new values.
	 *
	 * The before and after values are rebuilt as two object bodies and handed
	 * to `stripWriteOnlyProperties()`, the same strip the render path applies
	 * to the object body, so a secret nested in an untyped property is removed
	 * from its history by the rule that removes it from the object.
	 *
	 * @param array  $changed The change set.
	 * @param Schema $schema  The object's schema.
	 *
	 * @return array The change set without nested write-only values.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-objects-history-withholds-from-its-reader-what-the-object-withholds
	 */
	public function strip(array $changed, Schema $schema): array {
		$sides = $this->changeSides(changed: $changed);
		if ($sides['old'] === []) {
			return $changed;
		}

		$stripped = [
			'old' => $this->properties->stripWriteOnlyProperties(schema: $schema, object: $sides['old']),
			'new' => $this->properties->stripWriteOnlyProperties(schema: $schema, object: $sides['new']),
		];

		return $this->withStrippedSides(changed: $changed, stripped: $stripped);
	}//end strip()

	/**
	 * The before and after values of a row's property changes, as two objects.
	 *
	 * @param array<string, mixed> $changed The row's changed map.
	 *
	 * @return array{old: array<string, mixed>, new: array<string, mixed>} The before and after sides.
	 */
	private function changeSides(array $changed): array {
		$sides = ['old' => [], 'new' => []];
		foreach ($changed as $key => $value) {
			if ($this->isPropertyChange(key: (string)$key, value: $value) === true) {
				$sides['old'][$key] = $value['old'];
				$sides['new'][$key] = $value['new'];
			}
		}

		return $sides;
	}//end changeSides()

	/**
	 * Rewrite a row's property changes from their stripped sides; a change stripped from both sides is dropped.
	 *
	 * @param array<string, mixed>                                         $changed  The row's changed map.
	 * @param array{old: array<string, mixed>, new: array<string, mixed>} $stripped The sides with write-only properties removed.
	 *
	 * @return array<string, mixed> The changed map.
	 */
	private function withStrippedSides(array $changed, array $stripped): array {
		foreach (array_keys($changed) as $key) {
			if ($this->isPropertyChange(key: (string)$key, value: $changed[$key]) === false) {
				continue;
			}

			if (array_key_exists($key, $stripped['old']) === false && array_key_exists($key, $stripped['new']) === false) {
				unset($changed[$key]);
				continue;
			}

			$changed[$key] = ['old' => ($stripped['old'][$key] ?? null), 'new' => ($stripped['new'][$key] ?? null)];
		}

		return $changed;
	}//end withStrippedSides()

	/**
	 * Whether a change-set entry is a property's old and new value.
	 *
	 * @param string $key   The change-set key.
	 * @param mixed  $value The change-set value.
	 *
	 * @return bool True for a `{old, new}` pair on a property.
	 */
	private function isPropertyChange(string $key, mixed $value): bool {
		return str_starts_with($key, '@') === false
			&& is_array($value) === true
			&& array_key_exists('old', $value) === true
			&& array_key_exists('new', $value) === true;
	}//end isPropertyChange()
}//end class
