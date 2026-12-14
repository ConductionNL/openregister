<?php

/**
 * RegisterScopedSchemaResolverInterface: what callers use of RegisterScopedSchemaResolver.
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

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;

/**
 * Resolves a schema identifier inside the boundary of a named register.
 *
 * The methods are declared on the Core port SchemaLookupInterface, which this interface
 * extends, so a reader of either name resolves the same class.
 */
interface RegisterScopedSchemaResolverInterface extends SchemaLookupInterface {
}//end interface
