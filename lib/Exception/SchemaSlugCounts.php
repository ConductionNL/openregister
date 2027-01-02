<?php

/**
 * OpenRegister SchemaSlugCounts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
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

namespace OCA\OpenRegister\Exception;

/**
 * The two counts a SchemaNotInRegisterException reports: how many schemas elsewhere
 * carry the slug, and how many schemas the named register carries.
 *
 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
 */
final readonly class SchemaSlugCounts {
	/**
	 * The counts.
	 *
	 * @param int $candidatesElsewhere Count of same-slug schemas outside the register.
	 * @param int $registerSchemaCount How many schemas the named register carries.
	 */
	public function __construct(
		public int $candidatesElsewhere=0,
		public int $registerSchemaCount=0,
	) {
	}//end __construct()
}//end class
