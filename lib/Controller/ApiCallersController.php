<?php

/**
 * Who called what, and the declaration an administrator edits to deprecate it.
 *
 * Two surfaces, and they are the same conversation from both ends.
 *
 *  - `GET /api/callers` answers "who still calls this". That is what turns a
 *    deprecation from a mailing list into a phone call, and it is the reason
 *    the caller record exists at all.
 *  - `GET` and `PUT /api/settings/api-versions` are the declaration itself. A
 *    version lifecycle nobody can edit is a lifecycle that never moves: the
 *    first PR of this change shipped the mechanism and left the only way to
 *    use it an `occ config:app:set` line, which is a feature an administrator
 *    cannot find.
 *
 * 🔴 ADMIN ONLY, AND CHECKED IN THE BODY. The caller record names every
 * principal that has touched this instance's API, which is a list of who
 * integrates with this gemeente. `#[NoAdminRequired]` plus a body check is the
 * house form here, because the attribute alone answers "is anyone logged in",
 * which is not the question.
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
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Db\ApiCall\ApiCallPeriod;
use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Controller\Support\ApiCallersControllerServices;
use OCA\OpenRegister\Db\ApiCallRecordMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The caller record, and the version declaration an administrator edits.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Every type here is required by
 * the framework contract or by one of the two reads. Controller, IRequest,
 * JSONResponse and Http come from NC AppFramework; IUserSession and
 * IGroupManager are the administrator guard and cannot be collapsed into one
 * without losing the distinction between "nobody is signed in" and "this person
 * is not an administrator"; ApiCallRecordMapper and ApiCallRecord are the
 * record; ApiVersionCatalogue and ApiVersion are the declaration; IAppConfig
 * stores it; DateTime bounds the period; LoggerInterface and Throwable are the
 * failure path.
 *
 * @psalm-suppress UnusedClass Registered through appinfo/routes.php.
 */
class ApiCallersController extends Controller {

	/**
	 * How far back the record is read when no period is named.
	 *
	 * A month, because that is the unit a deprecation window is discussed in.
	 *
	 * @var int
	 */
	private const DEFAULT_PERIOD_DAYS = 30;

	/**
	 * The most records one read returns.
	 *
	 * @var int
	 */
	private const MAX_ROWS = 500;

	/**
	 * The user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Reads the caller record.
	 *
	 * @var ApiCallRecordMapperInterface
	 */
	private readonly ApiCallRecordMapperInterface $records;

	/**
	 * The declared contract versions.
	 *
	 * @var ApiVersionsInterface
	 */
	private readonly ApiVersionsInterface $catalogue;

	/**
	 * Reads and writes the declaration.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Parses the period bounds.
	 *
	 * @var DateInputParserInterface
	 */
	private readonly DateInputParserInterface $dates;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 * @param ApiCallersControllerServices $services The controller's collaborators.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		ApiCallersControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->records = $services->records;
		$this->catalogue = $services->catalogue;
		$this->appConfig = $services->appConfig;
		$this->dates = $services->dates;

