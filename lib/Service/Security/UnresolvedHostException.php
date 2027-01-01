<?php

/**
 * A URL's host could not be looked up, so it is not fetched.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Security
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

namespace OCA\OpenRegister\Service\Security;

use InvalidArgumentException;

/**
 * Thrown by SafeFetchUrl when a host gave no address, even after the retries.
 *
 * It is still an InvalidArgumentException, so every caller that refuses an
 * unsafe URL also refuses this one (fail closed); a caller that wants to say
 * what went wrong can catch it first.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class UnresolvedHostException extends InvalidArgumentException {
}//end class
