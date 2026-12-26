<?php

/**
 * OpenRegister ExampleSetController
 *
 * The admin HTTP path of the example-set loader, next to the occ commands:
 * list the sets, start a check, install or removal, and poll its run. The run
 * itself happens in a background job (ExampleSetRunJob), never in the request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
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

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AdminSettingDelegation;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Admin-only example-set endpoints.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
class ExampleSetController extends Controller {
	/**
	 * HTTP status per start outcome.
	 *
	 * @var array<string, int>
	 */
	private const START_STATUS = [
		'queued'         => Http::STATUS_ACCEPTED,
		'busy'           => Http::STATUS_CONFLICT,
		'unknown-set'    => Http::STATUS_NOT_FOUND,
		'unknown-action' => Http::STATUS_BAD_REQUEST,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request The request.
	 * @param ExampleSetAdminServiceInterface $sets    Lists, starts and reports the runs.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly ExampleSetAdminServiceInterface $sets,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List the sets with their apps, whether each is loaded and its last run.
	 *
	 * @return JSONResponse `{ sets }`.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	#[FrontpageRoute(verb: 'GET', url: '/api{action}/example-sets', requirements: ['action' => '(?:/v1)?'], defaults: ['action' => ''])]
	public function index(): JSONResponse {
		return new JSONResponse(data: ['sets' => $this->sets->sets()]);
	}//end index()

	/**
	 * The last run of a set.
	 *
	 * @param string $set The set id.
	 *
	 * @return JSONResponse `{ run }`, or 404 when the set never ran over this path.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-new-passwords-are-shown-once
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	#[FrontpageRoute(
		verb: 'GET',
		url: '/api{action}/example-sets/{set}/run',
		requirements: ['action' => '(?:/v1)?', 'set' => '[a-z0-9\\-]+'],
		defaults: ['action' => ''],
	)]
	public function run(string $set): JSONResponse {
		$run = $this->sets->status(set: $set);
		if ($run === null) {
			return new JSONResponse(data: ['run' => null, 'message' => 'Set "'.$set.'" has no run.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: ['run' => $run]);
	}//end run()

	/**
	 * Start a check of a set: validates every object, writes no account, group or object.
	 *
	 * @param string $set The set id.
	 *
	 * @return JSONResponse The start outcome.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	#[FrontpageRoute(
		verb: 'POST',
		url: '/api{action}/example-sets/{set}/check',
		requirements: ['action' => '(?:/v1)?', 'set' => '[a-z0-9\\-]+'],
		defaults: ['action' => ''],
	)]
	public function check(string $set): JSONResponse {
		return $this->started(outcome: $this->sets->start(action: 'check', set: $set, adopt: $this->adopted()));
	}//end check()

	/**
	 * Start an install of a set.
	 *
	 * @param string $set The set id.
	 *
	 * @return JSONResponse The start outcome.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	#[FrontpageRoute(
		verb: 'POST',
		url: '/api{action}/example-sets/{set}/install',
		requirements: ['action' => '(?:/v1)?', 'set' => '[a-z0-9\\-]+'],
		defaults: ['action' => ''],
	)]
	public function install(string $set): JSONResponse {
		if (filter_var($this->request->getParam('refresh', false), FILTER_VALIDATE_BOOLEAN) === true) {
			return $this->started(outcome: $this->sets->startRefreshingInstall(set: $set, adopt: $this->adopted()));
		}

		return $this->started(outcome: $this->sets->start(action: 'install', set: $set, adopt: $this->adopted(), options: $this->runOptions()));
	}//end install()

	/**
	 * The posted password for new accounts and daily mark, the options the config trigger also passes.
	 *
	 * @return ExampleSetRunOptions
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) A named constructor of the run options value object.
	 */
	private function runOptions(): ExampleSetRunOptions {
		return ExampleSetRunOptions::fromConfigEntry(
			entry: [
				'password'  => $this->request->getParam('password', ''),
				'daily'     => (filter_var($this->request->getParam('daily', false), FILTER_VALIDATE_BOOLEAN) === true),
				'hardening' => (filter_var($this->request->getParam('hardening', false), FILTER_VALIDATE_BOOLEAN) === true),
			]
		);
	}//end runOptions()

	/**
	 * Start a removal of a set.
	 *
	 * @param string $set The set id.
	 *
	 * @return JSONResponse The start outcome.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 */
	#[AuthorizedAdminSetting(AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	#[FrontpageRoute(
		verb: 'DELETE',
		url: '/api{action}/example-sets/{set}',
		requirements: ['action' => '(?:/v1)?', 'set' => '[a-z0-9\\-]+'],
		defaults: ['action' => ''],
	)]
	public function remove(string $set): JSONResponse {
		return $this->started(outcome: $this->sets->start(action: 'remove', set: $set, adopt: []));
	}//end remove()

	/**
	 * The posted adopt list, as strings.
	 *
	 * @return array<int, string>
	 */
	private function adopted(): array {
		$adopt = $this->request->getParam('adopt', []);
		if (is_array($adopt) === false) {
			$adopt = [$adopt];
		}

		return array_values(array_map('strval', array_filter($adopt, 'is_scalar')));
	}//end adopted()

	/**
	 * Answer a start outcome with its status code.
	 *
	 * @param array{outcome: string, message: string, run: array<string, mixed>|null} $outcome The start outcome.
	 *
	 * @return JSONResponse
	 */
	private function started(array $outcome): JSONResponse {
		return new JSONResponse(data: $outcome, statusCode: (self::START_STATUS[$outcome['outcome']] ?? Http::STATUS_BAD_REQUEST));
	}//end started()
}//end class
