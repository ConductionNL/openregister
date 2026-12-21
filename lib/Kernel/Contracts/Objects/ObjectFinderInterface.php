<?php

/**
 * ObjectFinderInterface: Finds one object, raising when it is missing or not.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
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

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Finds one object, raising when it is missing or not.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectFinderInterface
{

    /**
     * Finds an object by ID or UUID and renders it.
     *
     * @param int|string             $id            The object ID or UUID.
     * @param ObjectFindOptions|null $options       Register, schema, extend and files, plus `render`
     *                                              (false when the caller performs its own single render,
     *                                              e.g. ObjectsController::show(); permission checks and
     *                                              read logging still run) and `audit` (false for
     *                                              machine-to-machine reads inside one operation).
     * @param bool                   $_rbac         Whether to apply RBAC checks (default: true). Deprecated: pass $scope.
     * @param bool                   $_multitenancy Whether to apply multitenancy filtering (default: true). Deprecated: pass $scope.
     * @param AccessScope|null       $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return ObjectEntity|null The rendered object (or the raw entity when `render` is false) or null.
     *
     * @throws Exception If the object is not found.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Complex permission and context handling requires multiple branches
     * @SuppressWarnings(PHPMD.NPathComplexity)       Multiple optional parameters create many execution paths
     *
     * @spec exclude Facade coordinating GetObject + permission check + RenderObject handlers;
     *   read/RBAC/render behavior owned by object-interactions / rbac-scopes / files-render-extension.
     */
    public function find(
    	int | string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null
    ): ?ObjectEntity;

    /**
     * Gets an object by its ID without creating an audit trail.
     *
     * Only for a read the audit trail already covers or that serves no one:
     * a re-read inside a write that is itself audited, a system job, or a
     * lookup that hands nothing on. A read whose object is served to a
     * caller uses find(). Every caller in lib/ is listed, with its reason, in
     * tests/Unit/Architecture/UnauditedReadCallersTest.php, which fails on a
     * new one.
     *
     * @param string                 $id            The ID of the object to get.
     * @param ObjectFindOptions|null $options       Register, schema, extend and files; render and audit are ignored.
     * @param bool                   $_rbac         Whether to apply RBAC checks (default: true). Deprecated: pass $scope.
     * @param bool                   $_multitenancy Whether to apply multitenancy filtering (default: true). Deprecated: pass $scope.
     * @param AccessScope|null       $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return ObjectEntity The retrieved object.
     *
     * @throws Exception If there is an error during retrieval.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @spec exclude Facade variant of find() that skips audit logging; read behavior owned by object-interactions / audit-trail-immutable.
     */
    public function findSilent(
    	string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true, ?AccessScope $scope=null
    ): ObjectEntity;

}//end interface
