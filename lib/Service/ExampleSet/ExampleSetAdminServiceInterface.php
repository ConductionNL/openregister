<?php

/**
 * OpenRegister Example Set Admin Service Interface
 *
 * The in-process contract behind the admin HTTP routes; another app's setup controller resolves it from the server container.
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
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetListingInterface;

/**
 * Lists the example sets and checks, installs or removes one in a background run.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-other-apps-use-the-same-service-in-process
 */
interface ExampleSetAdminServiceInterface extends ExampleSetListingInterface {

	/**
	 * The runs a caller may start.
	 *
	 * @var array<int, string>
	 */
	public const ACTIONS = ['check', 'install', 'remove'];

	/**
	 * Every set an enabled app ships, with its apps, whether it is loaded and its last run.
	 *
	 * @return array<int, array{id: string, apps: array<int, string>, loaded: bool, run: array<string, mixed>|null}>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	#[\Override]
	public function sets(): array;

	/**
	 * Queue one run of one set, unless a run of that set is queued or running.
	 *
	 * @param string             $action One of ACTIONS.
	 * @param string             $set    The set id.
	 * @param array<int, string>        $adopt   Existing account ids an install may use (install and check only).
	 * @param ExampleSetRunOptions|null $options The password for new accounts and the daily mark of an install.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null} outcome is
	 *         `queued`, `busy`, `unknown-set` or `unknown-action`.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 */
	public function start(string $action, string $set, array $adopt=[], ?ExampleSetRunOptions $options=null): array;

	/**
	 * Queue an install of one set that rewrites the objects the set already holds, unless a run of that set is queued or running.
	 *
	 * @param string             $set   The set id.
	 * @param array<int, string> $adopt Existing account ids the install may use.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null} outcome is
	 *         `queued`, `busy` or `unknown-set`.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 */
	public function startRefreshingInstall(string $set, array $adopt=[]): array;

	/**
	 * The last run of a set; the first read after an install hands out its new passwords and forgets them.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, mixed>|null The run, or null when the set never ran over this path.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-new-passwords-are-shown-once
	 */
	public function status(string $set): ?array;

	/**
	 * The queued or running run of a set, or null when none is active; never hands out passwords.
	 *
	 * The occ commands ask this first, so a shell run never races a run an admin started over HTTP.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-the-occ-commands-share-the-admin-runs
	 */
	public function activeRun(string $set): ?array;

	/**
	 * Perform the queued run of a set; the background job calls this.
	 *
	 * @param string $set The set id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function runQueued(string $set): void;
}//end interface
