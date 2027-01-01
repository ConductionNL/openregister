<?php

/**
 * OpenRegister object export services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The services of the object export API.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
 */
final class ObjectExportServices {

	/**
	 * Resolves the caller; none means the public path.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Writes the rows in each format.
	 *
	 * @var ObjectExporterInterface
	 */
	public readonly ObjectExporterInterface $exportService;

	/**
	 * Resolves the right service, the recorders and the public export.
	 *
	 * @var ContainerInterface
	 */
	public readonly ContainerInterface $container;

	/**
	 * Logs an unresolvable collaborator.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Bundle the services.
	 *
	 * @param ObjectExportCaller  $export The caller and the exporter.
	 * @param ObjectExportLookups $lookup The container and its logger.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
	 */
	public function __construct(ObjectExportCaller $export, ObjectExportLookups $lookup) {
		$this->userSession   = $export->userSession;
		$this->exportService = $export->exportService;
		$this->container     = $lookup->container;
		$this->logger        = $lookup->logger;
	}//end __construct()
}//end class
