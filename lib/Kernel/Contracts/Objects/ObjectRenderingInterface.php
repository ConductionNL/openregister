<?php

/**
 * ObjectRenderingInterface: Renders an object, its extended sub-objects, and a validation failure as a response.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessScope;

/**
 * Renders an object, its extended sub-objects, and a validation failure as a response.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectRenderingInterface
{

    /**
     * Renders the rendered object.
     *
     * A top-level render: depth 0, nothing preloaded.
     *
     * @param ObjectEntity         $entity        The entity to be rendered
     * @param RenderSelection|null $selection     The extend, filter, fields and unset lists; null renders the plain object
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true) Deprecated: pass $scope.
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true) Deprecated: pass $scope.
     * @param AccessScope|null     $scope         Which access checks apply; wins over $_rbac and $_multitenancy when given.
     *
     * @return array Rendered entity data
     *
     * @spec exclude Facade delegating object rendering to the render handler;
     *   render contract owned by files-render-extension / schema-driven-read-coercion.
     */
    public function renderEntity(
        ObjectEntity $entity,
        ?RenderSelection $selection=null,
        bool $_rbac=true,
        bool $_multitenancy=true,
        ?AccessScope $scope=null
    ): array;

    /**
     * Get the objects cache containing all extended/related objects indexed by UUID.
     *
     * This method returns all objects that were loaded during rendering (via _extend).
     * Objects are indexed by their UUID for easy lookup by the frontend.
     * Should be called after renderEntity() to get the extended objects.
     *
     * @return array<string, array> Objects indexed by UUID
     */
    public function getExtendedObjects(): array;

    /**
     * Clear the created sub-objects cache.
     *
     * Should be called before processing a new parent object.
     *
     * @return void
     *
     * @spec exclude One-line delegation to SaveObject::clearCreatedSubObjects(); cache-reset plumbing.
     */
    public function clearCreatedSubObjects(): void;

    /**
     * Handle validation exceptions
     *
     * @param ValidationException|CustomValidationException $exception The exception to handle
     *
     * @return \OCP\AppFramework\Http\JSONResponse JSON error response
     *
     * @deprecated
     *
     * @spec exclude Deprecated one-line delegation to ValidateObject::handleValidationException(); error-shaping plumbing.
     */
    public function handleValidationException(ValidationException|CustomValidationException $exception): \OCP\AppFramework\Http\JSONResponse;

}//end interface
