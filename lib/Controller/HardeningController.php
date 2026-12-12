<?php

/**
 * The security controls an administrator expects to switch and to see.
 *
 * Four reads and two writes, all administrator-only:
 *
 *  - `GET /api/hardening/report` — every control, the value in force, where it
 *    comes from, the floor beside it, and whether the two agree.
 *  - `GET /api/hardening/floors` — just the floors, for a consumer that wants
 *    the contract without the current posture. dossiq's admin settings read
 *    this one to draw its link.
 *  - `PUT /api/hardening/controls` — change an administered control.
 *  - `PUT /api/hardening/floors` — declare a floor.
 *
 * 🔴 THE REFUSAL IS A 409, NOT A 400. A weakening that crosses the floor is a
 * well-formed request the instance will not carry out, and a client that reads
 * 400 will go looking for a typo in its own payload. The body names the
 * control, the floor and what was asked for, and nothing about the caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\HardeningControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Hardening\ElevationRequiredExceptionInterface;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\HardeningFloorExceptionInterface;
use OCA\OpenRegister\Service\Hardening\HardeningFloorsInterface;
use OCA\OpenRegister\Service\Hardening\HardeningReportServiceInterface;
use OCA\OpenRegister\Service\Hardening\HardeningSettingsServiceInterface;
use OCA\OpenRegister\Service\Hardening\ThrottledSurfacesInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Serves the hardening report and administers the controls behind it.
 *
 * Administrator-only: none of these methods carries `#[NoAdminRequired]`, so
 * Nextcloud's own middleware refuses a request from an ordinary account before
 * the method runs. The report names the security posture of a specific
 * gemeente's installation, which is nobody else's business.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @psalm-suppress UnusedClass Registered through appinfo/routes.php.
 */
class HardeningController extends Controller {

	/**
	 * Builds the report.
	 *
	 * @var HardeningReportServiceInterface
	 */
	private readonly HardeningReportServiceInterface $reportService;

	/**
	 * Applies a change, or refuses it.
	 *
	 * @var HardeningSettingsServiceInterface
	 */
	private readonly HardeningSettingsServiceInterface $settingsService;

	/**
	 * Reads the floors in force.
	 *
	 * @var HardeningFloorsInterface
	 */
	private readonly HardeningFloorsInterface $policy;

