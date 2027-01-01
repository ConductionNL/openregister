<?php

/**
 * ObjectSourceProvider — read-only source of OpenRegister objects backed by a
 * system OTHER than the OpenRegister magic tables (e.g. a CalDAV VTODO
 * collection, or any leaf-integration entity).
 *
 * A provider lets a schema's objects be served LIVE from an external source
 * without copying them into OpenRegister storage. It is strictly read-only:
 * there is no create/update/delete — the external system stays authoritative
 * and writes to a sourced schema are rejected upstream (see GetObject/SaveObject).
 * Returned ObjectEntity instances are built in memory and never persisted.
 *
 * This mirrors the IntegrationProvider `query-time` storage strategy (live read,
 * no local persistence) but operates at the SCHEMA-OBJECT level rather than on
 * per-object sub-resources.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-pluggable-object-source-provider-interface
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;

/**
 * Read-only provider that serves a schema's objects from an external source.
 *
 * The methods are the Kernel port's; providers in other areas implement that port.
 */
interface ObjectSourceProvider extends ObjectSourceProviderInterface {
}//end interface
