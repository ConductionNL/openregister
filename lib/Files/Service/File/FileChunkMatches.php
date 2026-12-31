<?php

/**
 * OpenRegister FileChunkMatches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * Where a manual entity's value was found in one file's chunks, and the
 * organisation those chunks belong to.
 *
 * ManualEntityService matches before it opens its transaction and writes
 * from this inside it.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class FileChunkMatches {
	/**
	 * Constructor.
	 *
	 * @param array<int, array{chunkId: int, positionStart: int, positionEnd: int, context: string}> $matches      The matcher output.
	 * @param string|null                                                                            $organisation The organisation of the file's chunks.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly array $matches,
		public readonly ?string $organisation,
	) {
	}//end __construct()
}//end class
