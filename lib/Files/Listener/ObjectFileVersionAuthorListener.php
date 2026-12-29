<?php

/**
 * ObjectFileVersionAuthorListener
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Listener
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Listener;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\Files\Node;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Records the person who wrote an object's file as the author of the new version.
 *
 * An object's file lives in the openregister account's home and the person
 * writing it (an Office save, an upload) has no mount of it. files_versions
 * records a version's author only for a writer who can update the file
 * through their own mount, so it records nobody for these writes. This
 * listener runs after files_versions has stored the version and records the
 * writer as the author, acting as the openregister account, which owns the file.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
 *
 * @template-implements IEventListener<NodeWrittenEvent>
 */
final class ObjectFileVersionAuthorListener implements IEventListener {

	/**
	 * The files_versions manager, by its container id.
	 */
	private const VERSION_MANAGER = 'OCA\Files_Versions\Versions\IVersionManager';

	/**
	 * The account that owns every object's file (DocumentStore::ACCOUNT).
	 */
	private const ACCOUNT = 'openregister';

	/**
	 * The metadata key files_versions reads a version's author from.
	 */
	private const AUTHOR = 'author';

	/**
	 * Constructor.
	 *
	 * @param IUserSession       $userSession The session that holds the writer.
	 * @param IUserManager       $userManager Finds the openregister account.
	 * @param ContainerInterface $container   Resolves the versions manager lazily.
	 * @param LoggerInterface    $logger      Logs a version that could not be stamped.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IUserManager $userManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the writer on the version of an object's file that was just written.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof NodeWrittenEvent) === false) {
			return;
		}

		$node   = $event->getNode();
		$writer = $this->userSession->getUser();
		if ($this->isObjectFileWrittenByUser(node: $node, writer: $writer) === false) {
			return;
		}

		$this->stampAuthor(node: $node, writer: $writer);
	}//end handle()

	/**
	 * Whether a written node is an object's file, written by a user other than the object account.
	 *
	 * @param Node       $node   The written node.
	 * @param IUser|null $writer The user who wrote it.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true File $node
	 * @psalm-assert-if-true IUser $writer
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
	 */
	private function isObjectFileWrittenByUser(Node $node, ?IUser $writer): bool {
		if (($node instanceof File) === false || $writer === null || $writer->getUID() === self::ACCOUNT) {
			return false;
		}

		return str_starts_with($node->getPath(), '/' . self::ACCOUNT . '/files/');
	}//end isObjectFileWrittenByUser()

	/**
	 * Record the writer as the author of the file's current version, acting as the object account.
	 *
	 * @param File  $node   The object's file.
	 * @param IUser $writer The user who wrote it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
	 */
	private function stampAuthor(File $node, IUser $writer): void {
		$account = $this->userManager->get(self::ACCOUNT);
		$manager = $this->versionManager();
		if ($account === null || $manager === null) {
			return;
		}

		try {
			$this->userSession->setVolatileActiveUser($account);
			$manager->setMetadataValue($node, $manager->getRevision($node), self::AUTHOR, $writer->getUID());
		} catch (\Throwable $e) {
			$this->logUnstamped(node: $node, error: $e);
		} finally {
			$this->userSession->setVolatileActiveUser($writer);
		}
	}//end stampAuthor()

	/**
	 * Note that the author of a version could not be recorded; the write itself stands.
	 *
	 * @param File       $node  The object's file.
	 * @param \Throwable $error Why the metadata could not be stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-nextcloud-office-opens-an-objects-document-by-the-object-rule-req-ofoa-006
	 */
	private function logUnstamped(File $node, \Throwable $error): void {
		$this->logger->info(
			message: '[ObjectFileVersionAuthorListener] Could not record the author of a version: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $node->getId()]
		);
	}//end logUnstamped()

	/**
	 * The files_versions manager when it can store version metadata, else null.
	 *
	 * @return object|null
	 */
	private function versionManager(): ?object {
		if (interface_exists(self::VERSION_MANAGER) === false) {
			return null;
		}

		try {
			$manager = $this->container->get(self::VERSION_MANAGER);
		} catch (\Throwable $e) {
			return null;
		}

		if (self::canStoreMetadata(manager: $manager) === false) {
			return null;
		}

		return $manager;
	}//end versionManager()

	/**
	 * Whether a resolved version manager can read revisions and store metadata on them.
	 *
	 * @param mixed $manager The resolved service.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true object $manager
	 */
	private static function canStoreMetadata(mixed $manager): bool {
		return is_object($manager) === true
			&& method_exists($manager, 'setMetadataValue') === true
			&& method_exists($manager, 'getRevision') === true;
	}//end canStoreMetadata()
}//end class
