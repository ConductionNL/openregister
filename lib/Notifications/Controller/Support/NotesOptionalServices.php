<?php

/**
 * OpenRegister notes controller optional services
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\TablePdfRendererInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;

/**
 * The notes API's optional services: the PDF journal renderer and the reader's audience.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final readonly class NotesOptionalServices {
	/**
	 * Bundle the optional services.
	 *
	 * @param TablePdfRendererInterface|null $export   Renders the PDF journal sheet; null where no PDF is served
	 * @param TimelineAudience|null          $audience The reader's groups and whether the reader is an administrator;
	 *                                                 without it no note can name groups or be linked to its source.
	 */
	public function __construct(
		public ?TablePdfRendererInterface $export = null,
		public ?TimelineAudience $audience = null,
	) {
	}//end __construct()
}//end class
