<?php

/**
 * OpenRegister CeilingGrants
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Authorization\GrantedRight;

/**
 * The actions a register edit adds, and the schemas they reach, for the editor's grant ceiling.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */
final class CeilingGrants {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $actions The added actions.
	 * @param array<int, Schema> $schemas The schemas the actions reach.
	 */
	public function __construct(
		public readonly array $actions,
		public readonly array $schemas,
	) {
	}//end __construct()

	/**
	 * Every action on every schema, as granted rights, schema by schema.
	 *
	 * @return array<int, GrantedRight> The rights.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function rights(): array {
		$grants = [];
		foreach ($this->schemas as $schema) {
			foreach ($this->actions as $action) {
				$grants[] = new GrantedRight(schema: $schema, action: $action);
			}
		}

		return $grants;
	}//end rights()

	/**
	 * Every action as excess on the register as a whole, for a refusal made without asking the ceiling.
	 *
	 * @param Register $register The register, named in the refusal.
	 *
	 * @return array<int, array{register: ?string, schema: null, action: string}> The excess.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function excessOn(Register $register): array {
		return array_map(
			static fn (string $action): array => ['register' => $register->getSlug(), 'schema' => null, 'action' => $action],
			$this->actions
		);
	}//end excessOn()
}//end class