		$this->userSession = $services->session->userSession;
		$this->groupManager = $services->session->groupManager;
		$this->logger = $services->session->logger;
	}//end __construct()

	/**
	 * Who called which endpoint over a period.
	 *
	 * Optional `from` and `to` as ISO dates, and `version` to narrow to one
	 * contract. Busiest caller first, because the question being asked is
	 * almost always "who would this deprecation hurt most".
	 *
	 * @return JSONResponse The caller record.
	 *
	 * @psalm-return JSONResponse<200|403|500, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 *
	 * @contract tests/Unit/Controller/ApiCallersControllerTest.php
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function index(): JSONResponse {
		$refusal = $this->requireAdministrator();
		if ($refusal !== null) {
			return $refusal;
		}

		$period = $this->requestedPeriod();

		try {
			$rows = $this->records->findInPeriod(period: $period);
		} catch (Throwable $e) {
			$this->logger->error('OpenRegister: could not read the API caller record.', ['exception' => $e]);
			return self::failure(message: 'The caller record could not be read.', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return $this->callerRecord(period: $period, rows: $rows);

	}//end index()

	/**
	 * The period, contract version and row cap the request asks for.
	 *
	 * Defaults to the last DEFAULT_PERIOD_DAYS days; a blank `version` is no narrowing.
	 *
	 * @return ApiCallPeriod The period to read
	 */
	private function requestedPeriod(): ApiCallPeriod {
		$to = $this->dateParam(name: 'to', fallback: new DateTime());
		$from = $this->dateParam(
			name: 'from',
			fallback: (new DateTime())->modify('-' . self::DEFAULT_PERIOD_DAYS . ' days')
		);

		$version = trim((string)$this->request->getParam('version', ''));
		$narrowTo = null;
		if ($version !== '') {
			$narrowTo = $version;
		}

		return new ApiCallPeriod(from: $from, to: $to, apiVersion: $narrowTo, limit: self::MAX_ROWS);
	}//end requestedPeriod()

	/**
	 * The caller record answer: the period, the count and the callers.
	 *
	 * @param ApiCallPeriod                $period The period read
	 * @param array<int, JsonSerializable> $rows   The callers found
	 *
	 * @return JSONResponse The record, flagged truncated when the row cap was reached
	 */
	private function callerRecord(ApiCallPeriod $period, array $rows): JSONResponse {
		return new JSONResponse(
			data: [
				'from' => $period->from->format('c'),
				'to' => $period->to->format('c'),
				'total' => count($rows),
				'truncated' => (count($rows) === self::MAX_ROWS),
				'callers' => array_map(
					static fn (JsonSerializable $record): array => $record->jsonSerialize(),
					$rows
				),
			]
		);
	}//end callerRecord()

	/**
	 * The version declaration as it stands.
	 *
	 * @return JSONResponse The declaration, and any refusals it carries.
	 *
	 * @psalm-return JSONResponse<200|403, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-two-contract-versions-are-served-at-once-with-a-declared-lifecycle-req-avs-005
	 *
	 * @contract tests/Unit/Controller/ApiCallersControllerTest.php
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function readDeclaration(): JSONResponse {
		$refusal = $this->requireAdministrator();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(data: $this->declarationView());

	}//end readDeclaration()

	/**
	 * The declaration as the read answers it: the versions, the current one, the refusals, and whether it is administered.
	 *
	 * @return array<string, mixed>
	 */
	private function declarationView(): array {
		return [
			'versions' => array_values(array_map(
				static fn (JsonSerializable $version): array => $version->jsonSerialize(),
				$this->catalogue->all()
			)),
			'currentVersion' => $this->catalogue->current()->identifier(),
			'rejections' => $this->catalogue->rejections(),
			'administered' => ($this->storedDeclaration() !== ''),
		];
	}//end declarationView()

	/**
	 * An error answer: one message under `error`, with its status.
	 *
	 * @param string $message What went wrong.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function failure(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end failure()

	/**
	 * Replace the version declaration.
	 *
	 * 🔑 THE WRITE IS VALIDATED BEFORE IT IS STORED, AND REFUSED RATHER THAN
	 * STORED BROKEN. The catalogue falls back to the built-in contract when the
	 * stored declaration is unusable, which is the right behaviour at read time
	 * and the wrong answer here: an administrator who saves a broken
	 * declaration would get a 200, see the built-in contract come back, and
	 * have no idea their edit did nothing.
	 *
	 * @return JSONResponse The stored declaration, or the refusal.
	 *
	 * @psalm-return JSONResponse<200|400|403|500, array<string, mixed>, array{}>
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-two-contract-versions-are-served-at-once-with-a-declared-lifecycle-req-avs-005
	 *
	 * @contract tests/Unit/Controller/ApiCallersControllerTest.php
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function writeDeclaration(): JSONResponse {
		$refusal = $this->requireAdministrator();
		if ($refusal !== null) {
			return $refusal;
		}

		$declared = $this->request->getParam('versions');
		if (is_array($declared) === false) {
			return self::failure(message: 'Send a "versions" list of version declarations.', status: Http::STATUS_BAD_REQUEST);
		}

		$refusal = $this->declarationRefusal(declared: $declared);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->storeDeclaration(declared: $declared);

	}//end writeDeclaration()

	/**
	 * Refuse a declaration that could not be served, naming why.
	 *
	 * @param array<int, mixed> $declared The candidate declarations
	 *
	 * @return JSONResponse|null The 400 with the rejections, or null when it can be served
	 */
	private function declarationRefusal(array $declared): ?JSONResponse {
		$errors = $this->declarationErrors(declared: $declared);
		if ($errors === []) {
			return null;
		}

		return new JSONResponse(
			data: [
				'error' => 'This declaration cannot be served, so it was not stored.',
				'rejections' => $errors,
			],
			statusCode: Http::STATUS_BAD_REQUEST,
		);
	}//end declarationRefusal()

	/**
	 * Store a declaration that can be served, and answer it as stored.
	 *
	 * @param array<int, mixed> $declared The validated declarations
	 *
	 * @return JSONResponse The stored list, or a 500 when storing failed
	 */
	private function storeDeclaration(array $declared): JSONResponse {
		try {
			$this->appConfig->setValueString(
				'openregister',
				ApiVersionsInterface::DECLARATION_CONFIG_KEY,
				(string)json_encode(array_values($declared))
			);
		} catch (Throwable $e) {
			$this->logger->error('OpenRegister: could not store the API version declaration.', ['exception' => $e]);
			return self::failure(message: 'The declaration could not be stored.', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: ['versions' => array_values($declared), 'stored' => true]);
	}//end storeDeclaration()

	/**
	 * Why a declaration could not be served, if it could not.
	 *
	 * Asks the catalogue rather than reimplementing its rules: a second copy of
	 * "what makes a declaration usable" is a second copy that will disagree with
	 * the first one the week after it is written.
	 *
	 * @param array<int, mixed> $declared The candidate declarations.
	 *
	 * @return array<string, string> The refusals, keyed by the version they concern.
	 */
	private function declarationErrors(array $declared): array {
		if ($declared === []) {
			return ['*' => 'Declare at least one version; an instance that serves none has no answer for any caller.'];
		}

		return $this->catalogue->inspect(declarations: array_values($declared));

	}//end declarationErrors()

	/**
	 * The stored declaration, or the empty string.
	 *
	 * @return string The raw configuration value.
	 */
	private function storedDeclaration(): string {
		try {
			return trim((string)$this->appConfig->getValueString('openregister', ApiVersionsInterface::DECLARATION_CONFIG_KEY, ''));
		} catch (Throwable) {
			return '';
		}

	}//end storedDeclaration()

	/**
	 * Refuse a caller who is not an administrator.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may proceed.
	 */
	private function requireAdministrator(): ?JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user !== null && $this->groupManager->isAdmin($user->getUID()) === true) {
				return null;
			}
		} catch (Throwable) {
			// Fall through to the refusal: an administrator check that failed
			// is not an administrator check that passed.
			$user = null;
		}

		return new JSONResponse(
			data: ['error' => 'Reading who calls this instance, and editing the version declaration, are administrator actions.'],
			statusCode: Http::STATUS_FORBIDDEN,
		);

	}//end requireAdministrator()

	/**
	 * Read an ISO date parameter, falling back when it is absent or unparseable.
	 *
	 * @param string $name The parameter name.
	 * @param DateTime $fallback The value to use when there is none.
	 *
	 * @return DateTime The date.
	 */
	private function dateParam(string $name, DateTime $fallback): DateTime {
		$raw = trim((string)$this->request->getParam($name, ''));
		if ($raw === '') {
			return $fallback;
		}

		$date = $this->dates->normalize(value: $raw);
		if ($date === null) {
			return $fallback;
		}

		return DateTime::createFromImmutable($date);

	}//end dateParam()
}//end class
