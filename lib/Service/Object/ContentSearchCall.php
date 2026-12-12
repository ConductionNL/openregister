<?php

/**
 * OpenRegister ContentSearchCall
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Value object of ContentSearchHandler; the widening behaviour is owned by the handler.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;

/**
 * One {@see ContentSearchHandler::widen()}: what the caller asked to widen and
 * the guards the chunk arm resolves and probes under.
 */
final class ContentSearchCall
{
    /**
     * Constructor.
     *
     * @param ContentSearchWidening $widening The query, the metadata page and the caller's organisation.
     * @param AccessFlags           $access   Whether RBAC and multitenancy apply.
     *
     * @spec exclude Value object of ContentSearchHandler; the widening behaviour is owned by the handler.
     */
    public function __construct(
        public readonly ContentSearchWidening $widening,
        public readonly AccessFlags $access,
    ) {
    }//end __construct()

    /**
     * The chunk-store query for the term, as the dictionary expanded it (#4038).
     *
     * @param int $limit The candidate pool size.
     *
     * @return KeywordChunkSearch
     */
    public function keywordSearch(int $limit): KeywordChunkSearch
    {
        return new KeywordChunkSearch(query: (string)$this->widening->searchTerm(), limit: $limit, unrankedFallback: true, termGroups: $this->widening->termGroups);
    }//end keywordSearch()

    /**
     * The request-scoped memo key of the resolved candidates: the term and the
     * guard flags, which are all the chunk query and the resolve depend on.
     *
     * @return string|false The key, false when it cannot be encoded.
     */
    public function memoKey(): string|false
    {
        return json_encode([$this->widening->searchTerm(), $this->widening->termGroups, $this->access->rbac, $this->access->multitenancy]);
    }//end memoKey()
}//end class
