<?php

/**
 * The party records, plus the unscoped lookup a trusted write needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface;

/**
 * The party records as a trusted writer reads them.
 *
 * Kept apart from {@see PartyServiceInterface} so a caller that may only read
 * with its caller's rights never sees the unscoped lookup. The lookup itself is
 * {@see TrustedObjectReadInterface::findUnscoped()}, the port an area above
 * Processes reads it through. The container binds both to {@see PartyService}.
 */
interface TrustedPartyReaderInterface extends PartyServiceInterface, TrustedObjectReadInterface {
}//end interface
