<?php

/**
 * The relation rows on an object, as the object relations API reads and writes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

/**
 * The relation rows on an object, as the object relations API reads and writes them.
 *
 * Declares only what callers outside lib/Service use; the container binds it
 * to {@see ObjectRelationService} in ContractBindings.
 *
 * The union of four role interfaces; a caller that needs one role can depend on that role alone.
 */
interface ObjectRelationServiceInterface extends
	ObjectRelationReaderInterface,
	ObjectRelationLinksInterface,
	ObjectRelationProseInterface,
	ObjectRelationLineageInterface {
}//end interface
