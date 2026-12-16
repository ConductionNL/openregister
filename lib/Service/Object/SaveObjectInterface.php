<?php

/**
 * SaveObjectInterface: the public surface of SaveObject, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

/**
 * Every public method of SaveObject, as the union of its role interfaces. Callers depend on this
 * interface or on the role they use, not on the class.
 */
interface SaveObjectInterface extends
	SaveObjectRelationScannerInterface,
	SaveObjectWriterInterface,
	SaveObjectRelatedUpdateGuardInterface,
	SaveObjectUpdaterInterface,
	SaveObjectRunStateInterface,
	SaveObjectDefaultsInterface,
	SaveObjectCascadeInterface,
	SaveObjectStreamingInterface {
}//end interface
