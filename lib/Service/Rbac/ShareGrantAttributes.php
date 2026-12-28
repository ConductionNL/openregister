<?php

/**
 * What one core share declares about an OpenRegister object grant.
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
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Formats\UuidFormat;
use OCP\Share\IShare;
use Throwable;

/**
 * Reads the three things a share says about a grant: which object, which
 * extension verbs, and whether it travels to descendants.
 *
 * WHY THIS IS ITS OWN CLASS. ADR-010 rides OpenRegister's extra concepts in
 * core's share attribute bag, because core's share record has no field for a
 * concept core does not have. Reading that bag is fiddly in one direction
 * only: every read has to survive a share whose node has gone, an attribute
 * bag that is null, and a value stored as JSON by one writer and as an array
 * by another. All three answers therefore default to the SAFE side, and
 * keeping them together is what makes "safe" mean one thing.
 *
 * It holds no state and takes the share as an argument, so the resolver and
 * the sharing service can each own one without sharing anything but the
 * rules.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */
class ShareGrantAttributes {

	/**
	 * The attribute scope OpenRegister's extension verbs live under.
	 *
	 * @var string
	 */
	public const VERB_ATTRIBUTE_SCOPE = 'openregister';

	/**
	 * The attribute key holding the verb list.
	 *
	 * @var string
	 */
	public const VERB_ATTRIBUTE_KEY = 'verbs';

	/**
	 * The attribute key marking a grant as not travelling to descendants.
	 *
	 * @var string
	 */
	public const INHERITABLE_ATTRIBUTE_KEY = 'inheritable';

	/**
	 * The attribute key marking a share as a sharer's view of an object folder.
	 *
	 * Such a share gives a user who may share the object a view of its folder,
	 * which core requires of whoever creates a share. It grants nothing.
	 *
	 * @var string
	 */
	public const SHARER_ACCESS_KEY = 'sharerAccess';

	/**
	 * Whether a share is a sharer's view of an object folder rather than a grant.
	 *
	 * Only a user share made by the folder's own account counts, so the mark on
	 * a share anybody else made cannot take that share out of the grants.
	 *
	 * @param IShare $share The share to inspect.
	 *
	 * @return bool True when the share is a marked view from the folder's account.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function isSharerAccess(IShare $share): bool {
		try {
			if ($share->getShareType() !== IShare::TYPE_USER || $share->getSharedBy() !== $share->getShareOwner()) {
				return false;
			}

			$raw = $share->getAttributes()?->getAttribute(self::VERB_ATTRIBUTE_SCOPE, self::SHARER_ACCESS_KEY);
		} catch (Throwable $e) {
			return false;
		}

		return $raw === true;
	}//end isSharerAccess()

	/**
	 * Whether a grant travels to the object's descendants.
	 *
	 * Rides in the same attribute bag as the extension verbs, for the same
	 * reason ADR-010 puts them there: core's share record has no field for a
	 * concept core does not have.
	 *
	 * DEFAULTS TO TRUE, and that direction is the point. Every grant written
	 * before this flag existed meant "inheritable", because inheritance was
	 * how they were resolved; defaulting to false would silently remove access
	 * from every one of them, which is a lock-out nobody asked for and which
	 * would be blamed on the hierarchy change rather than on this one.
	 *
	 * Only an explicit, recognisable FALSE turns it off. A malformed value is
	 * read as inheritable rather than guessed at, so a typo cannot quietly
	 * narrow a grant either.
	 *
	 * @param IShare $share The share.
	 *
	 * @return bool False only when the grant is explicitly marked as local.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function inheritableOf(IShare $share): bool {
		$raw = self::verbScopeAttribute(share: $share, key: self::INHERITABLE_ATTRIBUTE_KEY);

		// Only an explicit, recognisable FALSE marks a grant local.
		return in_array($raw, [false, 0, '0', 'false'], true) === false;
	}//end inheritableOf()

	/**
	 * One attribute of the share's verb scope, or null when the share carries
	 * no attributes or they cannot be read.
	 *
	 * @param IShare $share The share.
	 * @param string $key   The attribute key.
	 *
	 * @return mixed The raw attribute value.
	 */
	private static function verbScopeAttribute(IShare $share, string $key): mixed {
		try {
			$attributes = $share->getAttributes();
			if ($attributes === null) {
				return null;
			}

			return $attributes->getAttribute(self::VERB_ATTRIBUTE_SCOPE, $key);
		} catch (Throwable $e) {
			return null;
		}
	}//end verbScopeAttribute()

