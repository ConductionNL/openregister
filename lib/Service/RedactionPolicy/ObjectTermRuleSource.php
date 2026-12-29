<?php

/**
 * OpenRegister ObjectTermRuleSource: the termRule objects of the redaction-policy register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Reads the termRule objects through the object service, so the caller's
 * organisation and read rights apply as on any other object read.
 *
 * A failed read is not answered with an empty list: an empty policy would
 * release every term on the always list. The exception reaches the caller,
 * and PolicyIndexCache keeps no index, so the next use reads again.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
class ObjectTermRuleSource implements TermRuleSourceInterface, DetectionPatternSourceInterface, RedactionProfileSourceInterface {

	/**
	 * Slug of the redaction-policy register.
	 *
	 * @var string
	 */
	public const REGISTER = 'redaction-policy';

	/**
	 * Slug of the termRule schema.
	 *
	 * @var string
	 */
	public const SCHEMA = 'termRule';

	/**
	 * Slug of the detectionPattern schema.
	 *
	 * @var string
	 */
	public const PATTERN_SCHEMA = 'detectionPattern';

	/**
	 * Slug of the redactionProfile schema.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	public const PROFILE_SCHEMA = 'redactionProfile';

	/**
	 * The objects read per page.
	 *
	 * @var int
	 */
	private const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The object read path (RBAC and tenant scoped).
	 */
	public function __construct(private readonly ObjectOperationsInterface $objectService) {
	}//end __construct()

	/**
	 * Every termRule object of the caller's organisation, page by page, as arrays with their `@self`.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	#[\Override]
	public function termRuleObjects(): array {
		return $this->objectsOf(schema: self::SCHEMA);
	}//end termRuleObjects()

	/**
	 * Every detectionPattern object of the register, read the same way as the term rules.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 */
	#[\Override]
	public function detectionPatternObjects(): array {
		return $this->objectsOf(schema: self::PATTERN_SCHEMA);
	}//end detectionPatternObjects()

	/**
	 * Every redactionProfile object, read with the caller's rights.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	#[\Override]
	public function redactionProfileObjects(): array {
		return $this->objectsOf(schema: self::PROFILE_SCHEMA);
	}//end redactionProfileObjects()

	/**
	 * Every object of one schema of the register, page by page.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectsOf(string $schema): array {
		$objects = [];
		$offset  = 0;
		do {
			$page     = $this->objectService->findAll($this->pageQuery(schema: $schema, offset: $offset));
			$objects  = array_merge($objects, self::rowsOf(page: $page));
			$offset  += self::PAGE;
			$fullPage = count($page) === self::PAGE;
		} while ($fullPage === true);

		return $objects;
	}//end objectsOf()

	/**
	 * The query for one page of a schema's objects in the policy register.
	 *
	 * @param string $schema The schema slug.
	 * @param int    $offset Where the page starts.
	 *
	 * @return array{filters: array{register: string, schema: string}, limit: int, offset: int} The query.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	private function pageQuery(string $schema, int $offset): array {
		return [
			'filters' => ['register' => self::REGISTER, 'schema' => $schema],
			'limit'   => self::PAGE,
			'offset'  => $offset,
		];
	}//end pageQuery()

	/**
	 * The objects of one page as arrays, leaving out what is not an object.
	 *
	 * @param array<int, mixed> $page The page as findAll returns it.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	private static function rowsOf(array $page): array {
		$rows = [];
		foreach ($page as $object) {
			$row = self::asArray(object: $object);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * An object as the array the index reads, or null for anything else.
	 *
	 * @param mixed $object An entry of a findAll() page.
	 *
	 * @return array<string, mixed>|null The object with its `@self`.
	 */
	private static function asArray(mixed $object): ?array {
		if ($object instanceof ObjectEntity) {
			return $object->jsonSerialize();
		}

		if (is_array($object) === true) {
			return $object;
		}

		return null;
	}//end asArray()
}//end class
