<?php

/**
 * OpenRegister Coordinate String
 *
 * Parses a space-separated coordinate string into coordinate pairs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The `coordinateStringToArray` cast and MappingService's public helper of
 * the same name share this parser.
 *
 * @spec openspec/specs/flow-mapping/spec.md#requirement-one-mapping-engine
 */
final class CoordinateString {

	/**
	 * Converts a coordinate string to an array of coordinates.
	 *
	 * @param string $coordinates A string containing coordinates.
	 *
	 * @return array An array of coordinates; empty for a blank string.
	 *
	 * @spec exclude Pure coordinate-string parsing helper; no orchestration or persisted state.
	 */
	public function toArray(string $coordinates): array {
		if (trim($coordinates) === '') {
			return [];
		}

		// Pairs of space-separated values; an odd value out ends as a pair of one.
		$coordinateArray = array_chunk(explode(' ', $coordinates), 2);
		if (count($coordinateArray) === 1) {
			return $coordinateArray[0];
		}

		return $coordinateArray;
	}//end toArray()
}//end class
