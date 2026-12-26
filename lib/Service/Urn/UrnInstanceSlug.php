<?php

/**
 * OpenRegister UrnInstanceSlug
 *
 * The instance part of an OpenRegister URN.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Urn;

use OCP\IAppConfig;
use OCP\IURLGenerator;

/**
 * Derives the instance slug: the operator's override, else the base url's host, else `localhost`.
 *
 * @spec openspec/specs/urn-resource-addressing/spec.md
 */
final class UrnInstanceSlug {

	/**
	 * Per-app config key for the URN instance identifier ({@see \OCA\OpenRegister\Service\UrnService::APP_CONFIG_INSTANCE}).
	 */
	public const CONFIG_KEY = 'urn_instance';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig    Holds the operator's override.
	 * @param IURLGenerator $urlGenerator Supplies the absolute base url.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The instance slug used in URN construction.
	 *
	 * Resolution order:
	 *   1. App config `openregister.urn_instance` (operator override).
	 *   2. Sanitised host portion of the absolute base url.
	 *   3. Fallback: `localhost`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/urn-resource-addressing/spec.md
	 */
	public function slug(): string {
		$configured = $this->configuredInstance();
		if ($configured !== '') {
			return $this->sanitiseSlug(value: $configured);
		}

		return $this->sanitiseSlug(value: $this->baseUrlHost());
	}//end slug()

	/**
	 * The operator's `openregister.urn_instance` override, empty when unset or unreadable.
	 *
	 * @return string
	 */
	private function configuredInstance(): string {
		try {
			return (string)$this->appConfig->getValueString('openregister', self::CONFIG_KEY, '');
		} catch (\Throwable $e) {
			return '';
		}
	}//end configuredInstance()

	/**
	 * The host of the instance's absolute base url, `localhost` when there is none.
	 *
	 * @return string
	 */
	private function baseUrlHost(): string {
		try {
			$host = parse_url($this->urlGenerator->getAbsoluteURL('/'), PHP_URL_HOST);
		} catch (\Throwable $e) {
			return 'localhost';
		}

		if (is_string($host) === false || $host === '') {
			return 'localhost';
		}

		return $host;
	}//end baseUrlHost()

	/**
	 * Lower-case + replace non-alnum with hyphens for slug-safe use inside the URN body.
	 *
	 * @param string $value The raw value.
	 *
	 * @return string
	 */
	private function sanitiseSlug(string $value): string {
		$slug = strtolower($value);
		$slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $slug;
		return trim($slug, '-');
	}//end sanitiseSlug()

}//end class
