<?php

/**
 * OpenRegister department matrix scopes: a schema's department matrix compiled to rules for a caller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use Closure;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\DeclaredActions;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixCompiler;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixPersonValues;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;
use OCA\OpenRegister\Service\Rbac\MatrixRowsFromApps;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Compiles a schema's department matrix into authorization rules for one caller,
 * with the rows apps contribute at check time, and previews it for a user.
 *
 * Moved out of PermissionHandler without a behaviour change (#23744). The
 * caller's groups come in as a closure, so they are only looked up when the
 * schema declares a matrix.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class DepartmentMatrixScopes {
	/**
	 * Reads the caller's values from a person schema; built on first use.
	 *
	 * @var DepartmentMatrixPersonValues|null
	 */
	private ?DepartmentMatrixPersonValues $personValues = null;

	/**
	 * Collects the matrix rows apps contribute; built on first use.
	 *
	 * @var MatrixRowsFromApps|null
	 */
	private ?MatrixRowsFromApps $rowsFromApps = null;

	/**
	 * Constructor.
	 *
	 * @param PermissionDataServices $data       Mappers, container and logger.
	 * @param IEventDispatcher|null  $dispatcher Asks apps for their matrix rows.
	 */
	public function __construct(
		private readonly PermissionDataServices $data,
		private readonly ?IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * The authorization block with its department matrix compiled into rules, or
	 * the block as it is when it declares no matrix or the matrix cannot compile.
	 *
	 * @param array|null                   $authorization The schema's authorization block.
	 * @param Schema                       $schema        The schema.
	 * @param Closure(): ?string             $caller        The caller, resolved only when a matrix is declared.
	 * @param Closure(?string): list<string> $groupsOf      The caller's groups.
	 *
	 * @return array|null The block.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function compile(?array $authorization, Schema $schema, Closure $caller, Closure $groupsOf): ?array {
		$matrix = ($authorization[DepartmentMatrixCompiler::KEY] ?? null);
		if (is_array($matrix) === false) {
			return $authorization;
		}

		try {
			$compiler = new DepartmentMatrixCompiler(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration()));
			$matrix   = $this->rowsFromApps()->withAppRows(schema: $schema, matrix: $matrix);
			$compiled = $compiler->compile(matrix: $matrix, ownValues: $this->ownValues(matrix: $matrix, userId: $caller(), groupsOf: $groupsOf));
			return $compiler->merge(authorization: $authorization, compiled: $compiled);
		} catch (\Throwable $e) {
			$this->logCompileFailure(error: $e);
			return $authorization;
		}
	}//end compile()

	/**
	 * The values a user holds under a schema's matrix and the scopes they compile to.
	 *
	 * @param Schema                         $schema   The schema.
	 * @param string                         $userId   The user.
	 * @param Closure(?string): list<string> $groupsOf The user's groups.
	 *
	 * @return array{values: list<string>, scopes: array} The preview.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function preview(Schema $schema, string $userId, Closure $groupsOf): array {
		$matrix = ($schema->getAuthorization()[DepartmentMatrixCompiler::KEY] ?? null);
		if (is_array($matrix) === false) {
			return ['values' => [], 'scopes' => []];
		}

		$compiler = new DepartmentMatrixCompiler(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration()));
		$matrix   = $this->rowsFromApps()->withAppRows(schema: $schema, matrix: $matrix);
		$values   = $this->ownValues(matrix: $matrix, userId: $userId, groupsOf: $groupsOf);

		return ['values' => $values, 'scopes' => $compiler->compile(matrix: $matrix, ownValues: $values)];
	}//end preview()

	/**
	 * The collector of the matrix rows apps contribute.
	 *
	 * @return MatrixRowsFromApps The collector.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function rowsFromApps(): MatrixRowsFromApps {
		$this->rowsFromApps ??= new MatrixRowsFromApps(
			dispatcher: $this->dispatcher,
			validator: new DepartmentMatrixValidator(),
			logger: $this->data->logger
		);

		return $this->rowsFromApps;
	}//end rowsFromApps()

	/**
	 * The caller's own values: from their groups, and from the person schema when one is declared.
	 *
	 * @param array                          $matrix   The matrix.
	 * @param string|null                    $userId   The caller.
	 * @param Closure(?string): list<string> $groupsOf The caller's groups.
	 *
	 * @return list<string> The values.
	 */
	private function ownValues(array $matrix, ?string $userId, Closure $groupsOf): array {
		$source = self::userSource(matrix: $matrix);

		// Both sources may be declared; the caller's own values are the
		// union. The person source is read only when it is declared.
		$ownValues = (new DepartmentMatrixCompiler())->valuesFromGroups(source: $source, userGroups: $groupsOf($userId));
		if (trim((string)($source['schema'] ?? '')) !== '') {
			$ownValues = array_values(
				array_unique(array_merge($ownValues, $this->personValues()->valuesFor(source: $source, userId: $userId)))
			);
		}

		return array_values($ownValues);
	}//end ownValues()

	/**
	 * The matrix's `userSource`, or null when it declares none.
	 *
	 * @param array $matrix The matrix.
	 *
	 * @return array|null The source.
	 */
	private static function userSource(array $matrix): ?array {
		$source = $matrix['userSource'] ?? null;
		if (is_array($source) === false) {
			return null;
		}

		return $source;
	}//end userSource()

	/**
	 * The reader of a caller's values from a person schema.
	 *
	 * @return DepartmentMatrixPersonValues The reader.
	 */
	private function personValues(): DepartmentMatrixPersonValues {
		$this->personValues ??= new DepartmentMatrixPersonValues(
			schemas: $this->data->schemaMapper,
			registers: $this->data->container->get(RegisterMapperInterface::class),
			objects: $this->data->objectEntityMapper,
			logger: $this->data->logger
		);

		return $this->personValues;
	}//end personValues()

	/**
	 * Log a matrix that could not compile; the schema keeps its own rules.
	 *
	 * @param \Throwable $error The failure.
	 *
	 * @return void
	 */
	private function logCompileFailure(\Throwable $error): void {
		$this->data->logger->error(
			message: '[PermissionHandler] Could not compile a department matrix; the schema keeps its own rules',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
	}//end logCompileFailure()
}//end class
