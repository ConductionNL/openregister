<?php

/**
 * SourcedObjectNotFoundException: a write on an object an external source does not hold for this caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use RuntimeException;

/**
 * Thrown by an object-source provider when a write addresses a record that is
 * absent, or that the caller may not write and so must not learn exists.
 *
 * One exception for both cases, so the response cannot tell them apart. The
 * object API answers it with 404 and its message, instead of the 500 an
 * unexpected failure gets. It stays a RuntimeException, so every caller that
 * already catches the provider's refusals keeps catching it.
 *
 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
 */
class SourcedObjectNotFoundException extends RuntimeException {
}//end class