	/**
	 * Guards the administration writes with a fresh sign-in.
	 *
	 * @var ElevationServiceInterface
	 */
	private readonly ElevationServiceInterface $elevation;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 * @param HardeningControllerServices $services The controller's collaborators.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		HardeningControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->reportService = $services->reportService;
		$this->settingsService = $services->settingsService;
		$this->policy = $services->policy;
		$this->elevation = $services->elevation;

	}//end __construct()

	/**
	 * What is on, what is not, and what is below the line.
	 *
	 * @return JSONResponse The hardening report.
	 *
	 * @psalm-return JSONResponse<200, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 *
	 * @contract tests/Unit/Controller/HardeningControllerTest.php
	 */
	#[NoCSRFRequired]
	public function report(): JSONResponse {
		return new JSONResponse(data: $this->reportService->report());

	}//end report()

	/**
	 * The floors this instance declared, and the baselines behind them.
	 *
	 * The shape a consuming app reads to draw its own link: `floors` is what is
	 * in force, `baselines` is the weakest any of them may be declared, and
	 * `comparators` says which direction is stronger. A consumer that reads only
	 * the floor and assumes "higher is stronger" gets the upload ceiling and the
	 * session lifetime exactly backwards.
	 *
	 * @return JSONResponse The floors.
	 *
	 * @psalm-return JSONResponse<200, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 *
	 * @contract tests/Unit/Controller/HardeningControllerTest.php
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The catalogue is a constant and its readers are
	 * pure functions over it. Injecting a stateless lookup would add a constructor argument
	 * to every caller and change nothing about what the lookup can answer.
	 */
	#[NoCSRFRequired]
	public function floors(): JSONResponse {
		$floors = $this->policy->floors();

		$baselines = [];
		$comparators = [];
		foreach (array_keys($floors) as $control) {
			$baselines[$control] = $this->policy::baseline(control: $control);
			$comparators[$control] = $this->policy::comparator(control: $control);
		}

		return new JSONResponse(
			data: [
				'floors' => $floors,
				'baselines' => $baselines,
				'comparators' => $comparators,
				'declared' => $this->policy->declaredFloors(),
			]
		);

	}//end floors()

	/**
	 * Change the administered controls.
	 *
	 * @return JSONResponse The controls now in force, or the refusal.
	 *
	 * @psalm-return JSONResponse<200|400|403|409, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 *
	 * @contract tests/Unit/Controller/HardeningControllerTest.php
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateControls(): JSONResponse {
		$body = $this->request->getParams();

		try {
			// A stolen session is not a confirmed password, and this write
			// weakens the instance. REQ-IHC-002.
			$this->elevation->requireElevated();

			return new JSONResponse(data: $this->appliedHardening(body: $body));
		} catch (ElevationRequiredExceptionInterface $stale) {
			return new JSONResponse(data: $stale->toArray(), statusCode: Http::STATUS_FORBIDDEN);
		} catch (HardeningFloorExceptionInterface $refusal) {
			return new JSONResponse(data: $refusal->toArray(), statusCode: Http::STATUS_CONFLICT);
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}//end try

	}//end updateControls()

	/**
	 * Apply the requested controls, then the allowed origins when the body names them.
	 *
	 * @param array<string, mixed> $body The request body
	 *
	 * @return array<string, mixed> The controls as stored, and the origins when they were set
	 *
	 * @throws HardeningFloorExceptionInterface When a value would breach a floor
	 * @throws InvalidArgumentException When a control or origin is not valid
	 */
	private function appliedHardening(array $body): array {
		$answer = ['controls' => $this->appliedControls(requested: ($body['controls'] ?? []))];

		if (array_key_exists('allowedOrigins', $body) === true && is_array($body['allowedOrigins']) === true) {
			$answer['allowedOrigins'] = $this->settingsService->setAllowedOrigins(origins: $body['allowedOrigins']);
		}

		if (array_key_exists('addressAllowlists', $body) === true && is_array($body['addressAllowlists']) === true) {
			$answer['addressAllowlists'] = $this->appliedAddressAllowlists(requested: $body['addressAllowlists']);
		}

		return $answer;
	}//end appliedHardening()

	/**
	 * Store each requested surface's address allowlist, checked against the address this request comes from.
	 *
	 * @param array<mixed, mixed> $requested Surface (`admin`, `api`) to its list of addresses and ranges
	 *
	 * @return array<string, array<int, string>> Each surface with the list now in force
	 *
	 * @throws InvalidArgumentException When a surface, a list or an entry is not valid, or a list would lock this request out
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	private function appliedAddressAllowlists(array $requested): array {
		$lists = [];
		foreach ($requested as $surface => $entries) {
			if (is_array($entries) === false) {
				throw new InvalidArgumentException('Each address allowlist must be a list of addresses and ranges.');
			}

			$lists[(string)$surface] = $this->settingsService->setAddressAllowlist(
				surface: (string)$surface,
				entries: array_values($entries),
				requesterAddress: $this->request->getRemoteAddress()
			);
		}

		return $lists;
	}//end appliedAddressAllowlists()

	/**
	 * Store each requested control value; a body without a controls map sets none.
	 *
	 * @param mixed $requested The `controls` of the body
	 *
	 * @return array<string, int> Each control with the value as stored
	 *
	 * @throws HardeningFloorExceptionInterface When a value would breach a floor
	 * @throws InvalidArgumentException When a control is not valid
	 */
	private function appliedControls(mixed $requested): array {
		$controls = [];
		if (is_array($requested) === true) {
			foreach ($requested as $control => $value) {
				$controls[$control] = $this->settingsService->setControl(
					control: (string)$control,
					value: (int)$value
				);
			}
		}

		return $controls;
	}//end appliedControls()

	/**
	 * Declare a floor for one or more controls.
	 *
	 * @return JSONResponse The floors now in force, or the refusal.
	 *
	 * @psalm-return JSONResponse<200|400|403|409, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 *
	 * @contract tests/Unit/Controller/HardeningControllerTest.php
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateFloors(): JSONResponse {
		$body = $this->request->getParams();
		$requested = ($body['floors'] ?? []);

		if (is_array($requested) === false) {
			return new JSONResponse(
				data: ['error' => 'Send floors as a map of control to number.'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		try {
			// Declaring a floor is an administration write too: a floor moved
			// down is what lets the next control be weakened. REQ-IHC-002.
			$this->elevation->requireElevated();

			return new JSONResponse(data: ['floors' => $this->appliedFloors(requested: $requested)]);
		} catch (ElevationRequiredExceptionInterface $stale) {
			return new JSONResponse(data: $stale->toArray(), statusCode: Http::STATUS_FORBIDDEN);
		} catch (HardeningFloorExceptionInterface $refusal) {
			return new JSONResponse(data: $refusal->toArray(), statusCode: Http::STATUS_CONFLICT);
		} catch (InvalidArgumentException $invalid) {
			return new JSONResponse(data: ['error' => $invalid->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}//end try

	}//end updateFloors()

	/**
	 * Store each requested floor.
	 *
	 * @param array<string, mixed> $requested The floors of the body, by control
	 *
	 * @return array<string, int> Each control with the floor as stored
	 *
	 * @throws HardeningFloorExceptionInterface When a floor would breach the declared minimum
	 * @throws InvalidArgumentException When a control is not valid
	 */
	private function appliedFloors(array $requested): array {
		$applied = [];
		foreach ($requested as $control => $floor) {
			$applied[$control] = $this->settingsService->setFloor(
				control: (string)$control,
				floor: (int)$floor
			);
		}

		return $applied;
	}//end appliedFloors()
	/**
	 * Start an elevated administration period by confirming the password.
	 *
	 * Administrator-only, like everything else here, and throttled: a correct
	 * guess on this one surface buys the right to weaken every control on the
	 * report. The account is the session's; the request never names one.
	 *
	 * @return JSONResponse The period now running, or the refusal.
	 *
	 * @psalm-return JSONResponse<200|401, array<string, mixed>, array<never, never>>
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-administration-requires-a-fresh-expiring-authentication-req-ihc-002
	 *
	 * @contract tests/Unit/Controller/HardeningControllerTest.php
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	#[BruteForceProtection(action: ThrottledSurfacesInterface::ELEVATION)]
	public function elevate(): JSONResponse {
		$password = (string)($this->request->getParam('password') ?? '');

		if ($this->elevation->elevate(password: $password) === false) {
			$refused = new JSONResponse(
				data: ['error' => 'That password was not confirmed.', 'elevationRequired' => true],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
			$refused->throttle(['action' => ThrottledSurfacesInterface::ELEVATION]);

			return $refused;
		}

		return new JSONResponse(
			data: [
				'elevated' => true,
				'periodSeconds' => $this->elevation->periodSeconds(),
				'remainingSeconds' => $this->elevation->remainingSeconds(),
			]
		);

	}//end elevate()

}//end class