<?php

/**
 * AppDeclaredVerbs: the verbs apps declare, for checks that run without a container.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Closure;
use Throwable;

/**
 * The verbs apps declare through the permission catalogue, read lazily.
 *
 * The schema entity checks its authorization block while it is hydrated, with
 * no container to ask. Without this it knew only the canonical verbs and the
 * schema's own `x-openregister-action`, so a register that ships a block with
 * an app-declared verb (dossiq's `handle` on `case`) was refused at import,
 * although the mapper's save check, which asks the catalogue, accepts it.
 *
 * Application::boot() installs the source. Until then, and when the source
 * fails, the list is empty: the vocabulary stays closed.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class AppDeclaredVerbs {

	/**
	 * Answers the catalogue's verbs, or null when none is installed.
	 *
	 * @var (Closure(): array<int, string>)|null
	 */
	private static ?Closure $source = null;

	/**
	 * Install the source of the declared verbs.
	 *
	 * @param (Closure(): array<int, string>)|null $source Answers the verbs; null removes it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-custom-non-canonical-action-verbs-must-be-resolvable-via-a-voting-event-pair
	 */
	public static function useSource(?Closure $source): void {
		self::$source = $source;
	}//end useSource()

	/**
	 * The declared verbs, empty when there is no source or it fails.
	 *
	 * @return array<int, string> The verb names.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-custom-non-canonical-action-verbs-must-be-resolvable-via-a-voting-event-pair
	 */
	public static function names(): array {
		if (self::$source === null) {
			return [];
		}

		try {
			$names = (self::$source)();
		} catch (Throwable) {
			return [];
		}

		return array_values(array_filter($names, static fn (mixed $name): bool => is_string($name) === true && $name !== ''));
	}//end names()
}//end class
