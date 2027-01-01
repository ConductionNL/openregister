<?php

/**
 * RouteTemplateSource — where a route URL template is kept between processes, and what else its key depends on.
 *
 * Bundles the cache factory and the app manager a caller of RouteUrlTemplate needs, so the
 * collaborator bundles that carry them pass one value instead of two.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\OpenRegister\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * The shared cache and the scope of OpenRegister's route URL templates.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
 */
final class RouteTemplateSource {
	/**
	 * The name of the distributed cache the templates are kept in.
	 */
	public const CACHE_NAME = 'openregister-route-templates';

	/**
	 * Bundle the collaborators.
	 *
	 * @param ICacheFactory|null $cacheFactory Gives the cache shared between processes, or null for none.
	 * @param IAppManager|null   $appManager   Gives OpenRegister's version, part of a template's key, or null.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	public function __construct(
		private readonly ?ICacheFactory $cacheFactory=null,
		private readonly ?IAppManager $appManager=null,
	) {
	}//end __construct()

	/**
	 * The cache shared between processes for the templates, or null without a cache factory.
	 *
	 * @return ICache|null
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	public function cache(): ?ICache {
		return $this->cacheFactory?->createDistributed(self::CACHE_NAME);
	}//end cache()

	/**
	 * OpenRegister's version, which a template's key depends on, or '' without an app manager.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-save-builds-the-objects-uri-without-loading-the-route-table
	 */
	public function scope(): string {
		return (string) ($this->appManager?->getAppVersion('openregister') ?? '');
	}//end scope()
}//end class
