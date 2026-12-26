<?php

/**
 * The checks a file must pass before it is published, and the custody of a redacted copy's original.
 *
 * Split out of FilePublishingHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publication guards over the container-resolved collaborators.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class PublicationGuards {

	/**
	 * Constructor.
	 *
	 * @param IServerContainer $container The container the late-bound services come from.
	 * @param LoggerInterface  $logger    Logger for a failed custody scheduling.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly IServerContainer $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Schedule the deletion of a published redacted copy's original, when
	 * `anonymisation.originalRetention` holds a duration (REQ-RRS-005).
	 *
	 * Runs after the share exists. A failure is logged and the publication
	 * stands: an unscheduled original is kept, which deletes nothing.
	 *
	 * @param File         $fileNode The published file.
	 * @param ObjectEntity $object   The object it belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public function scheduleOriginalCustody(File $fileNode, ObjectEntity $object): void {
		if (AnonymisedCopyName::isCopy(name: (string)$fileNode->getName()) === false) {
			return;
		}

		try {
			/*
			 * @var OriginalCustodyService $custody
			 */
			$custody = $this->container->get(OriginalCustodyService::class);
			$custody->scheduleOnPublication(copy: $fileNode, objectUuid: (string)($object->getUuid() ?? ''));
		} catch (Throwable $error) {
			$this->logger->error(
				message: '[FilePublishingHandler] Scheduling the original of a published redacted copy failed; the original is kept',
				context: ['fileId' => (int)$fileNode->getId(), 'error' => $error->getMessage()]
			);
		}
	}//end scheduleOriginalCustody()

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
	public function assertNotRestricted(File $fileNode): void {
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
	public function assertRedactionVerdictPermits(File $fileNode): void {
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
	 * The publication refusal (the party indicators), resolved at the act rather than injected.
	 *
	 * Deliberately NOT wrapped in a try/catch that degrades to "no guard". A
	 * control that cannot run must stop the act, not wave it through: an
	 * indicator whose effect is refuse publication exists precisely for the
	 * case where publishing is the harm.
	 *
	 * @param string $objectUuid The object whose file is about to be published.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function assertPublicationAllowed(string $objectUuid): void {
		$this->container->get(PublicationRefusalInterface::class)->assertPublicationAllowed(objectUuid: $objectUuid);
	}//end assertPublicationAllowed()
}//end class
