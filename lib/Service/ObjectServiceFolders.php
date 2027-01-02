<?php

/**
 * Object folders on ObjectService
 *
 * Folder binding checks, moved out of ObjectService unchanged.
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

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;
use OCP\IUser;

/**
 * Object folders on ObjectService.
 */
trait ObjectServiceFolders
{

    /**
     * Ensure object folder exists, create if needed.
     *
     * @param string|null $uuid        Object UUID
     * @param IUser|null  $currentUser Explicit acting user forwarded to the
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *                                 defense-in-depth re-validation; falls
     *                                 back to `IUserSession::getUser()`.
     *                                 Non-HTTP callers (cron, import
     *                                 pipelines) MUST pass an explicit user.
     *
     * @return void
     */
    private function ensureObjectFolder(?string $uuid, ?IUser $currentUser=null, ?ObjectEntity $stored=null): void
    {
        if ($uuid === null) {
            return;
        }

        $this->revalidateFolderBinding(uuid: $uuid, currentUser: $currentUser, stored: $stored);

        // Lazy folder creation: do NOT create a Files folder for an
        // object that has none. Most objects never get a file attached,
        // so eagerly creating a per-object folder on every save (a)
        // clutters the Files tree with thousands of empty folders and
        // (b) can bind the object to a folder created in a
        // no-session/system context (e.g. config-import seeding) that a
        // later editor cannot access — which then denies the edit with
        // folder_access_denied. The folder is created on demand the
        // first time a file is actually uploaded to the object
        // (CreateFileHandler → getObjectFolder, which creates-if-missing).
    }//end ensureObjectFolder()

    /**
     * Re-validate the folder binding of a stored object for the acting user.
     *
     * @param string     $uuid        The object uuid.
     * @param IUser|null $currentUser The acting user, null to use the session.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the user cannot access the bound folder, or the check fails.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function revalidateFolderBinding(string $uuid, ?IUser $currentUser, ?ObjectEntity $stored=null): void
    {
        try {
            $this->assertStoredFolderBinding(uuid: $uuid, currentUser: $currentUser, stored: $stored);
        } catch (Exception $e) {
            $this->handleFolderBindingFailure(failure: $e, uuid: $uuid);
        }
    }//end revalidateFolderBinding()

    /**
     * Decide what a failed folder-binding re-check means for the save.
     *
     * @param Exception $failure The exception the re-check raised
     * @param string    $uuid    The object being saved
     *
     * @return void
     *
     * @throws FolderAccessDeniedException When access is denied or the binding could not be checked
     */
    private function handleFolderBindingFailure(Exception $failure, string $uuid): void
    {
        if ($failure instanceof FolderAccessDeniedException) {
            // Propagate folder-access denials up to the controller.
            throw $failure;
        }

        if ($failure instanceof OcpDoesNotExistException) {
            // No stored object yet: let SaveObject handle the creation.
            $this->logFolderBindingSkipped(failure: $failure, uuid: $uuid);
            return;
        }

        // The binding could not be checked, so the save is refused.
        $this->logger->warning(
            message: '[ObjectService] Folder binding re-check failed, save refused',
            context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'exception' => $failure]
        );
        throw new FolderAccessDeniedException(attemptedFolderId: '', previous: $failure);
    }//end handleFolderBindingFailure()

    /**
     * Log that the folder binding was not re-checked because the object cannot be loaded yet.
     *
     * @param OcpDoesNotExistException $failure Why the object could not be loaded.
     * @param string                   $uuid    The object identifier.
     *
     * @return void
     */
    private function logFolderBindingSkipped(OcpDoesNotExistException $failure, string $uuid): void
    {
        $this->logger->debug(
            message: '[ObjectService] Folder binding not re-validated, object not loadable',
            context: [
                'uuid' => $uuid,
                'exception' => $failure->getMessage(),
            ]
        );
    }//end logFolderBindingSkipped()

    /**
     * Look up a stored object and check its folder binding, when it has one.
     *
     * @param string     $uuid        The object uuid.
     * @param IUser|null $currentUser The acting user, null to use the session.
     * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
     *
     * @return void
     *
     * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the user cannot access the bound folder.
     * @throws Exception When the object lookup fails.
     *
     * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
     */
    private function assertStoredFolderBinding(string $uuid, ?IUser $currentUser, ?ObjectEntity $stored=null): void
    {
        // Scoped for the same reason enforceReadOnlyOnUpdate() above is:
        // we are on the save path with both register and schema already
        // resolved, so there is no reason to fall back to the
        // cross-table search (openregister#1520). Unscoped, this was the
        // third full-instance UUID resolution in a single update.
        // The permission check of this save already found this row with the same
        // scope and filters; reuse it instead of a second lookup (openregister#21028).
        $existingObject = $this->storedRowFor(uuid: $uuid, stored: $stored) ?? $this->objectMapper->find(
            $uuid,
            register: $this->currentRegister,
            schema: $this->currentSchema
        );

        if ($this->hasFolderBinding(folder: $existingObject->getFolder()) === true) {
            // Defense in depth (PR #1431 review concern): the
            // `setSelfMetadata` access check only fires when the
            // write payload includes `@self.folder`. Pre-PR
            // cross-tenant bindings (or any subsequent save that
            // touches other fields) would otherwise pass through
            // unchecked. Re-validate the existing binding on every
            // save so the check applies uniformly. Throws
            // `FolderAccessDeniedException` → HTTP 403 at the
            // controller layer when the acting user cannot access
            // the bound folder. The existing binding is kept, so no
            // folder id is returned (auto-create is not needed).
            $this->storage->fileService->assertObjectFolderAccessible(
                object: $existingObject,
                currentUser: $currentUser
            );
        }
    }//end assertStoredFolderBinding()
}//end trait
