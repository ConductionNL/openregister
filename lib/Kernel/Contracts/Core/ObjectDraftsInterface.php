<?php

/**
 * Core port: a caller's own draft objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Drafts of objects: finding, promoting and versioning them, as the union of three roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface ObjectDraftsInterface extends
	ObjectDraftReaderInterface, ObjectDraftPromotionInterface, ObjectDraftVersionsInterface
{
}//end interface
