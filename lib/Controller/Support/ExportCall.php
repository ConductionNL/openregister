<?php

/**
 * One export call: the request it came in on and the caller, if any.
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
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IRequest;
use OCP\IUser;

/**
 * The request and caller of one export: its filters, format and what it exports.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportCall {

	/**
	 * Constructor.
	 *
	 * @param IRequest   $request The request: filters and format.
	 * @param IUser|null $user    The caller; none means the public path.
	 */
	public function __construct(
		private readonly IRequest $request,
		public readonly ?IUser $user,
	) {
	}//end __construct()

	/**
	 * Whether the public principal exports: there is no session.
	 *
	 * @return bool True without a caller.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function isPublic(): bool {
		return ($this->user === null);
	}//end isPublic()

	/**
	 * The caller's user id, or an empty string on the public path.
	 *
	 * @return string The actor.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function actor(): string {
		return (string)($this->user?->getUID() ?? '');
	}//end actor()

	/**
	 * The requested format: `format`, else the older `type`, else excel.
	 *
	 * @return mixed The format as requested.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function format(): mixed {
		return $this->request->getParam(key: 'format') ?? $this->request->getParam(key: 'type', default: 'excel');
	}//end format()

	/**
	 * The URI the request came in on, for the paging headers.
	 *
	 * @return string The request URI.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function requestUri(): string {
		return $this->request->getRequestUri();
	}//end requestUri()

	/**
	 * What the object service resolved, as an export, or null when the register or schema is missing.
	 *
	 * The register and schema setRegister()/setSchema() resolved are reused, never re-resolved:
	 * a global slug lookup could name the file after another app's schema.
	 *
	 * @param ObjectOperationsInterface $objectService The object service, register and schema set.
	 *
	 * @return ObjectExport|null The export, or null.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function resolve(ObjectOperationsInterface $objectService): ?ObjectExport {
		$registerEntity = $objectService->getCurrentRegisterEntity();
		$schemaEntity   = $objectService->getCurrentSchemaEntity();
		if ($registerEntity === null || $schemaEntity === null) {
			return null;
		}

		return new ObjectExport(
			register: $registerEntity,
			schema: $schemaEntity,
			filters: $this->filters(),
			filenameBase: self::filenameBase(register: $registerEntity, schema: $schemaEntity)
		);
	}//end resolve()

	/**
	 * The request parameters as export filters, without the route name.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private function filters(): array {
		$filters = $this->request->getParams();
		unset($filters['_route']);
		return $filters;
	}//end filters()

	/**
	 * The file name without extension: register slug, schema slug and the time.
	 *
	 * @param Register $register The register exported.
	 * @param Schema   $schema   The schema exported.
	 *
	 * @return string The base name.
	 */
	private static function filenameBase(Register $register, Schema $schema): string {
		return sprintf(
			'%s_%s_%s',
			$register->getSlug() ?? 'register',
			$schema->getSlug() ?? 'schema',
			(new DateTime())->format('Y-m-d_His')
		);
	}//end filenameBase()
}//end class
