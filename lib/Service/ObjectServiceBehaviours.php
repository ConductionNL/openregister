<?php

/**
 * The behaviours moved out of ObjectService
 *
 * Groups the method traits ObjectService composes, so the class itself names one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The method traits ObjectService composes.
 */
trait ObjectServiceBehaviours
{

    use ObjectServiceAccessors;
    use ObjectServiceDeleteRules;
    use ObjectServiceDeletes;
    use ObjectServiceFolders;
    use ObjectServiceLocks;
    use ObjectServiceMigration;
    use ObjectServiceOperations;
    use ObjectServicePatches;
    use ObjectServiceReads;
    use ObjectServiceRunAs;
    use ObjectServiceSaves;
    use ObjectServiceSearch;
    use ObjectServiceSearchPages;
    use ObjectServiceStreaming;
    use ObjectServiceValidation;
    use ObjectServiceWriteRules;
    use ObjectServiceConstruction;
    use ObjectServiceSamples;
    use ObjectServiceRelations;
}//end trait
