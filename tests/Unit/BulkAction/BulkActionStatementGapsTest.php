<?php

/**
 * Bulk action branches no other test executes: a schema that cannot be read,
 * a profile that is gone, a profile whose name has no letters, inputs that are
 * not an object, and an export file that stays locked.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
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

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

use InvalidArgumentException;
use OCA\OpenRegister\BulkAction\ApplyRuleAction;
use OCA\OpenRegister\BulkAction\BulkObjectAccess;
use OCA\OpenRegister\BulkAction\BulkStep;
use OCA\OpenRegister\BulkAction\ExportFileAppender;
use OCA\OpenRegister\BulkAction\ExportSelectionAction;
use OCA\OpenRegister\BulkAction\ExportWholeSetAction;
use OCA\OpenRegister\BulkAction\WholeSetExportReads;
use OCA\OpenRegister\BulkAction\WholeSetExportWrites;
use OCA\OpenRegister\BulkAction\RunActionAction;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Export\ExportAuditRecorder;
use OCA\OpenRegister\Service\Export\ExportProfileService;
use OCA\OpenRegister\Service\Export\ExportProfileWriter;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunnerInterface;
use OCA\OpenRegister\Service\Rules\ApplyRuleServices;
use OCA\OpenRegister\Service\Rules\RuleInventoryServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

final class BulkActionStatementGapsTest extends TestCase {

	/**
	 * The user a job runs as.
	 *
	 * @return IUser
	 */
	private function actor(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('eigenaar-1');

		return $user;
	}//end actor()

	/**
	 * Object zaak-1 on register 7, schema 19.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setRegister('7');
		$object->setSchema('19');
		$object->setObject(['zaaknummer' => 'Z-001']);

		return $object;
	}//end object()

	/**
	 * An apply-rule action whose schema lookup fails.
	 *
	 * @param RuleInventoryServiceInterface $inventory The rule inventory.
	 *
	 * @return ApplyRuleAction
	 */
	private function applyRuleWithUnreadableSchema(RuleInventoryServiceInterface $inventory): ApplyRuleAction {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('schema gone'));

		return new ApplyRuleAction(
			new ApplyRuleServices($inventory, $this->createMock(CalculationEvaluatorInterface::class)),
			new BulkObjectAccess($this->createMock(ObjectOperationsInterface::class), $schemas, new NullLogger())
		);
	}//end applyRuleWithUnreadableSchema()

	public function testAnUnreadableSchemaDeclaresNoRuleWhenTheJobIsCreated(): void {
		$inventory = $this->createMock(RuleInventoryServiceInterface::class);
		$inventory->expects(self::never())->method('find');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Schema "orders" declares no rule "r-1".');

		$this->applyRuleWithUnreadableSchema($inventory)->validateParameters(['schema' => 'orders', 'ruleId' => 'r-1']);
	}//end testAnUnreadableSchemaDeclaresNoRuleWhenTheJobIsCreated()

	public function testAnUnreadableSchemaFailsTheMemberAsARuleNoLongerDeclared(): void {
		$inventory = $this->createMock(RuleInventoryServiceInterface::class);
		$inventory->expects(self::never())->method('find');

		$result = $this->applyRuleWithUnreadableSchema($inventory)->apply(
			step: new BulkStep(object: $this->object(), parameters: ['schema' => 'orders', 'ruleId' => 'r-1'], commit: true, actor: null)
		);

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The rule "r-1" is no longer declared.', $result->getReason());
	}//end testAnUnreadableSchemaFailsTheMemberAsARuleNoLongerDeclared()

	public function testRunActionRefusesInputsThatAreNotAnObject(): void {
		$action = new RunActionAction(
			$this->createMock(ObjectActionRunnerInterface::class),
			new BulkObjectAccess($this->createMock(ObjectOperationsInterface::class), $this->createMock(SchemaMapperInterface::class), new NullLogger())
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The action ' . RunActionAction::ID . ' needs "inputs" as an object.');

		$action->validateParameters(['action' => 'approve', 'inputs' => 'yes']);
	}//end testRunActionRefusesInputsThatAreNotAnObject()

	public function testRunActionAcceptsAnActionWithoutInputs(): void {
		$action = new RunActionAction(
			$this->createMock(ObjectActionRunnerInterface::class),
			new BulkObjectAccess($this->createMock(ObjectOperationsInterface::class), $this->createMock(SchemaMapperInterface::class), new NullLogger())
		);

		$action->validateParameters(['action' => 'approve']);
		$action->validateParameters(['action' => 'approve', 'inputs' => ['reason' => 'ok']]);

		$this->addToAssertionCount(1);
	}//end testRunActionAcceptsAnActionWithoutInputs()

	/**
	 * A whole-set action over the given doubles.
	 *
	 * @param ExportProfileService $profiles   The profile service.
	 * @param ExportProfileWriter  $writer     The writer.
	 * @param ExportRightService   $rights     The export right.
	 * @param IRootFolder          $rootFolder The root folder.
	 *
	 * @return ExportWholeSetAction
	 */
	private function wholeSet(
		ExportProfileService $profiles,
		ExportProfileWriter $writer,
		ExportRightService $rights,
		IRootFolder $rootFolder
	): ExportWholeSetAction {
		return new ExportWholeSetAction(
			new WholeSetExportReads($profiles, $this->createMock(SchemaMapper::class), $rights),
			new WholeSetExportWrites($writer, $this->createMock(ExportAuditRecorder::class), $rootFolder)
		);
	}//end wholeSet()

	public function testAWholeSetJobNamingAProfileThatIsGoneIsRefused(): void {
		$profiles = $this->createMock(ExportProfileService::class);
		$profiles->method('find')->with(42)->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Export profile 42 does not exist.');

		$this->wholeSet(
			$profiles,
			$this->createMock(ExportProfileWriter::class),
			$this->createMock(ExportRightService::class),
			$this->createMock(IRootFolder::class)
		)->validateParameters(['profileId' => '42']);
	}//end testAWholeSetJobNamingAProfileThatIsGoneIsRefused()

	public function testAProfileNameWithoutLettersOpensAFileNamedExport(): void {
		$profile = new ExportProfile();
		$profile->setName('*** ***');
		$profile->setWholeSet(true);
		$profile->setFields((string)json_encode(['zaaknummer']));
		$profile->setValueMode(ExportProfile::MODE_STORED);
		$profiles = $this->createMock(ExportProfileService::class);
		$profiles->method('find')->willReturn($profile);

		$rights = $this->createMock(ExportRightService::class);
		$rights->method('refusalForUid')->willReturn(null);
		$writer = $this->createMock(ExportProfileWriter::class);
		$writer->method('csvLineFor')->willReturn("\"Z-001\"\n");
		$writer->method('csvOpeningFor')->willReturn("\"zaaknummer\"\n");

		$path = (string)tempnam(sys_get_temp_dir(), 'wholeset');
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnCallback(static fn () => fopen($path, 'a'));

		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->with('export_schema-19.csv')->willReturn(false);
		$exports->expects(self::once())->method('newFile')->with('export_schema-19.csv', "\"zaaknummer\"\n");
		$exports->method('get')->with('export_schema-19.csv')->willReturn($file);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($exports);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('eigenaar-1')->willReturn($userFolder);

		$result = $this->wholeSet($profiles, $writer, $rights, $rootFolder)->apply(
			step: new BulkStep(object: $this->object(), parameters: ['profileId' => 42], commit: true, actor: $this->actor())
		);

		self::assertSame(BulkJobMember::OUTCOME_APPLIED, $result->getOutcome());
		self::assertSame("\"Z-001\"\n", (string)file_get_contents($path));
		unlink($path);
	}//end testAProfileNameWithoutLettersOpensAFileNamedExport()

	public function testAnExportFileThatStaysLockedFailsTheRowAfterEveryAttempt(): void {
		$writer = $this->createMock(ExportProfileWriter::class);
		$writer->method('csvLineFor')->willReturn("\"zaak-1\"\n");
		$rights = $this->createMock(ExportRightService::class);
		$rights->method('refusalForUid')->willReturn(null);

		$file = $this->createMock(File::class);
		$file->expects(self::exactly(20))->method('fopen')
			->willThrowException(new LockedException('Exports/tables-zaken.csv'));
		$exports = $this->createMock(Folder::class);
		$exports->method('nodeExists')->willReturn(true);
		$exports->method('get')->willReturn($file);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($exports);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		$result = (new ExportSelectionAction($writer, $rights, $this->createMock(SchemaMapper::class), new ExportFileAppender($rootFolder, $writer)))->apply(
			step: new BulkStep(object: $this->object(), parameters: ['fileName' => 'tables-zaken'], commit: true, actor: $this->actor())
		);

		self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
		self::assertSame('The row could not be written: "Exports/tables-zaken.csv" is locked', $result->getReason());
	}//end testAnExportFileThatStaysLockedFailsTheRowAfterEveryAttempt()
}//end class
