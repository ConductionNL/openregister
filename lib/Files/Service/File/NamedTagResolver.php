<?php

/**
 * NamedTagResolver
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
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagAlreadyExistsException;
use OCP\SystemTag\TagNotFoundException;
use Psr\Log\LoggerInterface;

/**
 * Finds a tag by its exact name, or creates it.
 *
 * A found internal `object:` tag is hidden from users when it is not yet; a
 * new one is created hidden. Either way the tag gets the requested colour
 * when it has none.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class NamedTagResolver {
	/**
	 * Colours a tag that has none.
	 *
	 * @var TagColour
	 */
	private readonly TagColour $colours;

	/**
	 * Hides an internal object tag that users can still see or assign.
	 *
	 * @var InternalTagHider
	 */
	private readonly InternalTagHider $internalTags;

	/**
	 * Constructor.
	 *
	 * @param ISystemTagManager $systemTagManager Looks the tag up.
	 * @param LoggerInterface   $logger           Logs a refused colour or hide.
	 * @param TagCaller         $caller           Creates the tag.
	 */
	public function __construct(
		private readonly ISystemTagManager $systemTagManager,
		LoggerInterface $logger,
		private readonly TagCaller $caller,
	) {
		$this->colours = new TagColour(systemTagManager: $systemTagManager, logger: $logger);
		$this->internalTags = new InternalTagHider(systemTagManager: $systemTagManager, logger: $logger);
	}//end __construct()

	/**
	 * Find tag by name or create it if it doesn't exist.
	 *
	 * @param string      $tagName Tag name.
	 * @param string|null $color   A colour to give the tag when it has none, as six hex digits; null for none.
	 *
	 * @return ISystemTag The tag object.
	 *
	 * @throws Exception If tag creation fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function findOrCreate(string $tagName, ?string $color = null): ISystemTag {
		try {
			$tag = $this->findTagByName(tagName: $tagName) ?? $this->createNamedTag(tagName: $tagName);
		} catch (TagAlreadyExistsException $e) {
			// Tag exists, get it by searching again.
			$tag = $this->findTagByName(tagName: $tagName) ?? throw new Exception('Tag exists but could not be found: ' . $tagName);
		}

		$this->colours->applyIfUncoloured(tag: $tag, color: $color);

		return $tag;
	}//end findOrCreate()

	/**
	 * The tag with exactly this name, hidden when it is an internal one, or null.
	 *
	 * @param string $tagName Tag name.
	 *
	 * @return ISystemTag|null The tag, or null when no tag has this name.
	 */
	private function findTagByName(string $tagName): ?ISystemTag {
		// Exact lookups on Nextcloud's name-and-flags key, one per flag pair, instead of a
		// substring search over every tag: there is one object tag per object, so that search
		// grew with the register (openregister#21438).
		$internal = str_starts_with($tagName, TaggingHandler::OBJECT_TAG_PREFIX);
		foreach (self::flagPairs(internal: $internal) as [$userVisible, $userAssignable]) {
			try {
				$tag = $this->systemTagManager->getTag(tagName: $tagName, userVisible: $userVisible, userAssignable: $userAssignable);
			} catch (TagNotFoundException) {
				continue;
			}

			if ($tag->getName() === $tagName) {
				return $this->internalTags->hideIfExposed(tag: $tag);
			}
		}

		return null;
	}//end findTagByName()

	/**
	 * Every visible and assignable flag pair, the pair a new tag of this kind gets first.
	 *
	 * @param bool $internal Whether the tag is an internal object tag (created hidden).
	 *
	 * @return array<int, array{0: bool, 1: bool}> The pairs to look the tag up under, in order.
	 */
	private static function flagPairs(bool $internal): array {
		if ($internal === true) {
			return [[false, false], [true, true], [true, false], [false, true]];
		}

		return [[true, true], [false, false], [true, false], [false, true]];
	}//end flagPairs()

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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function createNamedTag(string $tagName): ISystemTag {
		$userFacing = str_starts_with($tagName, TaggingHandler::OBJECT_TAG_PREFIX) === false;

		return $this->caller->createTag(tagName: $tagName, userFacing: $userFacing);
	}//end createNamedTag()
}//end class
