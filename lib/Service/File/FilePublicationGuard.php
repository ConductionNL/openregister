<?php

/**
 * FilePublicationGuard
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

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * Finds the file a publish or unpublish acts on, and holds the checks around publishing it.
 *
 * Before a file becomes public it refuses the act when a party indicator, a
 * read restriction or a redaction verdict forbids it. The checks are
 * resolved from the container at the act, for the reason given on
 * partyIndicatorGuard(). Split out of FilePublishingHandler, which keeps the
 * publish and unpublish flow.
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
final class FilePublicationGuard {

	/**
	 * Constructor.
	 *
	 * @param IServerContainer                 $container   Container, for the checks resolved at the act.
	 * @param LoggerInterface                  $logger      Logger.
	 * @param FileHandlerSupportInterface|null $fileService The file service the files are looked up through.
	 */
	public function __construct(
		private readonly IServerContainer $container,
		private readonly LoggerInterface $logger,
		private readonly ?FileHandlerSupportInterface $fileService,
	) {
	}//end __construct()
	/**
	 * The publication refusal (the party indicators), resolved at the act rather than injected.
	 *
	 * Deliberately NOT wrapped in a try/catch that degrades to "no guard". A
	 * control that cannot run must stop the act, not wave it through: an
	 * indicator whose effect is refuse publication exists precisely for the
	 * case where publishing is the harm.
	 *
	 * @return PublicationRefusalInterface The refusal.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	private function partyIndicatorGuard(): PublicationRefusalInterface {
		return $this->container->get(PublicationRefusalInterface::class);
	}//end partyIndicatorGuard()

	/**
	 * Find the file to publish and refuse it when a party indicator, a restriction or the redaction verdict forbids publication.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param string|int   $file   The file ID or path.
	 *
	 * @return File The file node that may be published.
	 *
	 * @throws Exception When the file is not found or may not be published.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function publishableFileNode(ObjectEntity $object, string|int $file): File {
		// AN INDICATOR ON A PARTY IS EVALUATED WHERE THE ACT HAPPENS.
		//
		// Making a file on an object publicly readable IS the publication a
		// protected address refuses. Checking it in the component that draws
		// the chip would leave the refusal to whoever remembered to read a
		// banner; checking it here means the share is never created. The
		// guard is resolved lazily because FileService already sits in this
		// handler's graph through a setter for exactly the same reason: a
		// constructor dependency on the party model would close that cycle.
		$this->partyIndicatorGuard()->assertPublicationAllowed(
			objectUuid: (string)($object->getUuid() ?? '')
		);

		$this->debug(message: "[FilePublishingHandler] publishFile: Original file parameter received: '$file'");
		$fileNode = $this->find(object: $object, file: $file, operation: 'publishFile');
		$this->debug(message: '[FilePublishingHandler] publishFile: Creating share link for file: ' . $fileNode->getPath());

		$this->assertNotRestricted(fileNode: $fileNode);
		$this->assertRedactionVerdictPermits(fileNode: $fileNode);

		return $fileNode;
	}//end publishableFileNode()

	/**
	 * Refuse to publish a restricted file: a public link is served without
	 * asking the restriction.
	 *
	 * @param File $fileNode The file.
	 *
	 * @return void
	 *
	 * @throws Exception When the file is restricted.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function assertNotRestricted(File $fileNode): void {
		if ($this->container->get(FileReadRestrictionInterface::class)->isRestricted(fileId: (int)$fileNode->getId()) === true) {
			throw new Exception('A restricted file cannot be published');
		}
	}//end assertNotRestricted()

	/**
	 * Refuse to publish an anonymised copy whose irreversibility verdict is not clean.
	 *
	 * Resolved only for an `_anonymized` copy, so publishing any other file
	 * does not touch the verdict store.
	 *
	 * @param File $fileNode The file.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\RedactionNotPublishableException When the copy is leaking or unverifiable.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.4
	 */
	private function assertRedactionVerdictPermits(File $fileNode): void {
		if (str_contains((string)$fileNode->getName(), '_anonymized') === false) {
			return;
		}

		/*
		 * @var RedactionVerdictStore $verdicts
		 */
		$verdicts = $this->container->get(RedactionVerdictStore::class);
		$verdicts->assertMayBePublished(file: $fileNode);
	}//end assertRedactionVerdictPermits()

	/**
	 * Log a debug line of this handler.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function debug(string $message): void {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end debug()

	/**
	 * Find a file in an object's folder, the log lines naming one operation of the handler.
	 *
	 * The finder is built per call: the file service arrives through a setter, after construction.
	 *
	 * @param ObjectEntity $object    The object the file belongs to.
	 * @param string|int   $file      The file ID or path.
	 * @param string       $operation The operation, named in every log line.
	 *
	 * @return File The file node.
	 *
	 * @throws Exception When the file is not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function find(ObjectEntity $object, string|int $file, string $operation): File {
		$finder = new ObjectFileFinder(logger: $this->logger, fileService: $this->fileService);
		$finder->prefix = "[FilePublishingHandler] {$operation}:";
		return $finder->find(object: $object, file: $file);
	}//end find()
}//end class
