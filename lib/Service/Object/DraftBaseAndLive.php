<?php

/**
 * DraftBaseAndLive: an object's data at a draft's base version and as published now.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The two states a draft's fields are compared against when it is promoted.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */
final readonly class DraftBaseAndLive {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>|null $base The object's data at the draft's base version, or null when unknown.
	 * @param array<string, mixed>      $live The published data.
	 */
	public function __construct(
		public ?array $base,
		public array $live,
	) {
	}//end __construct()

	/**
	 * Whether the published data already holds this value for the field.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function liveHolds(string $field, mixed $value): bool {
		return array_key_exists($field, $this->live) === true && $this->live[$field] === $value;
	}//end liveHolds()

	/**
	 * Whether the published field still has its base presence and value; never when the base is unknown.
	 *
	 * @param string $field The field.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function unchangedSinceBase(string $field): bool {
		if ($this->base === null) {
			return false;
		}

		$inBase = array_key_exists($field, $this->base);
		if ($inBase !== array_key_exists($field, $this->live)) {
			return false;
		}

		return $inBase === false || $this->base[$field] === $this->live[$field];
	}//end unchangedSinceBase()
}//end class
