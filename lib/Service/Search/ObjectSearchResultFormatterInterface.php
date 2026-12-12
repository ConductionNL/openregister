<?php

/**
 * ObjectSearchResultFormatterInterface — turns one rendered object row into a
 * Nextcloud unified-search result entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultEntryFormatterInterface;

/**
 * What the search providers (unified search and the schema-scoped AppHost
 * providers) use of ObjectSearchResultFormatter. Both methods are declared by the Core port
 * Kernel/Contracts/Core/SearchResultEntryFormatterInterface, which callers outside Core type against.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
interface ObjectSearchResultFormatterInterface extends SearchResultEntryFormatterInterface {
}//end interface
