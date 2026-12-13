<?php

/**
 * ListenerDeferralInterface: what listeners outside the component use of ListenerDeferralService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface as DeferralPort;

/**
 * Deferring listener work to actor-forwarded chunk jobs.
 *
 * DEFAULT_CHUNK_SIZE, isDeferralEnabled(), defer() and flushAll() come from
 * the Core port it extends. ContractBindings
 * binds it to ListenerDeferralService, so every listener resolves the same
 * shared instance and its buffers coalesce.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
interface ListenerDeferralInterface extends DeferralPort {
}//end interface
