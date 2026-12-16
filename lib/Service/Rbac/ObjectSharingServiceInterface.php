<?php

/**
 * ObjectSharingServiceInterface: the part of ObjectSharingService that the object sharing controller uses.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The methods of ObjectSharingService that callers outside its component use.
 * Callers depend on this interface, not on the class.
 *
 * It is the union of ObjectShareGrantsInterface (list, grant and revoke shares on an object) and
 * ObjectShareLinksInterface (share links, e-mail invitations and the sharing scope of a table).
 */
interface ObjectSharingServiceInterface extends ObjectShareGrantsInterface, ObjectShareLinksInterface {
}//end interface
