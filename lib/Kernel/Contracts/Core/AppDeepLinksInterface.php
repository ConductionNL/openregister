<?php
/**
 * AppDeepLinksInterface: the deep link, icon and app label registered for a register/schema pair.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\DeepLinkResolverInterface;

/**
 * What Core asks of the deep link registry to present an object as the app that owns it.
 *
 * Core search builds each result with the owning app's link, icon and label, and the
 * comments catalogue names one collection per claiming app; the registry lives in
 * Integrations and binds its answer in its own wiring.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
 */
interface AppDeepLinksInterface extends DeepLinkResolverInterface {

	/**
	 * The registration an app made for a register/schema pair: its app id, label and routes.
	 *
	 * A caller that needs the claiming app (`->appId`) or its label (`->label()`) reads
	 * them from here.
	 *
	 * @param int $registerId The register database ID.
	 * @param int $schemaId   The schema database ID.
	 *
	 * @return \OCA\OpenRegister\Dto\DeepLinkRegistration|null The registration, or null when no app claimed the pair.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function resolve(int $registerId, int $schemaId): ?\OCA\OpenRegister\Dto\DeepLinkRegistration;


	/**
	 * The owning app's own route for a file attached to an object of this register and schema.
	 *
	 * @param int                  $registerId The object's register id.
	 * @param int                  $schemaId   The object's schema id.
	 * @param array<string, mixed> $fileData   The file hit (fileId, objectUuid, register, schema).
	 *
	 * @return string|null The URL, or null when no app registered a file route for the pair.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function resolveFileUrl(int $registerId, int $schemaId, array $fileData): ?string;

	/**
	 * What the apps have claimed so far, for a caller that lists them (the platform capability).
	 *
	 * @return array<int,\OCA\OpenRegister\Dto\DeepLinkRegistration> One entry per claimed register/schema pair, oldest first.
	 *
	 * @spec openspec/changes/platform-comments-entity/tasks.md#task-1.1
	 */
	public function registrations(): array;


	/**
	 * The owning app's own route for a task about an object of this register and schema.
	 *
	 * @param int                  $registerId The subject's register id.
	 * @param int                  $schemaId   The subject's schema id.
	 * @param array<string, mixed> $taskData   The task row (uuid, objectUuid, registerId, schemaId).
	 *
	 * @return string|null The URL, or null when no app registered a task route for the pair.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function resolveTaskUrl(int $registerId, int $schemaId, array $taskData): ?string;
}//end interface
