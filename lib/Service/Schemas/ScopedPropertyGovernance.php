<?php

/**
 * Who may add a scoped property, how many, and which ones nobody uses.
 *
 * Promoting one to an ordinary property is {@see ScopedPropertyPromoter}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The three things that keep a scoped property from becoming a free-for-all.
 *
 * 🔑 ADDING ONE IS A DECLARED ACTION GATED BY THE SCOPE, NOT BY THE ADMIN FLAG.
 * Gating on admin would mean either every team waits on an administrator, which
 * is the friction the feature exists to remove, or administrators are handed out
 * until the flag means nothing. The group that OWNS the scope is the group that
 * may add to it, which is the same answer the read rule gives, so a person
 * cannot create a field they would not then be allowed to see.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
class ScopedPropertyGovernance {

	/**
	 * The app config key holding the ceiling.
	 */
	public const CEILING_KEY = 'scoped_properties_per_scope';

	/**
	 * How many scoped properties one scope may hold before a new one is refused.
	 *
	 * A ceiling exists at all because the failure it prevents is silent: a
	 * register fills with fields nobody remembers asking for, every form gets
	 * longer, and no single addition is the one that did it.
	 */
	public const DEFAULT_CEILING = 25;

	/**
	 * The app config key holding the unused period, in days.
	 */
	public const UNUSED_DAYS_KEY = 'scoped_property_unused_days';

	/**
	 * How long a scoped property may hold no value before it reads as abandoned.
	 */
	public const DEFAULT_UNUSED_DAYS = 90;

	/**
	 * The refusal at the ceiling: scope, count, ceiling, property.
	 */
	private const MSG_CEILING = 'Scope \'%s\' already holds %d scoped properties, which is its ceiling of %d, so \'%s\' is refused. '
		. 'Raise the ceiling or retire a field the scope no longer uses.';

	/**
	 * The collaborators.
	 *
	 * @param IUserSession  $userSession  The caller.
	 * @param IGroupManager $groupManager Group membership.
	 * @param IAppConfig    $appConfig    The administered ceiling and period.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether the caller may add a property at this scope.
	 *
	 * 🔴 AN ADMINISTRATOR IS ADMITTED, AND THAT IS NOT THE SAME AS GATING ON
	 * THE ADMIN FLAG. The flag being sufficient is fine; the flag being
	 * REQUIRED is what this refuses, because it would send every team to an
	 * administrator for a field only they will use.
	 *
	 * @param string $scope The scope being added to.
	 *
	 * @return bool Whether the caller may add.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function mayAddAtScope(string $scope): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		if (AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user) === true) {
			return true;
		}

		return in_array($scope, $this->groupManager->getUserGroupIds($user), true);
	}//end mayAddAtScope()

	/**
	 * Refuse a caller who is outside the scope they are adding to.
	 *
	 * @param string $scope The scope.
	 * @param string $path  Where the property sits, for the message.
	 *
	 * @return void
	 *
	 * @throws ScopedPropertyException When the caller is outside the scope.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function assertMayAddAtScope(string $scope, string $path = ''): void {
		if ($this->mayAddAtScope(scope: $scope) === true) {
			return;
		}

		throw new ScopedPropertyException(
			sprintf(
				'Adding \'%s\' at scope \'%s\' is for members of that scope. '
				. 'A field only one team will use is theirs to add, and theirs alone to see.',
				$path,
				$scope
			)
		);
	}//end assertMayAddAtScope()

	/**
	 * The administered ceiling on scoped properties per scope.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function ceiling(): int {
		$configured = (int)$this->appConfig->getValueInt('openregister', self::CEILING_KEY, self::DEFAULT_CEILING);

		// A ceiling of zero or less would refuse every scoped property while
		// reading like "no limit", which is the most confusing possible value.
		return max(1, $configured);
	}//end ceiling()

	/**
	 * How many scoped properties one scope already holds, besides the given property.
	 *
	 * The field's own property is ignored, so an EDIT of an existing property is
	 * not counted twice; a field with an empty property name counts them all.
	 *
	 * @param Schema      $schema The schema.
	 * @param ScopedField $field  The scope to count, and the property to ignore.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function countAtScope(Schema $schema, ScopedField $field): int {
		$count = 0;
		foreach ($schema->getProperties() as $name => $property) {
			if ((string)$name !== $field->property && ScopedPropertyDeclaration::declaredScope(property: $property) === $field->scope) {
				$count++;
			}
		}

		return $count;
	}//end countAtScope()

	/**
	 * Refuse a scoped property that would sit above the ceiling.
	 *
	 * 🔑 THE REFUSAL NAMES THE CEILING. "Refused" alone sends the author to an
	 * administrator with nothing to say; the number tells them whether to ask
	 * for a higher one or to retire a field they no longer use, which is the
	 * decision the ceiling exists to force.
	 *
	 * @param Schema      $schema The schema being saved.
	 * @param ScopedField $field  The property being added and its scope.
	 *
	 * @return void
	 *
	 * @throws ScopedPropertyException When the scope is full.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function assertBelowCeiling(Schema $schema, ScopedField $field): void {
		$ceiling = $this->ceiling();
		$already = $this->countAtScope(schema: $schema, field: $field);

		if ($already < $ceiling) {
			return;
		}

		throw new ScopedPropertyException(sprintf(self::MSG_CEILING, $field->scope, $already, $ceiling, $field->property));
	}//end assertBelowCeiling()

	/**
	 * How long a scoped property may hold no value before it reads as abandoned.
	 *
	 * @return int The period, in days.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function unusedAfterDays(): int {
		return max(1, (int)$this->appConfig->getValueInt(
			'openregister',
			self::UNUSED_DAYS_KEY,
			self::DEFAULT_UNUSED_DAYS
		));
	}//end unusedAfterDays()

	/**
	 * The scoped properties of a schema that hold no value.
	 *
	 * 🔴 "NO VALUE WRITTEN" IS NOT THE SAME AS "NO OBJECTS", AND CONFLATING
	 * THEM WOULD REPORT EVERY FIELD OF AN EMPTY REGISTER AS ABANDONED. The
	 * caller passes the counts it measured, because counting values is a query
	 * over the objects table and this class does not own one; a class that both
	 * decides the rule and fetches the evidence tends to end up with two
	 * versions of the rule.
	 *
	 * A property with NO COUNT AT ALL is reported as unknown rather than
	 * unused. Absent evidence is not evidence of absence, and retiring a field
	 * on it would delete data somebody is relying on.
	 *
	 * @param Schema               $schema The schema.
	 * @param ScopedPropertyCensus $census How many values each property holds, and when that was read.
	 *
	 * @return array<int, array{property: string, scope: string, values: int|null, state: string}> The report.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function unusedReport(Schema $schema, ScopedPropertyCensus $census): array {
		$report = [];

		foreach ($schema->getProperties() as $name => $property) {
			$scope = ScopedPropertyDeclaration::declaredScope(property: $property);
			if ($scope === null || $scope === '') {
				continue;
			}

			$field    = new ScopedField(property: (string)$name, scope: $scope);
			$report[] = self::usageRow(field: $field, counts: $census->counts) + [
				'unusedAfterDays' => $this->unusedAfterDays(),
				'asOf'            => $census->asOf->format('c'),
			];
		}

		return $report;
	}//end unusedReport()

	/**
	 * What the counts say about one scoped property.
	 *
	 * @param ScopedField        $field  The property and its trimmed scope.
	 * @param array<string, int> $counts How many values each property holds.
	 *
	 * @return array{property: string, scope: string, values: int|null, state: string} The row.
	 */
	private static function usageRow(ScopedField $field, array $counts): array {
		$key = $field->property;
		$row = ['property' => $key, 'scope' => $field->scope, 'values' => null, 'state' => 'unknown'];
		if (array_key_exists($key, $counts) === false) {
			return $row;
		}

		$row['values'] = (int)$counts[$key];
		$row['state']  = 'in use';
		if ($row['values'] === 0) {
			$row['state'] = 'unused';
		}

		return $row;
	}//end usageRow()
}//end class
