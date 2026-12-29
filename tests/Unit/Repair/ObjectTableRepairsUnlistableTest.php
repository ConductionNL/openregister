<?php

/**
 * The object-table repair steps when the tables cannot be listed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Repair\AddUniqueUuidIndex;
use OCA\OpenRegister\Repair\AdoptOrganisationlessRows;
use OCA\OpenRegister\Repair\Support\OrganisationlessRowTargets;
use OCA\OpenRegister\Repair\Support\UniqueUuidIndexTargets;
use OCA\OpenRegister\Service\Object\UniqueUuidIndex;
use OCA\OpenRegister\Service\Organisation\OrganisationlessRowAdoption;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tables that cannot be listed are one warning, and nothing else is touched; the upgrade goes on.
 */
final class ObjectTableRepairsUnlistableTest extends TestCase {
	/**
	 * @return array<string, array{string}>
	 */
	public static function steps(): array {
		return ['unique uuid index' => [AddUniqueUuidIndex::class], 'organisationless rows' => [AdoptOrganisationlessRows::class]];
	}

	#[DataProvider('steps')]
	public function testTablesThatCannotBeListedAreOneWarning(string $class): void {
		$selection = $this->createMock(MagicTableSelection::class);
		$selection->method('registers')->willThrowException(new RuntimeException('registers table missing'));
		$selection->expects(self::never())->method('tables');

		$worker = $class === AddUniqueUuidIndex::class
			? $this->createMock(UniqueUuidIndex::class)
			: $this->createMock(OrganisationlessRowAdoption::class);

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning')->with('Could not list the object tables: registers table missing');
		$output->expects(self::never())->method('info');

		/** @var IRepairStep $step */
		$pair = $class === AddUniqueUuidIndex::class
			? new UniqueUuidIndexTargets($selection, $worker)
			: new OrganisationlessRowTargets($selection, $worker);
		$step = new $class($pair, $this->createMock(LoggerInterface::class));
		$step->run($output);
	}
}
