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
	public function handle(Event $event): void {
		if (($event instanceof NodeWrittenEvent) === false) {
			return;
		}

		$node   = $event->getNode();
		$writer = $this->userSession->getUser();
		if (($node instanceof File) === false || $writer === null || $writer->getUID() === self::ACCOUNT) {
			return;
		}

		if (str_starts_with($node->getPath(), '/' . self::ACCOUNT . '/files/') === false) {
			return;
		}

		$account = $this->userManager->get(self::ACCOUNT);
		$manager = $this->versionManager();
		if ($account === null || $manager === null) {
			return;
		}

		try {
			$this->userSession->setVolatileActiveUser($account);
			$manager->setMetadataValue($node, $manager->getRevision($node), self::AUTHOR, $writer->getUID());
		} catch (\Throwable $e) {
			$this->logger->info(
				message: '[ObjectFileVersionAuthorListener] Could not record the author of a version: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $node->getId()]
			);
		} finally {
			$this->userSession->setVolatileActiveUser($writer);
		}
	}//end handle()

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

		if (is_object($manager) === false
			|| method_exists($manager, 'setMetadataValue') === false
			|| method_exists($manager, 'getRevision') === false
		) {
			return null;
		}

		return $manager;
	}//end versionManager()
}//end class
