<?php

/**
 * A note for named groups cannot be made public.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * Refuses moving a note written for named groups across the counter: such a
 * note is internal by definition (400).
 *
 * @spec openspec/changes/a-timeline-entry-for-named-groups-only/specs/object-interactions/spec.md
 */
class NoteForNamedGroupsCannotBePublicException extends NoteWriteRefusedException {

	/**
	 * Refused as a bad request.
	 *
	 * @var integer
	 */
	public const HTTP_STATUS = 400;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	public function __construct() {
		parent::__construct(message: 'A note for named groups is internal and cannot be public');
	}//end __construct()
}//end class
