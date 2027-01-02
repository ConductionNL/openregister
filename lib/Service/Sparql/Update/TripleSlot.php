<?php

/**
 * OpenRegister TripleSlot
 *
 * Where one triple lands in an object patch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\PropertyShape;

/**
 * Where one triple lands: the patch, the property's JSON pointer and shape,
 * and the nested node's shape when the property holds nested nodes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TripleSlot {

	/**
	 * The nested node's shape, or null for a plain value.
	 *
	 * @var NodeShape|null
	 */
	public private(set) ?NodeShape $child = null;

	/**
	 * Name the slot.
	 *
	 * @param ObjectPatch                    $patch  The object's patch.
	 * @param array<int,array<string,mixed>> $triple The triple.
	 * @param string                         $path   The property's JSON pointer.
	 * @param PropertyShape                  $shape  The property's shape.
	 */
	public function __construct(
		public readonly ObjectPatch $patch,
		public readonly array $triple,
		public readonly string $path,
		public readonly PropertyShape $shape,
	) {
	}//end __construct()

	/**
	 * This slot for a property that holds nested nodes of the given shape.
	 *
	 * @param NodeShape|null $child The nested node's shape, or null for a plain value.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function withChild(?NodeShape $child): self {
		$slot        = clone $this;
		$slot->child = $child;
		return $slot;
	}//end withChild()

	/**
	 * Whether the property is a list.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function isList(): bool {
		return $this->shape->get(key: 'type') === 'array';
	}//end isList()

	/**
	 * The shape one value takes: a list's item shape, or the property's own.
	 *
	 * @return PropertyShape
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function valueShape(): PropertyShape {
		if ($this->isList() === true) {
			return $this->shape->items();
		}

		return $this->shape;
	}//end valueShape()

	/**
	 * Add an operation on this slot's path, or below it.
	 *
	 * @param string $op    One of set, append, unset, pull.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function add(string $op, mixed $value): void {
		$this->patch->add(operation: new PatchOperation(op: $op, path: $this->path, value: $value));
	}//end add()
}//end class
