<?php

/**
 * OpenRegister FileActionRefusedException
 *
 * A file action (rename, lock, unlock, version restore) that the file handlers
 * refuse, carrying the HTTP status the controller answers with. The controller
 * maps by type, so rewording or translating the message never changes the status.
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
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;
use Throwable;

/**
 * A refused file action, carrying the HTTP status to answer with.
 *
 * It extends Exception, so every existing `catch (Exception)` still catches it.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class FileActionRefusedException extends Exception {

	/**
	 * The request names something invalid (an empty or malformed name or version id).
	 *
	 * @var integer
	 */
	public const INVALID = 400;

	/**
	 * The caller may not do this (unlock another user's lock, force without admin rights).
	 *
	 * @var integer
	 */
	public const FORBIDDEN = 403;

	/**
	 * The file or version does not exist.
	 *
	 * @var integer
	 */
	public const NOT_FOUND = 404;

	/**
	 * The new name is taken.
	 *
	 * @var integer
	 */
	public const CONFLICT = 409;

	/**
	 * Another user holds the file's lock.
	 *
	 * @var integer
	 */
	public const LOCKED = 423;

	/**
	 * Constructor.
	 *
	 * @param string         $message    The error text the answer carries.
	 * @param int            $httpStatus One of the constants above.
	 * @param Throwable|null $previous   The failure underneath, if any.
	 */
	public function __construct(
		string $message,
		private readonly int $httpStatus = self::INVALID,
		?Throwable $previous = null,
	) {
		parent::__construct(message: $message, code: $httpStatus, previous: $previous);
	}//end __construct()

	/**
	 * The HTTP status to answer with.
	 *
	 * @return int The status code.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getHttpStatus(): int {
		return $this->httpStatus;
	}//end getHttpStatus()
}//end class
