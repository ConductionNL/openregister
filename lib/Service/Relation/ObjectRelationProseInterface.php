<?php

/**
 * The relation rows on an object, as the object relations API reads and writes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

use OCA\OpenRegister\Db\ObjectRelation;

/**
 * Record and withdraw the references a prose field makes.
 */
interface ObjectRelationProseInterface {

	/**
	 * Record a reference somebody wrote in prose, on both sides.
	 *
	 * The seam with the timeline change: it resolves the pattern out of the
	 * text and renders the link, and calls this to write the row. One row per
	 * direction, both carrying the same anchor, so withdrawing the text
	 * withdraws both and leaves neither half of a link behind.
	 *
	 * Idempotent per anchor and target: saving the same note twice does not
	 * write the mention twice.
	 *
	 * @param ProseMention $mention The object the text belongs to and the one it names, each in its
	 *                              register and schema; the anchor that identifies the text so it can
	 *                              be withdrawn; and the vocabulary key, when there is one.
	 *
	 * @return array<int, ObjectRelation> The rows written, one per direction.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function recordProseReference(ProseMention $mention): array;

	/**
	 * Withdraw every row one piece of text wrote, on both sides.
	 *
	 * @param string $sourceUuid The object the text belongs to.
	 * @param string $anchor The anchor.
	 *
	 * @return int The number of rows withdrawn.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function withdrawProseReferences(string $sourceUuid, string $anchor): int;
}//end interface
