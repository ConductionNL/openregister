<?php

/**
 * ReferencingObject: one object the relation index says references a losing record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

/**
 * The identity and data of an object that points at a losing record.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */
final readonly class ReferencingObject {

	/**
	 * Constructor.
	 *
	 * @param string               $uuid     The object's uuid.
	 * @param string|null          $register Its register.
	 * @param string|null          $schema   Its schema.
	 * @param array<string, mixed> $data     Its stored data.
	 */
	public function __construct(
		public string $uuid,
		public ?string $register,
		public ?string $schema,
		public array $data,
	) {
	}//end __construct()

	/**
	 * The move of one of this object's fields from its value before to after.
	 *
	 * @param string $path   The field that moves.
	 * @param mixed  $before The field's value now.
	 * @param mixed  $after  The field's value once relinked.
	 *
	 * @return ReferenceMove
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	public function moveOf(string $path, mixed $before, mixed $after): ReferenceMove {
		return new ReferenceMove(
			objectUuid: $this->uuid,
			register: $this->register,
			schema: $this->schema,
			path: $path,
			before: $before,
			after: $after
		);
	}//end moveOf()
}//end class
