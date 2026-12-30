<?php

/**
 * OpenRegister MagicSearchColumns
 *
 * What a magic table search knows about the columns and properties it filters and sorts on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;

/**
 * What a magic table search knows about the columns and properties it filters and sorts on.
 */
final readonly class MagicSearchColumns {
	/**
	 * @param RequestLanguagesInterface|null      $languageService The request's languages, so a translatable property
	 *                                                    sorts by the value the response shows
	 * @param MagicMetadataColumnHealer|null      $metadataColumns Knows which metadata columns a table that could not be healed still lacks
	 * @param PropertySearchProfileInterface|null $searchProfile Search's rules for a property's match type and free-text participation
	 */
	public function __construct(
		public ?RequestLanguagesInterface $languageService = null,
		public ?MagicMetadataColumnHealer $metadataColumns = null,
		public ?PropertySearchProfileInterface $searchProfile = null,
	) {
	}//end __construct()
}//end class
