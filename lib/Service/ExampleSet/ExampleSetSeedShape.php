<?php

/**
 * OpenRegister Example Set Seed Shape
 *
 * Reads a fragment's `seed` part: the seed hook an app names (a class in an
 * app namespace), the seed id and its options.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Shapes one fragment's seed part.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */
class ExampleSetSeedShape {
	/**
	 * Constructor.
	 *
	 * @param string $file The fragment file, for messages.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly string $file,
	) {
	}//end __construct()

	/**
	 * A fragment's `seed` part: a hook class in an app namespace, a seed id and its options.
	 *
	 * @param array<string, mixed> $declared The declared block, or [].
	 *
	 * @return array<string, array<string, mixed>> `['seed' => [hook, seed, options]]`, or [] when not declared.
	 *
	 * @throws ExampleSetException When the hook is not an app class name or no seed is named.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function part(array $declared): array {
		if ($declared === []) {
			return [];
		}

		$hook = (string) ($declared['hook'] ?? '');
		$seed = (string) ($declared['seed'] ?? '');
		if (preg_match('/^OCA(\\\\[A-Za-z_][A-Za-z0-9_]*)+$/', $hook) !== 1 || $seed === '') {
			throw new ExampleSetException($this->file.': seed needs a hook (an OCA\\ class name) and a seed id.');
		}

		return ['seed' => ['hook' => $hook, 'seed' => $seed, 'options' => (array) ($declared['options'] ?? [])]];
	}//end part()
}//end class
