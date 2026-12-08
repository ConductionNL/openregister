<?php

/**
 * ExampleSetViewIds: the stable id of a saved view an example set ships.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Search\Service\ExampleSet
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\ExampleSet;

/**
 * Derives the uuid of an example-set view from its app and key, the same on every install.
 *
 * Stateless, so the id is computed in one place without the view row writer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\ExampleSet
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
 */
final class ExampleSetViewIds {

	/**
	 * The uuid a seeded view has: the same for the same app and key, on every instance and every install.
	 *
	 * @param string $app The app that ships the fragment.
	 * @param string $key The view's key in the fragment.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public static function uuidFor(string $app, string $key): string {
		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		$hash = md5('openregister-example-set-view:'.$app.'/'.$key);

		return sprintf(
			'%s-%s-4%s-8%s-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 13, 3),
			substr($hash, 17, 3),
			substr($hash, 20, 12)
		);
	}//end uuidFor()
}//end class
