<?php

/**
 * OpenRegister Default Organisation Lookup
 *
 * Reads the configured Default Organisation's UUID once per request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\OrganisationMapperInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The Default Organisation MagicOrganizationHandler admits shipped configuration from.
 *
 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
 */
final class DefaultOrganisationLookup {

	/**
	 * Whether the Default Organisation was looked up already (once per instance).
	 *
	 * @var bool
	 */
	private bool $defaultOrgRead = false;

	/**
	 * The Default Organisation's UUID, once looked up.
	 *
	 * @var string|null
	 */
	private ?string $defaultOrgUuid = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the organisation mapper lazily.
	 * @param LoggerInterface    $logger    Logs an unreadable configuration.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The configured Default Organisation's UUID, or null when none is configured or it cannot be read.
	 *
	 * @return string|null The UUID.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	public function uuid(): ?string {
		if ($this->defaultOrgRead === true) {
			return $this->defaultOrgUuid;
		}

		$this->defaultOrgRead = true;
		try {
			$organisations = $this->container->get(OrganisationMapperInterface::class);
			if (($organisations instanceof OrganisationMapperInterface) === true) {
				$uuid = $organisations->getDefaultOrganisationFromConfig();
				if (is_string($uuid) === true && $uuid !== '') {
					$this->defaultOrgUuid = $uuid;
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[MagicOrganizationHandler] Default Organisation unreadable; shipped configuration not admitted',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return $this->defaultOrgUuid;
	}//end uuid()
}//end class
