<?php

/**
 * ObjectServiceState: the handlers and mappers an ObjectService keeps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SaveBoundaryInterface;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectSearchServices;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObjectInterface;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\IAppContainer;
use Psr\Log\LoggerInterface;

/**
 * the handlers and mappers an ObjectService keeps.
 */
trait ObjectServiceState
{
    /**
     * Removal collaborators (delete, cascade, merge, migrate), the write bundle's own group.
     *
     * @var ObjectRemovalServices
     */
    private ObjectRemovalServices $removal;

    /**
     * Storage collaborators (object folders, cache handler, object sources), the platform bundle's own group.
     *
     * @var ObjectStorageServices
     */
    private readonly ObjectStorageServices $storage;

    /**
     * Read collaborators (get, render, relations), the query bundle's own group.
     *
     * @var ObjectReadServices
     */
    private readonly ObjectReadServices $read;

    /**
     * Collaborator taken from the authorisation bundle.
     *
     * @var PermissionHandlerInterface
     */
    private readonly PermissionHandlerInterface $permissionHandler;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var SaveObjectInterface
     */
    private SaveObjectInterface $saveHandler;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var SaveObjects
     */
    private SaveObjects $saveObjectsHandler;

    /**
     * Search collaborators (search query, query, facets), the query bundle's own group.
     *
     * @var ObjectSearchServices
     */
    private readonly ObjectSearchServices $search;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var ValidateObjectInterface
     */
    private ValidateObjectInterface $validateHandler;

    /**
     * Collaborator taken from the history bundle.
     *
     * @var LockHandler
     */
    private LockHandler $lockHandler;

    /**
     * Collaborator taken from the shaping bundle.
     *
     * @var UtilityHandler
     */
    private readonly UtilityHandler $utilityHandler;

    /**
     * Collaborator taken from the save bundle.
     *
     * @var ValidationHandler
     */
    private ValidationHandler $validationHandler;

    /**
     * Collaborator taken from the mappers bundle.
     *
     * @var RegisterMapperInterface
     */
    private readonly RegisterMapperInterface $registerMapper;

    /**
     * Collaborator taken from the mappers bundle.
     *
     * @var SchemaMapperInterface
     */
    private readonly SchemaMapperInterface $schemaMapper;

    /**
     * Collaborator taken from the mappers bundle.
     *
     * @var MagicMapperInterface
     */
    private readonly MagicMapperInterface $objectMapper;

    /**
     * The caller bundle, kept whole: user session, user and group managers, token grant source.
     *
     * @var ObjectCallerServices
     */
    private readonly ObjectCallerServices $caller;

    /**
     * Collaborator taken from the authorisation bundle.
     *
     * @var OrganisationServiceInterface
     */
    private readonly OrganisationServiceInterface $organisationService;

    /**
     * Collaborator taken from the runtime bundle.
     *
     * @var LoggerInterface
     */
    private readonly LoggerInterface $logger;

    /**
     * Collaborator taken from the shaping bundle.
     *
     * @var DateTimeNormalizer
     */
    private readonly DateTimeNormalizer $dateTimeNormalizer;

    /**
     * Collaborator taken from the runtime bundle.
     *
     * @var IAppContainer
     */
    private readonly IAppContainer $container;

    /**
     * Collaborator taken from the history bundle.
     *
     * @var SaveBoundaryInterface|null
     */
    private ?SaveBoundaryInterface $autoTransitions;
}//end trait
