<?php

/**
 * File Settings Update Refusal
 *
 * Tells a refused file settings value from a failure to store it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Exception\UnknownMaskFormException;
use OCA\OpenRegister\Exception\UnknownPatternSetException;
use OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException;
use Throwable;

/**
 * Whether a file settings update failed on a refused value rather than on storing it.
 *
 * A refusal is passed on unchanged, so the controller answers 400 naming what to correct:
 * a threshold out of range, an unknown pattern set or mask form, a part size outside the
 * bounds, or a persons register without a purpose (REQ-DKP-003).
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-3.1
 */
final class FileSettingsUpdateRefusal {

	/**
	 * The exceptions that refuse a submitted value.
	 *
	 * @var list<class-string<Throwable>>
	 */
	private const REFUSALS = [
		ConfidenceThresholdOutOfRangeException::class,
		UnknownPatternSetException::class,
		UnknownMaskFormException::class,
		UploadPartSizeOutOfRangeException::class,
		PersonRegisterPurposeMissingException::class,
	];

	/**
	 * Whether what an update threw refuses a submitted value.
	 *
	 * @param Throwable $exception What the update threw.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1-1
	 */
	public function isRefusal(Throwable $exception): bool {
		foreach (self::REFUSALS as $class) {
			if ($exception instanceof $class) {
				return true;
			}
		}

		return false;
	}//end isRefusal()
}//end class
