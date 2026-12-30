<?php

/**
 * DeletedListFilter — the register, schema and deletedSince filters of the deleted-objects list.
 *
 * `register` and `schema` must name one the caller may see (404 otherwise); `deletedSince` must be
 * an ISO 8601 date-time (400 naming the parameter otherwise).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Builds the DeletedFilter of the deleted-objects list, or the refusal.
 */
final class DeletedListFilter {
	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services (register and schema mappers).
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The `register`, `schema`, `deletedSince`, `deletedUntil` and `deletedBy` filters of the deleted list, or the refusal.
	 *
	 * A register or schema is named by id or slug and must exist for the caller
	 * (404 otherwise). `deletedSince` must be an ISO 8601 date-time (400 naming
	 * it otherwise).
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return DeletedFilter|JSONResponse The filter, or the refusal.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 */
	public function deletedFilter(bool $scoped): DeletedFilter|JSONResponse {
		$since = $this->deletedSince();
		if ($since === false) {
			return self::badDeletedSince();
		}

		$ids = $this->scopeIds(scoped: $scoped);
		if ($ids instanceof JSONResponse) {
			return $ids;
		}

		$filter = $this->withUntil(filter: new DeletedFilter(registerId: $ids['register'], schemaId: $ids['schema'], deletedSince: $since));
		if ($filter instanceof JSONResponse) {
			return $filter;
		}

		return $this->withDeletedBy(filter: $filter);
	}//end deletedFilter()

	/**
	 * The register and schema ids the list is narrowed to, or the 400 for the first one that is not valid.
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return array{register: int|null, schema: int|null}|JSONResponse The ids, or the refusal.
	 */
	private function scopeIds(bool $scoped): array|JSONResponse {
		$ids = [];
		foreach (['register', 'schema'] as $parameter) {
			$id = $this->filterId(parameter: $parameter, scoped: $scoped);
			if ($id instanceof JSONResponse) {
				return $id;
			}

			$ids[$parameter] = $id;
		}

		return $ids;
	}//end scopeIds()

	/**
	 * The filter narrowed to one deleter when `deletedBy` was sent, or the 400 for a `deletedBy` that is not one user id.
	 *
	 * @param DeletedFilter $filter The filter so far.
	 *
	 * @return DeletedFilter|JSONResponse The filter, narrowed when `deletedBy` was sent, or the refusal.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
	 */
	private function withDeletedBy(DeletedFilter $filter): DeletedFilter|JSONResponse {
		$raw = $this->request->getParam('deletedBy');
		if (self::isAbsent(raw: $raw) === true) {
			return $filter;
		}

		if (is_string($raw) === false || trim($raw) === '') {
			return new JSONResponse(data: ['error' => 'deletedBy must be one user id', 'parameter' => 'deletedBy'], statusCode: 400);
		}

		return $filter->by(user: trim($raw));
	}//end withDeletedBy()

