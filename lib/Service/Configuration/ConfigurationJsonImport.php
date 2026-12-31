<?php

/**
 * ConfigurationJsonImport: one configuration array to import, the configuration it is tracked on and how to import it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;

/**
 * The configuration data and the Configuration entity it is tracked on; owner, app, version and force are withers.
 *
 * The typed form of the six parameters of ConfigurationService::importFromJson(). Each wither returns a copy:
 * `(new ConfigurationJsonImport($data, $configuration))->forApp('opencatalogi')->forced(true)`.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ConfigurationJsonImport {

	/**
	 * The owner of the imported entities.
	 *
	 * @var string|null
	 */
	private ?string $owner = null;

	/**
	 * The app ID for version tracking, read from the data when null.
	 *
	 * @var string|null
	 */
	private ?string $appId = null;

	/**
	 * The version for version tracking, read from the data when null.
	 *
	 * @var string|null
	 */
	private ?string $version = null;

	/**
	 * Import even if the same or a newer version already exists.
	 *
	 * @var boolean
	 */
	private bool $force = false;

	/**
	 * Constructor.
	 *
	 * @param array              $data          The configuration JSON content.
	 * @param Configuration|null $configuration The configuration entity the import is tracked on; an import without one is refused.
	 */
	public function __construct(
		public readonly array $data,
		public readonly ?Configuration $configuration=null,
	) {
	}//end __construct()

	/**
	 * A copy with the owner of the imported entities.
	 *
	 * @param ?string $owner The value.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function ownedBy(?string $owner): self {
		$copy = clone $this;
		$copy->owner = $owner;
		return $copy;
	}//end ownedBy()

	/**
	 * A copy with the app ID for version tracking (null reads it from the data).
	 *
	 * @param ?string $appId The value.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forApp(?string $appId): self {
		$copy = clone $this;
		$copy->appId = $appId;
		return $copy;
	}//end forApp()

	/**
	 * A copy with the version for version tracking (null reads it from the data).
	 *
	 * @param ?string $version The value.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function atVersion(?string $version): self {
		$copy = clone $this;
		$copy->version = $version;
		return $copy;
	}//end atVersion()

	/**
	 * A copy with the force flag: import even if the same or a newer version exists.
	 *
	 * @param bool $force The value.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Carries importFromJson()'s force flag as a value.
	 */
	public function forced(bool $force): self {
		$copy = clone $this;
		$copy->force = $force;
		return $copy;
	}//end forced()

	/**
	 * The owner of the imported entities.
	 *
	 * @return ?string The value.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function owner(): ?string {
		return $this->owner;
	}//end owner()

	/**
	 * The app ID for version tracking, null to read it from the data.
	 *
	 * @return ?string The value.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function appId(): ?string {
		return $this->appId;
	}//end appId()

	/**
	 * The version for version tracking, null to read it from the data.
	 *
	 * @return ?string The value.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function version(): ?string {
		return $this->version;
	}//end version()

	/**
	 * Whether to import even if the same or a newer version already exists.
	 *
	 * @return bool The value.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function force(): bool {
		return $this->force;
	}//end force()
}//end class
