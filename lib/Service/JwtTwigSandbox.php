<?php

/**
 * OpenRegister JWT Twig Sandbox
 *
 * The sandbox every user-authored JWT payload template renders in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\TwigSandboxFilters;
use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

/**
 * Builds the sandboxed Twig environment for JWT payload templates.
 *
 * SSTI hardening (SEC-SVC-4): the JWT payload template is user-authored source
 * configuration, so it MUST be compiled inside a Twig sandbox. Only the tags,
 * filters and functions needed to build a claim set are allowlisted, read from
 * jwt-twig-sandbox.json beside this class; method and property access on
 * objects is denied entirely.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class JwtTwigSandbox {

	/**
	 * A Twig environment on the loader, sandboxed for every template.
	 *
	 * @param ArrayLoader $loader The Twig array loader.
	 *
	 * @return Environment The sandboxed environment.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function environment(ArrayLoader $loader): Environment {
		$twig = new Environment($loader);
		// Twig marks SandboxExtension internal since 3.29; registering it is still how an existing environment is sandboxed.
		// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- Psalm only reads @psalm-suppress from a /** */ block.
		/** @psalm-suppress InternalClass, InternalMethod */
		$twig->addExtension(new SandboxExtension(self::policy(), sandboxed: true));

		return $twig;
	}//end environment()

	/**
	 * The policy: the allowlisted tags, filters and functions, and no method or property.
	 *
	 * @return SecurityPolicy The policy.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function policy(): SecurityPolicy {
		$lists = self::allowlists();

		return new SecurityPolicy(
			allowedTags: $lists['tags'],
			allowedFilters: [...TwigSandboxFilters::COMMON, ...$lists['filters']],
			allowedMethods: [],
			allowedProperties: [],
			allowedFunctions: $lists['functions']
		);
	}//end policy()

	/**
	 * The allowlists, read once per process from jwt-twig-sandbox.json beside this class.
	 *
	 * @return array{tags: list<string>, filters: list<string>, functions: list<string>} The lists.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private static function allowlists(): array {
		static $lists = null;
		if ($lists === null) {
			$lists = json_decode((string) file_get_contents(__DIR__ . '/jwt-twig-sandbox.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $lists;
	}//end allowlists()
}//end class
