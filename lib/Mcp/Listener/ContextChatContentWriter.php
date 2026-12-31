<?php

/**
 * Writes OpenRegister objects into Context Chat's knowledge base.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use DateTime;
use OCA\OpenRegister\ContextChat\ContentProviderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\ContextChat\ContentItem;
use OCP\ContextChat\IContentManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Submits an object as a Context Chat content item, or removes it.
 *
 * `OCP\ContextChat` exists only from Nextcloud 32, so the content manager is
 * resolved lazily from the container and nothing here names a ContextChat
 * class outside a method body: building this class is safe on older servers,
 * and every call is a no-op where Context Chat is missing.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatContentWriter {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the content manager on first use.
	 * @param LoggerInterface    $logger    Logs an unavailable Context Chat.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build and submit a `ContentItem` for an object.
	 *
	 * @param ContextChatCandidate $candidate The object to submit and its schema.
	 * @param string[]             $audience  Non-empty list of user ids granted access.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	public function submit(ContextChatCandidate $candidate, array $audience): void {
		if (self::hasUuid(object: $candidate->object) === false) {
			return;
		}

		// Resolve BEFORE touching ContentItem or ContentProvider below: both
		// are unloadable on NC < 32 (ContentItem is OCP\ContextChat\*, and
		// reading ContentProviderInterface::PROVIDER_ID loads a class whose header
		// implements the missing IContentProvider).
		$contentManager = $this->contentManager();
		if ($contentManager === null) {
			return;
		}

		$contentManager->submitContent(
			ContentProviderInterface::APP_ID,
			[$this->buildContentItem(candidate: $candidate, audience: $audience)]
		);
	}//end submit()

	/**
	 * Issue a content-removal call for an object.
	 *
	 * @param ObjectEntity $object The object to remove.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	public function remove(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		if ($uuid === '') {
			return;
		}

		// Same reason as submit(): ContentProvider's constants are
		// read below, and loading that class is fatal on NC < 32.
		$contentManager = $this->contentManager();
		if ($contentManager === null) {
			return;
		}

		$contentManager->deleteContent(
			ContentProviderInterface::APP_ID,
			ContentProviderInterface::PROVIDER_ID,
			[$uuid]
		);
	}//end remove()

	/**
	 * Whether the object has a uuid to submit it under.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	private static function hasUuid(ObjectEntity $object): bool {
		return (string)$object->getUuid() !== '';
	}//end hasUuid()

	/**
	 * Resolve core's Context Chat content manager, or null when unavailable.
	 *
	 * Returns null on Nextcloud below 32, where `OCP\ContextChat` does not
	 * exist. Callers skip submission in that case — the alternative is a fatal
	 * on an object write, which is not a trade this feature gets to make.
	 *
	 * `interface_exists()` asks the autoloader and answers false rather than
	 * dying; the interface name is a plain string here so nothing is resolved
	 * at compile time.
	 *
	 * @return IContentManager|null The content manager, or null when Context Chat is unavailable.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	private function contentManager(): ?IContentManager {
		if (interface_exists('OCP\\ContextChat\\IContentManager') === false) {
			return null;
		}

		try {
			return $this->container->get(IContentManager::class);
		} catch (Throwable $e) {
			$this->logger->debug(
				'[ContextChatSubmissionListener] Context Chat unavailable: ' . $e->getMessage()
			);
			return null;
		}
	}//end contentManager()

	/**
	 * Build the `ContentItem` of an object for the given audience.
	 *
	 * The object's uuid is the item id; the caller has checked it is set.
	 *
	 * @param ContextChatCandidate $candidate The object to submit and its schema.
	 * @param string[]             $audience  Non-empty list of user ids granted access.
	 *
	 * @return ContentItem The item to submit.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	private function buildContentItem(ContextChatCandidate $candidate, array $audience): ContentItem {
		$object = $candidate->object;

		return new ContentItem(
			itemId: (string)$object->getUuid(),
			providerId: ContentProviderInterface::PROVIDER_ID,
			title: $candidate->title(),
			content: $candidate->content(),
			documentType: 'text/plain',
			lastModified: ($object->getUpdated() ?? $object->getCreated() ?? new DateTime()),
			users: $audience
		);
	}//end buildContentItem()
}//end class
