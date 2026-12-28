<?php

/**
 * OpenRegister JourneyItemStamps: the stable uuid a journey write is stamped with, and whether its object exists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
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

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * Stamps each write of a journey step with a uuid derived from the journey,
 * step, submitter, run reference, write name and item, so a second commit of
 * the same step finds the objects the first one kept; and checks, as the
 * system, whether those objects exist.
 */
final class JourneyItemStamps {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Finds a stamped object again.
	 */
	public function __construct(private readonly ObjectOperationsInterface $objects) {
	}//end __construct()

	/**
	 * The uuid an object of this run is stamped with, or null without a run reference.
	 *
	 * @param JourneyStepCommit           $step The step, its submitter and run reference.
	 * @param array{string, int|null}     $item The write's name, and the item's index (null for a write that does not repeat).
	 *
	 * @return string|null The uuid.
	 */
	public function stamp(JourneyStepCommit $step, array $item): ?string {
		[$name, $index] = $item;
		if ($step->reference === null) {
			return null;
		}

		$position = 'once';
		if ($index !== null) {
			$position = (string)$index;
		}

		$hex = hash(
			'sha256',
			implode("\n", ['journey-item', $step->journeyId, $step->stepId, $step->submitter->identity(), $step->reference, $name, $position])
		);

		return self::uuidV8(hex: $hex);
	}//end stamp()

	/**
	 * An RFC 9562 version 8 (custom), variant 10 uuid from a hex digest.
	 *
	 * @param string $hex A hex digest of at least 32 characters.
	 *
	 * @return string The uuid.
	 */
	private static function uuidV8(string $hex): string {
		$hex[12] = '8';
		$hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
	}//end uuidV8()

	/**
	 * Whether every one of these objects exists.
	 *
	 * @param array<string, string> $uuids The uuids.
	 *
	 * @return bool True when all are found.
	 */
	public function allExist(array $uuids): bool {
		foreach ($uuids as $uuid) {
			if ($this->exists(uuid: $uuid) === false) {
				return false;
			}
		}

		return true;
	}//end allExist()

	/**
	 * Whether an object with this uuid exists.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return bool True when found.
	 */
	private function exists(string $uuid): bool {
		try {
			return $this->objects->find(id: $uuid, options: new ObjectFindOptions(audit: false), _rbac: false, _multitenancy: false) !== null;
		} catch (Throwable) {
			return false;
		}
	}//end exists()

	/**
	 * Whether a previous submit of this run already wrote the object stamped with this uuid.
	 *
	 * @param string|null $uuid The stamped uuid, or null without a run reference.
	 *
	 * @return bool True when the object exists.
	 */
	public function isKept(?string $uuid): bool {
		return $uuid !== null && $this->exists(uuid: $uuid) === true;
	}//end isKept()
}//end class
