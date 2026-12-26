<?php

/**
 * OpenRegister TokenGrantCeiling
 *
 * Judges a token grant against the issuer's own rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\GrantExceedsGranterException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;

/**
 * Every verb a token grant gives, judged on every schema it names (REQ-RAH-002).
 *
 * A grant that names no schema reaches only what its user may do at request
 * time, so it gives nothing beyond the issuer and is not judged. Without a
 * signed-in issuer or a check to ask, the grant is refused, never stored on a guess.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */
class TokenGrantCeiling {

	/**
	 * Constructor.
	 *
	 * @param GrantCeiling|null          $ceiling The one grant ceiling check.
	 * @param SchemaMapperInterface|null $schemas Finds the schemas a grant names.
	 */
	public function __construct(
		private readonly ?GrantCeiling $ceiling=null,
		private readonly ?SchemaMapperInterface $schemas=null,
	) {
	}//end __construct()

	/**
	 * The refusal body for a grant beyond the issuer's rights, or null when it may be stored.
	 *
	 * @param IUser|null           $issuer The signed-in issuer.
	 * @param array<string, mixed> $grant  The grant as sent.
	 *
	 * @return array<string, mixed>|null `{error: grant-exceeds-granter, excess}`, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function refusal(?IUser $issuer, array $grant): ?array {
		$slugs = $this->stringList(grant: $grant, key: 'schemas');
		$verbs = array_values(array_unique($this->stringList(grant: $grant, key: 'verbs')));
		if ($slugs === [] || $verbs === []) {
			return null;
		}

		try {
			if ($issuer === null || $this->lacksCeiling() === true) {
				throw $this->unattributedExcess(verbs: $verbs);
			}

			$this->ceiling->assertWithin(granter: $issuer, grants: $this->grantedRights(slugs: $slugs, verbs: $verbs));
		} catch (GrantExceedsGranterException $refusal) {
			return $refusal->body();
		}

		return null;
	}//end refusal()

	/**
	 * The refusal for a grant with no issuer or no ceiling to check it against: every verb is excess.
	 *
	 * @param array<int, string> $verbs The granted verbs.
	 *
	 * @return GrantExceedsGranterException The refusal.
	 */
	private function unattributedExcess(array $verbs): GrantExceedsGranterException {
		return new GrantExceedsGranterException(
			excess: array_map(static fn (string $verb): array => ['register' => null, 'schema' => null, 'action' => $verb], $verbs)
		);
	}//end unattributedExcess()

	/**
	 * The string entries of a grant list.
	 *
	 * @param array  $grant The grant.
	 * @param string $key   The list's key.
	 *
	 * @return array<int, string> The strings.
	 */
	private function stringList(array $grant, string $key): array {
		return array_values(array_filter((array)($grant[$key] ?? []), 'is_string'));
	}//end stringList()

	/**
	 * Whether there is no ceiling or schema lookup to check a grant against.
	 *
	 * @return bool True when either is missing.
	 */
	private function lacksCeiling(): bool {
		return $this->ceiling === null || $this->schemas === null;
	}//end lacksCeiling()

	/**
	 * Every verb on every named schema that exists; a schema that does not exist reaches nothing.
	 *
	 * @param array<int, string> $slugs The schema slugs the grant names.
	 * @param array<int, string> $verbs The verbs it gives.
	 *
	 * @return array<int, GrantedRight> The rights to judge.
	 */
	private function grantedRights(array $slugs, array $verbs): array {
		$grants = [];
		foreach ($slugs as $slug) {
			try {
				$schema = $this->schemas->find(id: $slug, _rbac: false, _multitenancy: false);
			} catch (DoesNotExistException $e) {
				continue;
			}

			foreach ($verbs as $verb) {
				$grants[] = new GrantedRight(schema: $schema, action: $verb);
			}
		}

		return $grants;
	}//end grantedRights()
}//end class
