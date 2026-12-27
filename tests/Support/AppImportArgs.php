<?php

/**
 * AppImportArgs: holds an importApp(AppImport) mock to the four expectations a test wrote for importFromApp.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use PHPUnit\Framework\Constraint\Callback;
use PHPUnit\Framework\Constraint\Constraint;
use PHPUnit\Framework\Constraint\IsAnything;
use PHPUnit\Framework\Constraint\IsEqual;

/**
 * A constraint on the AppImport an importApp() mock receives, built from per-field expectations.
 *
 * Each expectation is a PHPUnit constraint or a plain value (compared with equality, as `with()` does).
 */
final class AppImportArgs {

	/**
	 * The constraint that matches an AppImport whose fields meet the four expectations.
	 *
	 * @param mixed $appId   Expected app id, or a constraint on it.
	 * @param mixed $data    Expected configuration data, or a constraint on it.
	 * @param mixed $version Expected version, or a constraint on it.
	 * @param mixed $force   Expected force flag, or a constraint on it.
	 *
	 * @return Callback<AppImport>
	 */
	public static function matching(mixed $appId, mixed $data, mixed $version, mixed $force=new IsAnything()): Callback {
		$expected = [$appId, $data, $version, $force];
		return new Callback(
			static function (mixed $import) use ($expected): bool {
				if ($import instanceof AppImport === false) {
					return false;
				}

				$actual = [$import->appId, $import->data, $import->version, $import->force];
				foreach ($expected as $i => $expectation) {
					if ($expectation instanceof Constraint === false) {
						$expectation = new IsEqual($expectation);
					}

					if ($expectation->evaluate($actual[$i], '', true) !== true) {
						return false;
					}
				}

				return true;
			}
		);
	}//end matching()
}//end class
