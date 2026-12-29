<?php

/**
 * OpenRegister Mapping Twig Sandbox
 *
 * The sandbox every user-authored mapping template renders in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityPolicy;

/**
 * Builds the Twig sandbox for mapping templates.
 *
 * SSTI hardening (SEC-SVC-3): user-authored mapping templates are compiled
 * and rendered by MappingService, so they MUST run inside a Twig sandbox.
 * Only the tags, filters and functions actually used by mappings are
 * allowlisted; method/property access on objects is denied entirely.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class MappingTwigSandbox {

	/**
	 * The sandbox extension, enabled for every template.
	 *
	 * @param array<int, string> $contributedNames Function names other apps contributed, allowlisted as well.
	 *
	 * @return SandboxExtension The sandbox extension.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function extension(array $contributedNames): SandboxExtension {
		$policy = new SecurityPolicy(
			allowedTags: self::allowlists()['tags'],
			allowedFilters: self::allowlists()['filters'],
			allowedMethods: [],
			allowedProperties: [],
			allowedFunctions: array_merge(self::allowlists()['functions'], [MappingNativeValue::CAPTURE_FUNCTION], $contributedNames)
		);

		// Twig marks SandboxExtension internal since 3.29; registering it is still how an existing environment is sandboxed.
		// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- Psalm only reads @psalm-suppress from a /** */ block.
		/** @psalm-suppress InternalClass, InternalMethod */
		return new SandboxExtension($policy, sandboxed: true);
	}//end extension()

	/**
	 * The allowlists, read once per process from mapping-twig-sandbox.json beside this class.
	 *
	 * `tags`, `filters` and `functions` are the tags, filters and functions a mapping template may
	 * use; the file's `_about` gives the reason each less obvious entry is safe (SSTI hardening,
	 * SEC-SVC-3). The policy allows no method or property, whatever these lists hold.
	 *
	 * @return array<string, list<string>> The lists, keyed `tags`, `filters` and `functions`.
	 */
	private static function allowlists(): array {
		static $lists = null;
		if ($lists === null) {
			$lists = json_decode((string) file_get_contents(__DIR__ . '/mapping-twig-sandbox.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $lists;
	}//end allowlists()
}//end class
