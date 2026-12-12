<?php

/**
 * OpenRegister dedup scoring sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;

/**
 * What the duplicate scorer builds its rule resolver and payload comparator from.
 *
 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
 */
final class DedupScoringSources {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaLookupInterface     $schemaLookup Resolves a schema inside its register (Core port), for the dedup annotation.
	 * @param SimilarityCalculator      $similarity   Pure field-similarity primitives, for the comparator.
	 * @param ObjectTextSimilarity|null $objectTexts  Scores the `text` match rule; without it a text rule counts for nothing.
	 *
	 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
	 */
	public function __construct(
		public readonly SchemaLookupInterface $schemaLookup,
		public readonly SimilarityCalculator $similarity,
		public readonly ?ObjectTextSimilarity $objectTexts = null,
	) {
	}//end __construct()
}//end class
