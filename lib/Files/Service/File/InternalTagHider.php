<?php

/**
 * InternalTagHider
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
use Psr\Log\LoggerInterface;

/**
 * Hides an existing internal `object:<uuid>` tag from users.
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
 * @spec openspec/specs/file-actions/spec.md
 */
final class InternalTagHider {
	/**
	 * Constructor.
	 *
	 * @param ISystemTagManager $systemTagManager Updates the tag.
	 * @param LoggerInterface   $logger           Logs a refused update.
	 */
	public function __construct(
		private readonly ISystemTagManager $systemTagManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Hide the tag when it is an internal object tag that users can still see or assign.
	 *
	 * @param ISystemTag $tag The tag that was found.
	 *
	 * @return ISystemTag The same tag.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function hideIfExposed(ISystemTag $tag): ISystemTag {
		if ($this->isExposedInternalTag(tag: $tag) === true) {
			$this->hideTag(tag: $tag);
		}

		return $tag;
	}//end hideIfExposed()

	/**
	 * Whether a tag is an internal object tag that users can still see or assign.
	 *
	 * @param ISystemTag $tag The tag.
	 *
	 * @return bool True when it should be hidden.
	 */
	private function isExposedInternalTag(ISystemTag $tag): bool {
		if (str_starts_with($tag->getName(), TaggingHandler::OBJECT_TAG_PREFIX) === false) {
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
			$this->warnNotHidden(tag: $tag, error: $e);
		}
	}//end hideTag()

	/**
	 * Log that an exposed internal tag could not be hidden; the caller goes on with the tag as it is.
	 *
	 * @param ISystemTag $tag   The tag that stays exposed.
	 * @param Exception  $error Why the tag manager refused.
	 *
	 * @return void
	 */
	private function warnNotHidden(ISystemTag $tag, Exception $error): void {
		$this->logger->warning(
			message: '[TaggingHandler] Could not hide the internal tag ' . $tag->getName() . ': ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnNotHidden()
}//end class
