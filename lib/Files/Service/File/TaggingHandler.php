<?php

/**
 * TaggingHandler
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use Exception;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCP\IUserSession;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagAlreadyExistsException;
use OCP\SystemTag\TagCreationForbiddenException;
use OCP\SystemTag\TagNotFoundException;
use Psr\Log\LoggerInterface;

/**
 * Handles file tagging operations with Single Responsibility.
 *
 * This handler is responsible ONLY for:
 * - Attaching tags to files
 * - Retrieving tags from files
 * - Generating object tags
 * - Managing system tags
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class TaggingHandler implements TaggingHandlerInterface {
	/**
	 * File tag type identifier.
	 *
	 * @var string
	 */
	private const FILE_TAG_TYPE = 'files';

	/**
	 * Object tag type identifier for OpenRegister objects.
	 *
	 * @var string
	 */
	private const OBJECT_TAG_TYPE = 'openregister';

	/**
	 * Prefix of the internal tag that links a file to its object.
	 *
	 * @var string
	 */
	public const OBJECT_TAG_PREFIX = 'object:';

	/**
	 * Name prefixes of the tags openregister may create for a caller without a Nextcloud user.
	 *
	 * Nextcloud refuses to create a tag without a session user, so an anonymous
	 * token-authorised write (a portal upload) could not tag its file. Only
	 * these prefixes are created on such a caller's behalf, as openregister's
	 * file account: the internal object link and app-named prefixes listed
	 * here in code. Any other label is never created for an anonymous caller,
	 * so a request cannot mint arbitrary system tags.
	 *
	 * @var list<string>
	 */
	public const ANONYMOUS_CREATABLE_PREFIXES = [
		self::OBJECT_TAG_PREFIX,
		'portaliq-form-field:',
	];

	/**
	 * Colours a tag that has none.
	 *
	 * @var TagColour
	 */
	private readonly TagColour $colours;

	/**
	 * Constructor for TaggingHandler.
	 *
	 * @param ISystemTagManager $systemTagManager System tag manager.
	 * @param ISystemTagObjectMapper $systemTagMapper System tag object mapper.
	 * @param LoggerInterface $logger Logger for logging operations.
	 * @param IUserSession $userSession The caller whose tag rights Nextcloud decides.
	 * @param FileAccountInterface|null $fileAccount Openregister's file account, which creates an allow-listed tag for a caller without a user.
	 */
	public function __construct(
		private readonly ISystemTagManager $systemTagManager,
		private readonly ISystemTagObjectMapper $systemTagMapper,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
		private readonly ?FileAccountInterface $fileAccount = null,
	) {
		$this->colours = new TagColour(systemTagManager: $systemTagManager, logger: $logger);
	}//end __construct()

	/**
	 * Attach tags to a file.
	 *
	 * @param string $fileId The file ID.
	 * @param array $tags Tags to associate with the file.
	 *
	 * @return void
	 *
	 * @phpstan-param array<int, string> $tags
	 * @psalm-param   array<int, string> $tags
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function attachTagsToFile(string $fileId, array $tags = []): void {
		$oldTagIds = $this->tagIdsOf(objectId: $fileId, objectType: self::FILE_TAG_TYPE);

		$newTagIds = [];
		foreach ($tags as $tag) {
			array_push($newTagIds, ...$this->resolveTagIds(tag: $tag));
		}

		$tagsToAdd = array_diff($newTagIds, $oldTagIds);
		$tagsToRemove = array_diff($oldTagIds, $newTagIds);
		if (empty($tagsToRemove) === false) {
			$this->systemTagMapper->unassignTags(objId: $fileId, objectType: self::FILE_TAG_TYPE, tagIds: $tagsToRemove);
		}

		if (empty($tagsToAdd) === false) {
			$this->systemTagMapper->assignTags(objId: $fileId, objectType: self::FILE_TAG_TYPE, tagIds: $tagsToAdd);
		}
	}//end attachTagsToFile()

	/**
	 * The tag ids assigned to one object, or an empty list when it has none.
	 *
	 * @param string $objectId   The object (file id or object UUID).
	 * @param string $objectType The tag object type.
	 *
	 * @return array<int, string> The assigned tag ids.
	 */
	private function tagIdsOf(string $objectId, string $objectType): array {
		$tagIds = $this->systemTagMapper->getTagIdsForObjects(objIds: [$objectId], objectType: $objectType);
		if (isset($tagIds[$objectId]) === false || empty($tagIds[$objectId]) === true) {
			return [];
		}

		return $tagIds[$objectId];
	}//end tagIdsOf()

	/**
	 * The id of one requested tag, as a list of zero or one ids.
	 *
	 * A tag that cannot be looked up is logged and created once more; when that
	 * fails too it is logged and left out. A tag that is not found by its id and
	 * then cannot be created is not caught here.
	 *
	 * @param mixed $tag The requested tag: an id or a name.
	 *
	 * @return array<int, mixed> The tag id, or nothing.
	 */
	private function resolveTagIds(mixed $tag): array {
		try {
			return [$this->tagIdFor(tag: $tag)];
		} catch (TagNotFoundException) {
			return [$this->findOrCreateTag(tagName: $tag)->getId()];
		} catch (Exception $e) {
			$this->logger->error(
				message: '[TaggingHandler] Error processing tag ' . $tag . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'trace' => $e->getTrace()]
			);
			return $this->retryCreateTag(tag: $tag);
		}
	}//end resolveTagIds()

	/**
	 * The id of a requested tag: itself when it is the id of an existing tag, else the id of the tag by that name.
	 *
	 * @param mixed $tag The requested tag: an id or a name.
	 *
	 * @return mixed The tag id.
	 *
	 * @throws TagNotFoundException When a numeric tag is no known id.
	 * @throws Exception             When the tag cannot be found or created.
	 */
	private function tagIdFor(mixed $tag): mixed {
		$tagObj = false;
		if (ctype_digit($tag) === true) {
			$tagObj = $this->systemTagManager->getTagsByIds([$tag]);
		}

		if (empty($tagObj) === false) {
			return $tag;
		}

		return $this->findOrCreateTag(tagName: $tag)->getId();
	}//end tagIdFor()

	/**
	 * Create a tag once more after its lookup failed, logging and leaving it out when that fails as well.
	 *
	 * @param mixed $tag The requested tag name.
	 *
	 * @return array<int, string> The tag id, or nothing.
	 */
	private function retryCreateTag(mixed $tag): array {
		try {
			return [$this->findOrCreateTag(tagName: $tag)->getId()];
		} catch (Exception $e) {
			$this->logger->error(
				message: '[TaggingHandler] Failed to create tag ' . $tag . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end retryCreateTag()

	/**
	 * Find tag by name or create it if it doesn't exist.
	 *
	 * @param string      $tagName Tag name.
	 * @param string|null $color   A colour to give the tag when it has none, as six hex digits; null for none.
	 *
	 * @return ISystemTag The tag object.
	 *
	 * @throws Exception If tag creation fails.
	 */
	private function findOrCreateTag(string $tagName, ?string $color = null): ISystemTag {
		try {
			$tag = $this->findTagByName(tagName: $tagName) ?? $this->createNamedTag(tagName: $tagName);
		} catch (TagAlreadyExistsException $e) {
			// Tag exists, get it by searching again.
			$tag = $this->findTagByName(tagName: $tagName) ?? throw new Exception('Tag exists but could not be found: ' . $tagName);
		}

		$this->colours->applyIfUncoloured(tag: $tag, color: $color);

		return $tag;
	}//end findOrCreateTag()

	/**
	 * The tag with exactly this name, hidden when it is an internal one, or null.
	 *
	 * @param string $tagName Tag name.
	 *
	 * @return ISystemTag|null The tag, or null when no tag has this name.
	 */
	private function findTagByName(string $tagName): ?ISystemTag {
		$allTags = $this->systemTagManager->getAllTags(visibilityFilter: null, nameSearchPattern: $tagName);
		foreach ($allTags as $tag) {
			if ($tag->getName() === $tagName) {
				return $this->hideInternalTag(tag: $tag);
			}
		}

		return null;
	}//end findTagByName()

	/**
	 * Create a tag by name.
	 *
	 * The internal object link is bookkeeping: hidden from users and not
	 * assignable, so it stays out of the Files tag picker and of every user's
	 * tag list.
	 *
	 * @param string $tagName Tag name.
	 *
	 * @return ISystemTag The new tag.
	 */
	private function createNamedTag(string $tagName): ISystemTag {
		$userFacing = str_starts_with($tagName, self::OBJECT_TAG_PREFIX) === false;
		$create     = fn (): ISystemTag => $this->systemTagManager->createTag(
			tagName: $tagName,
			userVisible: $userFacing,
			userAssignable: $userFacing
		);

		if ($this->createsForAnonymous(tagName: $tagName) === false) {
			return $create();
		}

		return $this->asFileAccount(create: $create);
	}//end createNamedTag()

	/**
	 * Whether this tag is created as openregister's file account: no session user, an allow-listed prefix.
	 *
	 * @param string $tagName Tag name.
	 *
	 * @return bool True when the caller has no user and the name starts with an allow-listed prefix.
	 *
	 * @spec openspec/changes/anonymous-write-creates-allow-listed-tags/specs/file-actions/spec.md
	 */
	private function createsForAnonymous(string $tagName): bool {
		if ($this->fileAccount === null || $this->userSession->getUser() !== null) {
			return false;
		}

		foreach (self::ANONYMOUS_CREATABLE_PREFIXES as $prefix) {
			if (str_starts_with($tagName, $prefix) === true && strlen($tagName) > strlen($prefix)) {
				return true;
			}
		}

		return false;
	}//end createsForAnonymous()

	/**
	 * Create a tag as openregister's file account, then hand the request back as it was.
	 *
	 * Nextcloud's session answers no user while incognito mode is on (a public
	 * or anonymous scope), even with an active user set, so incognito is lifted
	 * for the one create call and restored afterwards, as is the empty subject.
	 *
	 * @param callable(): ISystemTag $create The create call.
	 *
	 * @return ISystemTag The new tag.
	 *
	 * @spec openspec/changes/anonymous-write-creates-allow-listed-tags/specs/file-actions/spec.md
	 */
	private function asFileAccount(callable $create): ISystemTag {
		$previousIncognito = \OC_User::isIncognitoMode();
		\OC_User::setIncognitoMode(false);
		$this->userSession->setVolatileActiveUser($this->fileAccount->getUser());

		try {
			return $create();
		} finally {
			// The caller had no user, so the subject goes back to none.
			$this->userSession->setVolatileActiveUser(null);
			\OC_User::setIncognitoMode($previousIncognito);
		}
	}//end asFileAccount()

	/**
	 * Hide an existing internal `object:<uuid>` tag from users, when it is still visible or assignable.
	 *
	 * 🔴 CREATION IS NOT THE ONLY WAY AN OBJECT TAG EXISTS. A tag created before
	 * the hidden/not-assignable default, or first created by a user in the Files
	 * tag UI under the same name, keeps `userVisible` and `userAssignable` true,
	 * so the "out of every user's tag list" outcome held for new installs only.
	 * Every attach goes through here, so the tag is repaired the next time it is
	 * touched. A tag that is never attached again is not reached; hiding those
	 * needs an upgrade step. Best effort: a refused update is logged and the tag
	 * is still used, because losing the file link is worse than a visible tag.
	 *
	 * @param ISystemTag $tag The tag that was found.
	 *
	 * @return ISystemTag The same tag.
	 */
	private function hideInternalTag(ISystemTag $tag): ISystemTag {
		if ($this->isExposedInternalTag(tag: $tag) === true) {
			$this->hideTag(tag: $tag);
		}

		return $tag;
	}//end hideInternalTag()

	/**
	 * Whether a tag is an internal object tag that users can still see or assign.
	 *
	 * @param ISystemTag $tag The tag.
	 *
	 * @return bool True when it should be hidden.
	 */
	private function isExposedInternalTag(ISystemTag $tag): bool {
		if (str_starts_with($tag->getName(), self::OBJECT_TAG_PREFIX) === false) {
			return false;
		}

		return $tag->isUserVisible() === true || $tag->isUserAssignable() === true;
	}//end isExposedInternalTag()

	/**
	 * Make a tag invisible and not assignable, logging a refusal instead of failing.
	 *
	 * @param ISystemTag $tag The tag.
	 *
	 * @return void
	 */
	private function hideTag(ISystemTag $tag): void {
		try {
			$this->systemTagManager->updateTag(
				tagId: $tag->getId(),
				newName: $tag->getName(),
				userVisible: false,
				userAssignable: false,
				color: $tag->getColor()
			);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[TaggingHandler] Could not hide the internal tag ' . $tag->getName() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end hideTag()

	/**
	 * Get tags for a file.
	 *
	 * @param string $fileId The file ID.
	 *
	 * @return string[]
	 *
	 * @phpstan-return array<int, string>
	 *
	 * @psalm-return list<string>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getFileTags(string $fileId): array {
		try {
			return $this->tagNamesOf(objectId: $fileId, objectType: self::FILE_TAG_TYPE);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[TaggingHandler] Error getting tags for file ' . $fileId . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end getFileTags()

	/**
	 * The names of the tags assigned to one object.
	 *
	 * @param string $objectId   The object (file id or object UUID).
	 * @param string $objectType The tag object type.
	 *
	 * @return array<int, string> The tag names.
	 */
	private function tagNamesOf(string $objectId, string $objectType): array {
		$tagIds = $this->tagIdsOf(objectId: $objectId, objectType: $objectType);
		if ($tagIds === []) {
			return [];
		}

		return $this->namesOf(tags: $this->systemTagManager->getTagsByIds($tagIds));
	}//end tagNamesOf()

	/**
	 * The names of a list of tags.
	 *
	 * @param iterable<ISystemTag> $tags The tags.
	 *
	 * @return array<int, string> Their names, in order.
	 */
	private function namesOf(iterable $tags): array {
		$tagNames = [];
		foreach ($tags as $tag) {
			$tagNames[] = $tag->getName();
		}

		return $tagNames;
	}//end namesOf()

	/**
	 * Generate the tag of an object.
	 *
	 * @param string $objectIdentifier The object's UUID, or its id when it has no UUID.
	 *
	 * @return string The object tag (e.g., 'object:uuid').
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function generateObjectTag(string $objectIdentifier): string {
		return self::OBJECT_TAG_PREFIX . $objectIdentifier;
	}//end generateObjectTag()

	/**
	 * Get tags for an OpenRegister object.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return string[] Tag names attached to this object.
	 *
	 * @phpstan-return array<int, string>
	 * @psalm-return   list<string>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getObjectTags(string $objectUuid): array {
		try {
			$tagNames = $this->tagNamesOf(objectId: $objectUuid, objectType: self::OBJECT_TAG_TYPE);
			sort($tagNames);
			return $tagNames;
		} catch (Exception $e) {
			$this->logger->error(
				message: '[TaggingHandler] Error getting tags for object ' . $objectUuid . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end getObjectTags()

	/**
	 * Add a tag to an OpenRegister object.
	 *
	 * @param string      $objectUuid The object UUID.
	 * @param string      $tagName    The tag name to add.
	 * @param string|null $color      A colour for the tag when it has none, as six hex digits.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function addObjectTag(string $objectUuid, string $tagName, ?string $color = null): void {
		try {
			$tag = $this->findOrCreateTag(tagName: $tagName, color: $color);
		} catch (TagCreationForbiddenException $e) {
			throw new NotAuthorizedException(message: 'You may not create the tag \'' . $tagName . '\'.');
		}

		$this->assertMayAssign(tag: $tag);
		$this->systemTagMapper->assignTags(
			objId: $objectUuid,
			objectType: self::OBJECT_TAG_TYPE,
			tagIds: [$tag->getId()]
		);
	}//end addObjectTag()

	/**
	 * Remove a tag from an OpenRegister object.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $tagName The tag name to remove.
	 *
	 * @return void
	 *
	 * @throws Exception If the tag is not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function removeObjectTag(string $objectUuid, string $tagName): void {
		$allTags = $this->systemTagManager->getAllTags(visibilityFilter: null, nameSearchPattern: $tagName);
		foreach ($allTags as $tag) {
			if ($tag->getName() === $tagName) {
				$this->assertMayAssign(tag: $tag);
				$this->systemTagMapper->unassignTags(
					objId: $objectUuid,
					objectType: self::OBJECT_TAG_TYPE,
					tagIds: [$tag->getId()]
				);
				return;
			}
		}

		throw new Exception('Tag not found: ' . $tagName);
	}//end removeObjectTag()

	/**
	 * Whether an object carries a tag of this name.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $tagName    The tag name.
	 *
	 * @return bool True when the tag is on the object.
	 *
	 * @spec openspec/changes/flow-tag-object-step/specs/flow-engine/spec.md
	 */
	public function hasObjectTag(string $objectUuid, string $tagName): bool {
		return in_array($tagName, $this->tagNamesOf(objectId: $objectUuid, objectType: self::OBJECT_TAG_TYPE), true);
	}//end hasObjectTag()

	/**
	 * Refuse a tag the signed-in caller may not assign or remove.
	 *
	 * Tags are looked up with no visibility filter and assigned through the
	 * object mapper, which does not ask Nextcloud's rule for restricted and
	 * invisible tags. This asks it, so an admin-only tag cannot be put on or
	 * taken off an object by anyone else (openregister#4096). A call without
	 * a session (a background job or occ) is not a user Nextcloud can refuse.
	 *
	 * @param ISystemTag $tag The tag.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When Nextcloud does not let the caller assign it.
	 *
	 * @spec openspec/changes/flow-tag-object-step/proposal.md
	 */
	private function assertMayAssign(ISystemTag $tag): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		if ($this->systemTagManager->canUserAssignTag($tag, $user) === false) {
			throw new NotAuthorizedException(message: 'You may not assign or remove the tag \'' . $tag->getName() . '\'.');
		}
	}//end assertMayAssign()

	/**
	 * Get all system tags.
	 *
	 * @return string[] Tag names.
	 *
	 * @phpstan-return array<int, string>
	 *
	 * @psalm-return list<string>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getAllTags(): array {
		try {
			return $this->namesOf(tags: $this->systemTagManager->getAllTags(visibilityFilter: null));
		} catch (Exception $e) {
			$this->logger->error(
				message: '[TaggingHandler] Error getting all tags: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end getAllTags()
}//end class
