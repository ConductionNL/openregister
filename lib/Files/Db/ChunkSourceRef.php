<?php

/**
 * OpenRegister ChunkSourceRef.
 *
 * The source a chunk was cut from: its type and its id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The source a chunk was cut from, and the condition that selects that source's chunks.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */
final class ChunkSourceRef {

	/**
	 * One source.
	 *
	 * @param string $sourceType Source type identifier.
	 * @param int    $sourceId   Source identifier.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	public function __construct(
		public readonly string $sourceType,
		public readonly int $sourceId,
	) {
	}//end __construct()

	/**
	 * The condition that a chunk belongs to this source, with both values bound as typed parameters.
	 *
	 * @param IQueryBuilder $qb The query the condition is for.
	 *
	 * @return ICompositeExpression The source type and source id, both equal.
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	public function conditionOn(IQueryBuilder $qb): ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->eq('source_type', $qb->createNamedParameter($this->sourceType, IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq('source_id', $qb->createNamedParameter($this->sourceId, IQueryBuilder::PARAM_INT))
		);
	}//end conditionOn()
}//end class
