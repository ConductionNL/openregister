<?php

/**
 * OpenRegister referenced field
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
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

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Schema;

/**
 * A field of the object a reference property points to: `<property>.<field>` on the queried schema.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ReferencedField {
	/**
	 * Constructor.
	 *
	 * @param Schema $schema   The schema being queried.
	 * @param string $property The reference property.
	 * @param string $field    The field of the referenced schema.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly string $property,
		public readonly string $field,
	) {
	}//end __construct()
}//end class
