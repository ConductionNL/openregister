<?php

/**
 * Where a personal API token's grant is kept.
 *
 * A Nextcloud app password is not an OpenRegister row, so its grant cannot
 * live beside it the way a Consumer's lives in `authorizationConfiguration`.
 * It is kept as a user value of the token's owner, keyed by the token id: no
 * migration, no table of our own, and a grant is only ever read from the
 * namespace of the user the token belongs to, so writing a grant for an id
 * that is not yours narrows nothing anybody uses.
 *
 * The stored record carries the grant, who issued it and when, and every
 * renewal (a changed end date) with its actor and new end date, so renewing
 * is a recorded act and not a silent overwrite (REQ-SAT-003).
 *
 * 🔴 UNREADABLE IS NOT ABSENT. A value that is present but cannot be decoded
 * is returned as an unreadable record, which binds as a grant that permits
 * nothing. Only a value that is not there at all means "no grant".
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IConfig;

/**
 * Reads and writes the grant of a user's personal API token.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class PersonalTokenGrantStore {

	/**
	 * The user-value key prefix; the token id follows it.
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'token_grant_';

	/**
	 * The prefix a personal token's id carries as `actorVia`, telling it apart from a Consumer uuid.
	 *
	 * @var string
	 */
	public const ACTOR_PREFIX = PersonalTokenActor::PREFIX;

	/**
	 * How many renewals a record keeps; the oldest drop off first.
	 *
	 * @var int
	 */
	public const MAX_RENEWALS = 20;

	/**
	 * The app value listing every token that carries a grant, so a sweep can find them.
	 *
	 * @var string
	 */
	public const INDEX_KEY = 'personal_token_grants';

	/**
	 * Constructor.
	 *
	 * @param IConfig $config Holds the user values.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The stored record of a token's grant.
	 *
	 * @param string $uid     The token's owner.
	 * @param string $tokenId The token id.
	 *
	 * @return array<string, mixed>|null The record (`grant`, `issuedBy`, `issuedAt`, `renewals`),
	 *                                   `['grant' => false]` when present but unreadable, or null when absent.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function read(string $uid, string $tokenId): ?array {
		$raw = (string) $this->config->getUserValue($uid, AppIdentity::APP_ID, self::key(tokenId: $tokenId), '');
		if ($raw === '') {
			return null;
		}

		$record = json_decode($raw, true);
		if (is_array($record) === false || is_array(($record['grant'] ?? null)) === false) {
			return ['grant' => false];
		}

		return $record;
	}//end read()

	/**
	 * The grant a token carries, as `StoredTokenGrant::read()` reads it.
	 *
	 * @param string $uid     The token's owner.
	 * @param string $tokenId The token id.
	 *
	 * @return TokenGrant|null The grant, an empty grant when unreadable, or null when there is none.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function grantFor(string $uid, string $tokenId): ?TokenGrant {
		$record = $this->read(uid: $uid, tokenId: $tokenId);
		if ($record === null) {
			return null;
		}

		return StoredTokenGrant::read(stored: $record['grant'], tokenId: self::actorId(tokenId: $tokenId));
	}//end grantFor()

	/**
	 * Store a token's grant, recording a renewal when the end date changes.
	 *
	 * @param PersonalTokenRef $token The token, by owner and id.
	 * @param TokenGrantWrite  $issue The validated grant, who issues or renews it, when, and the token's name
	 *                                (null keeps the stored one).
	 *
	 * @return array<string, mixed> The stored record.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function write(PersonalTokenRef $token, TokenGrantWrite $issue): array {
		$previous = $this->read(uid: $token->uid, tokenId: $token->tokenId);
		$record   = self::issuedRecord(issue: $issue, previous: $previous);

		$label = $issue->label;
		if ($label === null && is_string(($previous['label'] ?? null)) === true) {
			$label = $previous['label'];
		}

		if ($label !== null && $label !== '') {
			$record['label'] = $label;
		}

		$this->config->setUserValue($token->uid, AppIdentity::APP_ID, self::key(tokenId: $token->tokenId), (string) json_encode($record));
		$this->index(token: $token, present: true);

		return $record;
	}//end write()

	/**
	 * The record of an issue: a fresh one, or the readable previous one carried on with
	 * its first issuer and moment, and a renewal added when the end date changes.
	 *
	 * @param TokenGrantWrite           $issue    The issue.
	 * @param array<string, mixed>|null $previous The stored record, or null when there is none.
	 *
	 * @return array<string, mixed> The record, without its label.
	 */
	private static function issuedRecord(TokenGrantWrite $issue, ?array $previous): array {
		$at     = $issue->now->format(DateTimeInterface::ATOM);
		$record = ['grant' => $issue->grant, 'issuedBy' => $issue->actor, 'issuedAt' => $at, 'renewals' => []];
		if ($previous === null || is_array($previous['grant']) === false) {
			return $record;
		}

		$record['issuedBy'] = (string) ($previous['issuedBy'] ?? $issue->actor);
		$record['issuedAt'] = (string) ($previous['issuedAt'] ?? $at);
		$record['renewals'] = self::renewalsAfter(issue: $issue, previous: $previous, at: $at);

		return $record;
	}//end issuedRecord()

	/**
	 * The previous record's renewals, with one added when the issue changes the end date; the newest MAX_RENEWALS are kept.
	 *
	 * @param TokenGrantWrite      $issue    The issue.
	 * @param array<string, mixed> $previous The stored record, with a grant.
	 * @param string               $at       The issue's moment, as ATOM.
	 *
	 * @return array<int, mixed> The renewals.
	 */
	private static function renewalsAfter(TokenGrantWrite $issue, array $previous, string $at): array {
		$renewals = self::renewalsOf(record: $previous);
		$oldEnd   = ($previous['grant']['expiresAt'] ?? null);
		$newEnd   = ($issue->grant['expiresAt'] ?? null);
		if ($oldEnd === $newEnd) {
			return $renewals;
		}

		$renewals[] = ['by' => $issue->actor, 'at' => $at, 'from' => $oldEnd, 'expiresAt' => $newEnd];
		return array_slice($renewals, -self::MAX_RENEWALS);
	}//end renewalsAfter()

	/**
	 * Remove a token's grant, which gives the token its owner's full rights again.
	 *
	 * @param string $uid     The token's owner.
	 * @param string $tokenId The token id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function remove(string $uid, string $tokenId): void {
		$this->config->deleteUserValue($uid, AppIdentity::APP_ID, self::key(tokenId: $tokenId));
		$this->index(token: new PersonalTokenRef(uid: $uid, tokenId: $tokenId), present: false);
	}//end remove()

	/**
	 * Every token that carries a grant, as its owner and id.
	 *
	 * @return array<int, array{uid: string, tokenId: string}> The tokens.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function all(): array {
		$entries = json_decode((string) $this->config->getAppValue(AppIdentity::APP_ID, self::INDEX_KEY, '[]'), true);
		if (is_array($entries) === false) {
			return [];
		}

		$tokens = [];
		foreach ($entries as $entry) {
			if (self::isTokenEntry(entry: $entry) === true) {
				$tokens[] = ['uid' => $entry['uid'], 'tokenId' => $entry['tokenId']];
			}
		}

		return $tokens;
	}//end all()

	/**
	 * Whether a stored index entry names a token: an owner and an id, both strings.
	 *
	 * @param mixed $entry One decoded entry of the index.
	 *
	 * @return bool True when the entry carries a string uid and tokenId.
	 *
	 * @psalm-assert-if-true array{uid: string, tokenId: string} $entry
	 */
	private static function isTokenEntry(mixed $entry): bool {
		return is_array($entry) === true && is_string(($entry['uid'] ?? null)) === true && is_string(($entry['tokenId'] ?? null)) === true;
	}//end isTokenEntry()

	/**
	 * Add a token to, or drop it from, the index.
	 *
	 * @param PersonalTokenRef $token   The token.
	 * @param bool             $present Whether the token now carries a grant.
	 *
	 * @return void
	 */
	private function index(PersonalTokenRef $token, bool $present): void {
		$tokens = array_values(
			array_filter(
				$this->all(),
				static fn (array $entry): bool => ($entry['uid'] !== $token->uid || $entry['tokenId'] !== $token->tokenId)
			)
		);
		if ($present === true) {
			$tokens[] = ['uid' => $token->uid, 'tokenId' => $token->tokenId];
		}

		$this->config->setAppValue(AppIdentity::APP_ID, self::INDEX_KEY, (string) json_encode($tokens));
	}//end index()

	/**
	 * The id a personal token is named by in `actorVia`, whoami and the rate limit.
	 *
	 * @param string $tokenId The Nextcloud token id.
	 *
	 * @return string The prefixed id.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-the-effective-grant-is-visible-and-writes-name-the-token
	 */
	public static function actorId(string $tokenId): string {
		return PersonalTokenActor::idOf(tokenId: $tokenId);
	}//end actorId()

	/**
	 * The user-value key for a token.
	 *
	 * @param string $tokenId The token id.
	 *
	 * @return string The key.
	 */
	private static function key(string $tokenId): string {
		return self::KEY_PREFIX.$tokenId;
	}//end key()

	/**
	 * The renewals a stored record already carries.
	 *
	 * @param array<string, mixed> $record The stored record.
	 *
	 * @return array<int, array<string, mixed>> The renewals.
	 */
	private static function renewalsOf(array $record): array {
		$renewals = ($record['renewals'] ?? []);
		if (is_array($renewals) === false) {
			return [];
		}

		return array_values(array_filter($renewals, 'is_array'));
	}//end renewalsOf()
}//end class
