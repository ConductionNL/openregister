<?php

/**
 * RetentionServiceInterface: the public surface of RetentionService, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\Archival\DestructionListsInterface;
use OCA\OpenRegister\Service\Archival\DisposalEligibilityInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldInterface;
use OCA\OpenRegister\Service\Archival\RetentionDatesInterface;

/**
 * Every public method of RetentionService. Callers depend on this interface, not on the class.
 *
 * The four calls a save makes come from the Core port RecordRetentionStampsInterface, so
 * the object save path (Core) types against that port and not against this Compliance interface.
 * The rest is four roles under Service/Archival; a caller may depend on the thinnest one that
 * covers its use.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-areas-reference-only-lower-areas
 */
interface RetentionServiceInterface extends
	RecordRetentionStampsInterface, RetentionDatesInterface, LegalHoldInterface,
	DisposalEligibilityInterface, DestructionListsInterface
{
}//end interface