	/**
	 * The 400 refusal of a `deletedSince` that is not an ISO 8601 date-time.
	 *
	 * @return JSONResponse The refusal naming the parameter.
	 */
	private static function badDeletedSince(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'deletedSince must be an ISO 8601 date-time, such as 2026-10-05T00:00:00+00:00', 'parameter' => 'deletedSince'],
			statusCode: 400
		);
	}//end badDeletedSince()

	/**
	 * The filter with its window ended at `deletedUntil`, or the 400 for a `deletedUntil` that is not ISO 8601.
	 *
	 * @param DeletedFilter $filter The filter without an end.
	 *
	 * @return DeletedFilter|JSONResponse The filter, bounded when `deletedUntil` was sent, or the refusal.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
	 */
	private function withUntil(DeletedFilter $filter): DeletedFilter|JSONResponse {
		$raw = $this->request->getParam('deletedUntil');
		if (self::isAbsent(raw: $raw) === true) {
			return $filter;
		}

		$moment = false;
		if (self::isIsoDateTime(raw: $raw) === true) {
			$moment = self::strictMoment(raw: $raw);
		}

		if ($moment === false) {
			$error = 'deletedUntil must be an ISO 8601 date-time, such as 2026-10-05T00:00:00+00:00';
			return new JSONResponse(data: ['error' => $error, 'parameter' => 'deletedUntil'], statusCode: 400);
		}

		return $filter->until(moment: self::dayEnd(raw: (string) $raw, moment: $moment));
	}//end withUntil()

	/**
	 * A bare date as an end bound means the end of that day, so its deletions are admitted.
	 *
	 * @param string            $raw    The sent value.
	 * @param DateTimeImmutable $moment The value read as a moment (midnight for a bare date).
	 *
	 * @return DateTimeImmutable The moment, moved to the last microsecond of the day for a bare date.
	 */
	private static function dayEnd(string $raw, DateTimeImmutable $moment): DateTimeImmutable {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
			return $moment->setTime(23, 59, 59, 999999);
		}

		return $moment;
	}//end dayEnd()

	/**
	 * The `deletedSince` moment: null when absent, false when it is not ISO 8601.
	 *
	 * @return DateTimeImmutable|null|false
	 */
	private function deletedSince(): DateTimeImmutable|null|false {
		$raw = $this->request->getParam('deletedSince');
		if (self::isAbsent(raw: $raw) === true) {
			return null;
		}

		if (self::isIsoDateTime(raw: $raw) === false) {
			return false;
		}

		return self::strictMoment(raw: $raw);
	}//end deletedSince()

	/**
	 * Whether a query parameter was left out: not sent, or sent empty.
	 *
	 * @param mixed $raw The raw parameter.
	 *
	 * @return bool True for null or ''.
	 */
	private static function isAbsent(mixed $raw): bool {
		return $raw === null || $raw === '';
	}//end isAbsent()

	/**
	 * Whether a raw value has the shape of an ISO 8601 date or date-time.
	 *
	 * @param mixed $raw The raw parameter.
	 *
	 * @return bool True for a string of that shape.
	 */
	private static function isIsoDateTime(mixed $raw): bool {
		$pattern = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

		return is_string($raw) === true && preg_match($pattern, $raw) === 1;
	}//end isIsoDateTime()

	/**
	 * The moment an ISO 8601 string names, or false when it does not parse or
	 * parses only with a warning (an overflowing day or hour).
	 *
	 * @param string $raw The date-time.
	 *
	 * @return DateTimeImmutable|false The moment, or false.
	 */
	private static function strictMoment(string $raw): DateTimeImmutable|false {
		try {
			$moment = new DateTimeImmutable($raw);
		} catch (\Exception $e) {
			return false;
		}

		$errors = DateTimeImmutable::getLastErrors();
		if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
			return false;
		}

		return $moment;
	}//end strictMoment()

	/**
	 * The id of the register or schema a filter names, null when absent, or a 404.
	 *
	 * @param string $parameter `register` or `schema`.
	 * @param bool   $scoped    Whether to resolve it as the caller (not an administrator).
	 *
	 * @return int|JSONResponse|null
	 */
	private function filterId(string $parameter, bool $scoped): int|JSONResponse|null {
		$raw = $this->request->getParam($parameter);
		if (self::isAbsent(raw: $raw) === true) {
			return null;
		}

		$notFound = new JSONResponse(data: ['error' => 'Unknown ' . $parameter, 'parameter' => $parameter], statusCode: 404);
		if (is_scalar($raw) === false) {
			return $notFound;
		}

		try {
			return $this->foundFilterId(parameter: $parameter, scoped: $scoped) ?? $notFound;
		} catch (DoesNotExistException $e) {
			return $notFound;
		}
	}//end filterId()

	/**
	 * The id of the register or schema the (present, scalar) filter parameter
	 * names, or null when there is no schema mapper to resolve a schema with.
	 *
	 * @param string $parameter `register` or `schema`.
	 * @param bool   $scoped    Whether to resolve it as the caller (not an administrator).
	 *
	 * @return int|null The id.
	 *
	 * @throws DoesNotExistException When the caller has no such register or schema.
	 */
	private function foundFilterId(string $parameter, bool $scoped): ?int {
		$id = (string)$this->request->getParam($parameter);
		if ($parameter === 'register') {
			return (int)$this->services->store->registerMapper->find(id: $id, _rbac: $scoped, _multitenancy: $scoped)->getId();
		}

		$schemas = $this->services->store->schemaMapper;
		if ($schemas === null) {
			return null;
		}

		return (int)$schemas->find(id: $id, _rbac: $scoped, _multitenancy: $scoped)->getId();
	}//end foundFilterId()
}//end class
