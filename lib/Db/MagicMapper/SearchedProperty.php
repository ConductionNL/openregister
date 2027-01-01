<?php

/**
 * SearchedProperty
 *
 * One schema property a full-text search compares with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * One schema property a full-text search compares with: its name and its
 * schema declaration. It never leaves MagicSearchHandler.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class SearchedProperty
{
	/**
	 * Constructor.
	 *
	 * @param string $field  The property name.
	 * @param mixed  $config The property's schema declaration.
	 */
	public function __construct(
		public readonly string $field,
		public readonly mixed $config,
	) {
	}//end __construct()
}//end class
