<?php

/**
 * OpenRegister URN instance slug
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
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service;

use OCP\IAppConfig;
use OCP\IURLGenerator;

/**
 * The instance part of an OpenRegister URN.
 *
 * @spec openspec/specs/urn-resource-addressing/spec.md
 */
final class UrnInstanceSlug
{

	/**
	 * Build the instance slug reader.
	 *
	 * @param IAppConfig    $appConfig    The app config a configured instance name is read from.
	 * @param IURLGenerator $urlGenerator The base URL whose host is the fallback.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The instance slug: the configured instance name, or the host of the base URL.
	 *
	 * @return string The slug, lower-case with runs of other characters as one hyphen.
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
			return (string)$this->appConfig->getValueString('openregister', UrnService::APP_CONFIG_INSTANCE, '');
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
	 * @param string $value The raw value to sanitise.
	 *
	 * @return string The sanitised slug.
	 */
	private function sanitiseSlug(string $value): string {
		$slug = strtolower($value);
		$slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? $slug;
		return trim($slug, '-');
	}//end sanitiseSlug()
}//end class
