<?php

/**
 * FilePublishingBasics
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * The four collaborators file publishing always needs together: the object
 * finder, the file mapper, the logger and the container. FilePublishingHandler
 * and FilePublishingParts both take them as one value.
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
final class FilePublishingBasics {

	/**
	 * Constructor.
	 *
	 * @param MagicObjectFinderInterface $objectEntityMapper Object finder, for fetching objects and the ZIP builder.
	 * @param FileMapperInterface        $fileMapper         File mapper for the window and the share rows.
	 * @param LoggerInterface            $logger             Logger.
	 * @param IServerContainer           $container          Container, for the checks resolved at the act.
	 */
	public function __construct(
		public readonly MagicObjectFinderInterface $objectEntityMapper,
		public readonly FileMapperInterface $fileMapper,
		public readonly LoggerInterface $logger,
		public readonly IServerContainer $container,
	) {
	}//end __construct()
}//end class
