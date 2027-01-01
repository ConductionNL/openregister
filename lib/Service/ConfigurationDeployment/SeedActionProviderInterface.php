<?php

/**
 * SeedActionProviderInterface: a leaf app's repair-time seed, offered as drafts on a running instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

/**
 * A leaf app's seed, staged as a draft set instead of written at repair time.
 *
 * An app implements this and adds it in a listener on
 * {@see RegisterSeedActionProvidersEvent}. `POST /api/configuration/seed/{id}`
 * then opens a draft set holding the values the app's repair seeder would
 * write; values the instance already sets are skipped and named, and nothing
 * is live until the set is deployed.
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
 */
interface SeedActionProviderInterface {

	/**
	 * The provider's id, used in the route: lower-case letters, digits and dashes (normally the app id).
	 *
	 * @return string
	 */
	public function getId(): string;

	/**
	 * What the seed stages, for the set's description.
	 *
	 * @return string
	 */
	public function getLabel(): string;

	/**
	 * The values the seed would write, each `layer` (instance, register, bundle
	 * or subject), `layerRef` (null on the instance layer), `configKey` and `value`.
	 *
	 * @return array<int, array{layer: string, layerRef: ?string, configKey: string, value: mixed}>
	 */
	public function seedEntries(): array;
}//end interface
