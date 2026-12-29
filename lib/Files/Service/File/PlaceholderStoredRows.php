<?php

/**
 * What a file already stores per entity value for an anonymisation: the
 * stable entity rows and the exception grounds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * The stored rows of one file that an anonymisation run reads per value, as one value.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class PlaceholderStoredRows {

	/**
	 * Constructor.
	 *
	 * @param array<string, array{id: int, type: string}> $entityRows The file's entity rows, keyed by value.
	 * @param array<string, array<int, string>>           $grounds    The exception grounds of each value, in stored order.
	 */
	public function __construct(
		public readonly array $entityRows=[],
		public readonly array $grounds=[],
	) {
	}//end __construct()
}//end class
