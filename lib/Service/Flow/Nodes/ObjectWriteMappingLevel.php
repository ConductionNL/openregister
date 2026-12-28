<?php

/**
 * One level of an object-write step's field mapping, with its dotted path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * The mapping at one level and the dotted path that level sits at, for messages.
 *
 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
 */
final readonly class ObjectWriteMappingLevel {
	/**
	 * Constructor.
	 *
	 * @param array<mixed, mixed> $fields The mapping at this level.
	 * @param string              $prefix The dotted path of this level; empty at the top.
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public function __construct(
		public array $fields,
		public string $prefix='',
	) {
	}//end __construct()

	/**
	 * The dotted path of one key at this level.
	 *
	 * @param int|string $key The key.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public function pathOf(int|string $key): string {
		return $this->prefix.(string)$key;
	}//end pathOf()

	/**
	 * The level one key opens: its nested mapping, under that key's path.
	 *
	 * @param int|string          $key    The key.
	 * @param array<mixed, mixed> $fields Its nested mapping.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public function under(int|string $key, array $fields): self {
		return new self(fields: $fields, prefix: $this->pathOf(key: $key).'.');
	}//end under()
}//end class
