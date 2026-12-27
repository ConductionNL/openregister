<?php

/**
 * FilePublishingParts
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

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * Builds the collaborators FilePublishingHandler hands its work to.
 *
 * They are built per call rather than injected because the file service
 * reaches the handler through a setter (it breaks a constructor cycle), so it
 * is only known once the handler is in use.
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
final class FilePublishingParts {

	/**
	 * Constructor.
	 *
	 * @param MagicObjectFinderInterface       $objectEntityMapper Object finder, for the ZIP builder.
	 * @param FileMapperInterface              $fileMapper         File mapper for the window and the share rows.
	 * @param LoggerInterface                  $logger             Logger.
	 * @param IServerContainer                 $container          Container, for the checks resolved at the act.
	 * @param FileHandlerSupportInterface|null $fileService        The file service, once set on the handler.
	 */
	public function __construct(
		private readonly MagicObjectFinderInterface $objectEntityMapper,
		private readonly FileMapperInterface $fileMapper,
		private readonly LoggerInterface $logger,
		private readonly IServerContainer $container,
		private readonly ?FileHandlerSupportInterface $fileService,
	) {
	}//end __construct()

	/**
	 * The lookup of the file to act on, and the checks before publishing it.
	 *
	 * @return FilePublicationGuard The guard.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function guard(): FilePublicationGuard {
		return new FilePublicationGuard(container: $this->container, logger: $this->logger, fileService: $this->fileService);
	}//end guard()

	/**
	 * The public share of a file and its publication window.
	 *
	 * @return FilePublicShares The shares.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function shares(): FilePublicShares {
		return new FilePublicShares(fileMapper: $this->fileMapper, logger: $this->logger, fileService: $this->fileService);
	}//end shares()

	/**
	 * The custody of a published redacted copy's original.
	 *
	 * @return RedactedCopyCustody The custody scheduler.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function custody(): RedactedCopyCustody {
		return new RedactedCopyCustody(container: $this->container, logger: $this->logger);
	}//end custody()

	/**
	 * The builder of an object's file ZIP.
	 *
	 * @return ObjectFilesZip The ZIP builder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function zip(): ObjectFilesZip {
		return new ObjectFilesZip(
			objectEntityMapper: $this->objectEntityMapper,
			container: $this->container,
			logger: $this->logger,
			fileService: $this->fileService
		);
	}//end zip()
}//end class
