<?php

/**
 * Unit tests for BulkActionRegistrationListener.
 *
 * The listener answers the bulk-action registration event by registering the
 * built-in actions, so a bulk job can name them. It registers every action it
 * was given, leaves out the optional ones the container did not provide, and
 * keeps going when one registration fails.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\BulkAction\ApplyRuleActionInterface;
use OCA\OpenRegister\BulkAction\AssignActionInterface;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\BulkAction\RestorePriorValuesActionInterface;
use OCA\OpenRegister\BulkAction\RunActionActionInterface;
use OCA\OpenRegister\BulkAction\SelectionExportActionInterface;
use OCA\OpenRegister\BulkAction\SetPropertiesActionInterface;
use OCA\OpenRegister\BulkAction\TransitionActionInterface;
use OCA\OpenRegister\Event\BulkActionRegistrationEvent;
use OCA\OpenRegister\Kernel\Contracts\Processes\WholeSetExportActionInterface;
use OCA\OpenRegister\Listener\BulkActionRegistrationListener;
use OCA\OpenRegister\Listener\Support\BulkEditActions;
use OCA\OpenRegister\Listener\Support\BulkSetActions;
use OCA\OpenRegister\Service\BulkActionRegistryInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Checks which built-in actions reach the registry, and in which order.
 */
class BulkActionRegistrationListenerTest extends TestCase
{

    /**
     * Ids the registry received, in order.
     *
     * @var string[]
     */
    private array $registered = [];


    /**
     * Makes a built-in action mock of the given interface with the given id.
     *
     * @param class-string<BulkActionInterface> $interface The action interface.
     * @param string                            $id        The action id.
     *
     * @return BulkActionInterface
     */
    private function action(string $interface, string $id): BulkActionInterface
    {
        $action = $this->createMock($interface);
        $action->method('getId')->willReturn($id);

        return $action;

    }//end action()


    /**
     * Makes an event whose registry records the ids it receives.
     *
     * @param string|null $failOn An id whose registration throws.
     *
     * @return BulkActionRegistrationEvent
     */
    private function event(?string $failOn=null): BulkActionRegistrationEvent
    {
        $registry = $this->createMock(BulkActionRegistryInterface::class);
        $registry->method('register')->willReturnCallback(
            function (BulkActionInterface $action) use ($failOn): void {
                if ($action->getId() === $failOn) {
                    throw new \RuntimeException('duplicate id '.$failOn);
                }

                $this->registered[] = $action->getId();
            }
        );

        return new BulkActionRegistrationEvent(registry: $registry);

    }//end event()


    /**
     * Makes the listener with all built-ins, or without the optional ones.
     *
     * @param bool            $withOptional Whether transition and selection export exist.
     * @param LoggerInterface $logger       The logger.
     *
     * @return BulkActionRegistrationListener
     */
    private function listener(bool $withOptional, LoggerInterface $logger): BulkActionRegistrationListener
    {
        $editing = new BulkEditActions(
            setProperties: $this->action(SetPropertiesActionInterface::class, 'set-properties'),
            assign: $this->action(AssignActionInterface::class, 'assign'),
            applyRule: $this->action(ApplyRuleActionInterface::class, 'apply-rule'),
            transition: $withOptional === true ? $this->action(TransitionActionInterface::class, 'transition') : null,
        );
        $sets    = new BulkSetActions(
            exportWholeSet: $this->action(WholeSetExportActionInterface::class, 'export-whole-set'),
            restore: $this->action(RestorePriorValuesActionInterface::class, 'restore'),
            runAction: $this->action(RunActionActionInterface::class, 'run-action'),
            exportSelection: $withOptional === true ? $this->action(SelectionExportActionInterface::class, 'export-selection') : null,
        );

        return new BulkActionRegistrationListener(editing: $editing, sets: $sets, logger: $logger);

    }//end listener()


    /**
     * Every built-in action is registered once, in the listener's order.
     *
     * @return void
     */
    public function testRegistersEveryBuiltInInOrder(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $this->listener(withOptional: true, logger: $logger)->handle($this->event());

        $this->assertSame(
            ['set-properties', 'assign', 'apply-rule', 'export-whole-set', 'export-selection', 'restore', 'run-action', 'transition'],
            $this->registered
        );

    }//end testRegistersEveryBuiltInInOrder()


    /**
     * The optional actions the container did not provide are left out, not registered as null.
     *
     * @return void
     */
    public function testLeavesOutMissingOptionalActions(): void
    {
        $this->listener(withOptional: false, logger: $this->createMock(LoggerInterface::class))->handle($this->event());

        $this->assertSame(
            ['set-properties', 'assign', 'apply-rule', 'export-whole-set', 'restore', 'run-action'],
            $this->registered
        );

    }//end testLeavesOutMissingOptionalActions()


    /**
     * A registration that throws is logged with the action id, and the rest still register.
     *
     * @return void
     */
    public function testFailedRegistrationIsLoggedAndTheRestContinue(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            '[BulkActionRegistration] Could not register a built-in action',
            ['action' => 'assign', 'error' => 'duplicate id assign']
        );

        $this->listener(withOptional: true, logger: $logger)->handle($this->event(failOn: 'assign'));

        $this->assertSame(
            ['set-properties', 'apply-rule', 'export-whole-set', 'export-selection', 'restore', 'run-action', 'transition'],
            $this->registered
        );

    }//end testFailedRegistrationIsLoggedAndTheRestContinue()


    /**
     * Any other event is ignored.
     *
     * @return void
     */
    public function testIgnoresOtherEvents(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $this->listener(withOptional: true, logger: $logger)->handle(new Event());

        $this->assertSame([], $this->registered);

    }//end testIgnoresOtherEvents()


}//end class
