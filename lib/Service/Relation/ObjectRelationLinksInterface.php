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
 * Add an external link to an object and remove one relation row.
 */
interface ObjectRelationLinksInterface {

	/**
	 * Add an address outside the product as a relation on an object.
	 *
	 * A URL pasted into a description is invisible to the reverse view, the
	 * graph and the export. As a row with a title and a type it is in all
	 * three, and it costs no new concept: a relation target that happens not
	 * to be an object.
	 *
	 * @param RelationEndpoint $source The object the link hangs off, in its register and schema.
	 * @param ExternalLink $link The address, what to call it, and its type or label.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @throws \InvalidArgumentException When the address is not one.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function addExternalLink(RelationEndpoint $source, ExternalLink $link): ObjectRelation;

	/**
	 * Remove one relation row by its uuid.
	 *
	 * @param string $uuid The row's uuid.
	 *
	 * @return boolean True when a row was removed.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function remove(string $uuid): bool;
}//end interface
