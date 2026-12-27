<?php

/**
 * RedactedCopyCustody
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Schedules the custody of a redacted copy's unredacted original once the copy is published.
 *
 * Split out of FilePublishingHandler, which calls it after the share exists.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */
final class RedactedCopyCustody {

	/**
	 * Constructor.
	 *
	 * @param IServerContainer $container Container, for the custody service resolved at the act.
	 * @param LoggerInterface  $logger    Logger for a scheduling failure.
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
	public function scheduleOnPublication(File $fileNode, ObjectEntity $object): void {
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
	}//end scheduleOnPublication()
}//end class
