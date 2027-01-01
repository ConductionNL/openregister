<?php

/**
 * ConfidentialityReadAsk: the question ConfidentialityReadGate answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Confidentiality;

use OCA\OpenRegister\Db\Schema;

/**
 * One read of one object: the schema and action, the object, and the caller.
 *
 * Built in steps, like PermissionAsk: the schema and action first, then the
 * object ({@see about()}) and the caller ({@see askedBy()}, {@see administrator()}).
 * What is not given stays at its default: no object data, no owner, an
 * anonymous caller without groups, and the administrator read from the groups.
 */
final class ConfidentialityReadAsk {

	/**
	 * The object as conditions read it (its data plus `@self`).
	 *
	 * @var array<string, mixed>
	 */
	public array $envelope = [];

	/**
	 * The object's owner.
	 *
	 * @var string|null
	 */
	public ?string $owner = null;

	/**
	 * The caller, null when anonymous.
	 *
	 * @var string|null
	 */
	public ?string $userId = null;

	/**
	 * The caller's groups.
	 *
	 * @var array<int, string>
	 */
	public array $groups = [];

	/**
	 * Nextcloud's administrator verdict for the caller, or null to read the groups.
	 *
	 * @var bool|null
	 */
	public ?bool $administrator = null;

	/**
	 * Constructor.
	 *
	 * @param Schema $schema The object's schema.
	 * @param string $action The action asked.
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly string $action,
	) {
	}//end __construct()

	/**
	 * The object asked about.
	 *
	 * @param array<string, mixed> $envelope The object as conditions read it (its data plus `@self`).
	 * @param string|null          $owner    The object's owner.
	 *
	 * @return self
	 */
	public function about(array $envelope, ?string $owner): self {
		$this->envelope = $envelope;
		$this->owner    = $owner;

		return $this;
	}//end about()

	/**
	 * The caller.
	 *
	 * @param string|null        $userId The caller, null when anonymous.
	 * @param array<int, string> $groups The caller's groups.
	 *
	 * @return self
	 */
	public function askedBy(?string $userId, array $groups): self {
		$this->userId = $userId;
		$this->groups = $groups;

		return $this;
	}//end askedBy()

	/**
	 * Nextcloud's administrator verdict for the caller.
	 *
	 * @param bool|null $administrator The verdict, or null to read the groups.
	 *
	 * @return self
	 */
	public function administrator(?bool $administrator): self {
		$this->administrator = $administrator;

		return $this;
	}//end administrator()

	/**
	 * Whether the caller passes as administrator.
	 *
	 * A verdict from Nextcloud wins over the group list, so an `admin` member
	 * outside `allowed_admin_ranges` is not let past.
	 *
	 * @return bool
	 */
	public function byAdministrator(): bool {
		return ($this->administrator ?? in_array('admin', $this->groups, true));
	}//end byAdministrator()

	/**
	 * Whether the caller owns the object.
	 *
	 * @return bool
	 */
	public function byOwner(): bool {
		return $this->userId !== null && $this->owner === $this->userId;
	}//end byOwner()
}//end class