	/**
	 * The extension verbs one share carries.
	 *
	 * @param IShare $share The share.
	 *
	 * @return string[] The verbs, empty when it carries none.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function verbsOf(IShare $share): array {
		$raw = self::verbScopeAttribute(share: $share, key: self::VERB_ATTRIBUTE_KEY);
		if (is_string($raw) === true) {
			$raw = json_decode($raw, true);
		}

		if (is_array($raw) === false) {
			return [];
		}

		return array_values(
			array_filter($raw, static fn ($verb) => is_string($verb) === true && $verb !== '')
		);
	}//end verbsOf()

	/**
	 * The object UUID a share's folder name names, or null when it names none.
	 *
	 * An object's folder is named after its UUID — the convention
	 * `FolderManagementHandler` creates and `FileMapper::findOwningObjectUuid()`
	 * already relies on. A share on a FILE inside that folder is a file share
	 * and grants no object. The name is only a candidate: the share grants the
	 * object only when its node is the folder stored for that object.
	 *
	 * @param IShare $share The share to inspect.
	 *
	 * @return string|null The granted object's UUID, or null.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function objectUuidOf(IShare $share): string|null {
		if ($this->isSharerAccess(share: $share) === true) {
			return null;
		}

		$name = self::sharedFolderName(share: $share);

		// Only accept something UUID-shaped. Register and schema folders sit in
		// the same tree, and admitting one of those by name would turn a share
		// of a CONTAINER into a grant on an object that merely shares its name.
		if ($name === null || UuidFormat::isCanonical(value: $name) === false) {
			return null;
		}

		return $name;
	}//end objectUuidOf()

	/**
	 * The name of the folder a share is on, or null for a file share, a share whose node has gone or an empty name.
	 *
	 * @param IShare $share The share to inspect.
	 *
	 * @return string|null The folder's name, or null.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	private static function sharedFolderName(IShare $share): string|null {
		try {
			if ($share->getNodeType() !== 'folder' || self::cachedNameNamesNoObject(share: $share) === true) {
				return null;
			}

			// `getNode()` is typed to return a Node and `getName()` a string, so
			// neither is re-checked here — both throw instead when the node has
			// gone, which the catch below is for.
			$name = $share->getNode()->getName();
		} catch (Throwable $e) {
			// A share whose node has gone is not a grant. Core will clean it up.
			return null;
		}

		if ($name === '') {
			return null;
		}

		return $name;
	}//end sharedFolderName()

	/**
	 * Whether the share's own file-cache entry already shows a folder name that is no object's.
	 *
	 * Core loads a received share together with its file-cache row, name included.
	 * A reader's ordinary shared folders ('Vergunningen', 'Projects') are the common
	 * case, and getNode() sets up the owner's file system for each of them on every
	 * object read, only for the name to be dropped as not UUID-shaped. This answers
	 * that from the row already in hand. It only ever REJECTS: a UUID-shaped name,
	 * or a share without a cached entry, still goes through getNode() and the
	 * folder-id admission exactly as before.
	 *
	 * @param IShare $share The share to inspect.
	 *
	 * @return bool True when the cached name is known and is not UUID-shaped.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	private static function cachedNameNamesNoObject(IShare $share): bool {
		try {
			$entry = $share->getNodeCacheEntry();
		} catch (Throwable $e) {
			return false;
		}

		if ($entry === null) {
			return false;
		}

		return UuidFormat::isCanonical(value: (string)$entry->getName()) === false;
	}//end cachedNameNamesNoObject()

}//end class
