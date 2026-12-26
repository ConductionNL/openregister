<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Support;

use LogicException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRulesInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCA\OpenRegister\Service\SchemaProperty;
use Psr\Log\LoggerInterface;

/**
 * The property access port as a board grouping uses it: only the summary check, the real one.
 *
 * PropertyRbacHandler::maySummariseValues() asks the same RbacRuleChecks::aggregateVisibility()
 * over itself, so a test runs that check over the read rule it hands in here (or, with none,
 * the fail-closed answer for a governed property). Every other method refuses to be called.
 */
final class SummaryOnlyPropertyAccess implements PropertyAccessInterface {
	public function __construct(
		private readonly ?PropertyRbacHandlerInterface $rbac = null,
		private readonly ?LoggerInterface $logger = null,
	) {
	}

	public function canReadProperty(SchemaProperty $property, PropertyAccessRequest $request): bool {
		throw new LogicException('Not used by the board grouping.');
	}

	public function filterReadableProperties(Schema $schema, array $object): array {
		throw new LogicException('Not used by the board grouping.');
	}

	public function unauthorizedWrites(Schema $schema, PropertyWrite $write): array {
		throw new LogicException('Not used by the board grouping.');
	}

	public function stripWriteOnlyProperties(Schema $schema, array $object): array {
		throw new LogicException('Not used by the board grouping.');
	}

	public function stripWriteOnlyChanges(Schema $schema, array $changed): array {
		throw new LogicException('Not used by the board grouping.');
	}

	public function storedWriteOnlyChanges(Schema $schema, array $changed): array {
		throw new LogicException('Not used by the board grouping.');
	}

	public function stateFieldRulesFor(Schema $schema, array $object): StateFieldRulesInterface {
		throw new LogicException('Not used by the board grouping.');
	}

	public function maySummariseValues(?Schema $schema, string $property): bool {
		return RbacRuleChecks::aggregateVisibility(rbac: $this->rbac, logger: $this->logger)->maySummariseValues(schema: $schema, property: $property);
	}
}
