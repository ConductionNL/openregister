<?php

/**
 * The text signatures duplicate detection compares files and objects by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

/**
 * Bundles the file text grouping and the object text similarity.
 *
 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
 */
final class DedupTextSources {

	/**
	 * Bundle the text sources.
	 *
	 * @param TextGroupFinder           $groups  Groups files by their text signatures.
	 * @param ObjectTextSimilarity|null $objects Scores the `text` match rule; without it a text rule counts for nothing.
	 *
	 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
	 */
	public function __construct(
		public readonly TextGroupFinder $groups,
		public readonly ?ObjectTextSimilarity $objects = null,
	) {
	}//end __construct()
}//end class
