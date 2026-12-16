<?php

/**
 * OpenRegister destruction list writer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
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

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;

/**
 * The object reads and the save path a new destruction list goes through.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class DestructionListWriter {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ObjectReaderInterface $objectReader Loads the named objects.
	 * @param ObjectWriterInterface $objectWriter Stores the list as the sweep does.
	 */
	public function __construct(
		public readonly ObjectReaderInterface $objectReader,
		public readonly ObjectWriterInterface $objectWriter,
	) {
	}//end __construct()
}//end class
