<?php

/**
 * One read of a GitHub repository: where, at which ref, and as whom.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;

/**
 * A validated `owner/repo`, an optional ref and the broker identity a read is made with.
 *
 * The coordinates are checked against safe patterns before they are put in a
 * GitHub API path, so a caller-supplied value can never reach another
 * endpoint or another host.
 *
 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
 */
final class GitHubRepoRead {

	/**
	 * A safe owner or repository name.
	 */
	private const NAME_PATTERN = '/^[A-Za-z0-9._-]{1,100}$/D';

	/**
	 * A safe ref: a branch, tag or sha; no spaces, no `..`.
	 */
	private const REF_PATTERN = '/^[A-Za-z0-9._\/-]{1,255}$/D';

	/**
	 * Constructor.
	 *
	 * @param string         $owner        The repository owner.
	 * @param string         $name         The repository name.
	 * @param string|null    $ref          The ref, or null for the default branch.
	 * @param string|null    $credentialId The broker credential, or null for an anonymous read.
	 * @param BrokerIdentity $identity     Who a brokered read is made for.
	 */
	private function __construct(
		public readonly string $owner,
		public readonly string $name,
		public readonly ?string $ref,
		public readonly ?string $credentialId,
		public readonly BrokerIdentity $identity,
	) {
	}//end __construct()

	/**
	 * A read of `owner/repo` at a ref, validated.
	 *
	 * @param string              $repo         The `owner/repo`.
	 * @param string|null         $ref          The ref; null or '' for the default branch.
	 * @param string|null         $credentialId The broker credential; null or '' reads anonymously.
	 * @param BrokerIdentity|null $identity     Who a brokered read is made for; OpenRegister when null.
	 *
	 * @return self
	 *
	 * @throws RuntimeException When the repository or the ref is not a safe GitHub coordinate.
	 *
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public static function of(string $repo, ?string $ref = null, ?string $credentialId = null, ?BrokerIdentity $identity = null): self {
		[$owner, $name] = self::ownerAndName(repo: $repo);

		return new self(
			owner: $owner,
			name: $name,
			ref: self::safeRefOrNull(ref: $ref),
			credentialId: self::trimmedOrNull(value: $credentialId),
			identity: ($identity ?? BrokerIdentity::of())
		);
	}//end of()

	/**
	 * The owner and the name of a trimmed `owner/repo`, each a safe GitHub name.
	 *
	 * @param string $repo The `owner/repo`.
	 *
	 * @return array{0: string, 1: string}
	 *
	 * @throws RuntimeException When either half is not a safe GitHub name.
	 */
	private static function ownerAndName(string $repo): array {
		[$owner, $name] = array_pad(explode('/', trim($repo), 2), 2, '');
		if (self::isSafeName(segment: $owner) === false || self::isSafeName(segment: $name) === false) {
			throw new RuntimeException('Reading a package needs a repository as owner/name.');
		}

		return [$owner, $name];
	}//end ownerAndName()

	/**
	 * The trimmed ref, or null for the default branch when it is empty.
	 *
	 * @param string|null $ref The ref as given.
	 *
	 * @return string|null
	 *
	 * @throws RuntimeException When the ref is not a safe branch, tag or commit name.
	 */
	private static function safeRefOrNull(?string $ref): ?string {
		$ref = self::trimmedOrNull(value: $ref);
		if ($ref !== null) {
			self::assertSafeRef(ref: $ref);
		}

		return $ref;
	}//end safeRefOrNull()

	/**
	 * Refuse a ref that is not a plain branch, tag or commit name.
	 *
	 * @param string $ref The trimmed, non-empty ref.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the ref has an unsafe character or a `..`.
	 */
	private static function assertSafeRef(string $ref): void {
		if (preg_match(self::REF_PATTERN, $ref) !== 1 || str_contains($ref, '..') === true) {
			throw new RuntimeException('The ref is not a branch, tag or commit name.');
		}
	}//end assertSafeRef()

	/**
	 * A trimmed value, or null when nothing is left.
	 *
	 * @param string|null $value The value as given.
	 *
	 * @return string|null
	 */
	private static function trimmedOrNull(?string $value): ?string {
		$value = trim((string)$value);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end trimmedOrNull()

	/**
	 * Whether one half of `owner/name` is a GitHub name and not a `.` or `..` path segment.
	 *
	 * @param string $segment The owner or the repository name.
	 *
	 * @return bool
	 */
	private static function isSafeName(string $segment): bool {
		return preg_match(self::NAME_PATTERN, $segment) === 1 && $segment !== '.' && $segment !== '..';
	}//end isSafeName()

	/**
	 * The API path of the repository, `/repos/<owner>/<name>`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public function apiPath(): string {
		return '/repos/' . $this->owner . '/' . $this->name;
	}//end apiPath()

	/**
	 * The ref to read the tree or archive at: the given one, else `HEAD`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public function treeRef(): string {
		return ($this->ref ?? 'HEAD');
	}//end treeRef()
}//end class
