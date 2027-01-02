<?php

/**
 * The configured Default Organisation, looked up once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\OrganisationMapperInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Looks up the configured Default Organisation's UUID once per instance.
 *
 * The organisation mapper is reached lazily through the container. A failure is
 * logged and remembered as "none", so a read never fails on it.
 */
final class DefaultOrganisationLookup {

	/**
	 * Whether the Default Organisation was looked up already.
	 *
	 * @var bool
	 */
	private bool $read = false;

	/**
	 * The Default Organisation's UUID, once looked up.
	 *
	 * @var string|null
	 */
	private ?string $uuid = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Container the organisation mapper is taken from
	 * @param LoggerInterface    $logger    Logger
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
	public function uuid(): string|null {
		if ($this->read === true) {
			return $this->uuid;
		}

		$this->read = true;
		$this->uuid = $this->readUuid();

		return $this->uuid;
	}//end uuid()

	/**
	 * Read the configured Default Organisation's UUID; a failure is logged and reads as none.
	 *
	 * @return string|null The UUID.
	 */
	private function readUuid(): string|null {
		try {
			$organisations = $this->container->get(OrganisationMapperInterface::class);
			if (($organisations instanceof OrganisationMapperInterface) === true) {
				return self::nonEmptyString(value: $organisations->getDefaultOrganisationFromConfig());
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[MagicOrganizationHandler] Default Organisation unreadable; shipped configuration not admitted',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end readUuid()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function nonEmptyString(mixed $value): string|null {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyString()
}//end class
