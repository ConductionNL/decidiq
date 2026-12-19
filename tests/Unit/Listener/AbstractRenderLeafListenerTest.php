<?php

/**
 * Unit tests for AbstractRenderLeafListener: the shared handle() of the
 * render-leaf listeners (other events ignored, the load strategy declared
 * when OpenRegister knows it, a failing leaf logged and skipped).
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leaf-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Listener\AbstractRenderLeafListener;
use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCP\EventDispatcher\Event;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class AbstractRenderLeafListenerTest extends TestCase {

	/**
	 * Any other event is ignored: no descriptor is built.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$listener = $this->listener(logger: $this->createMock(LoggerInterface::class));
		$listener->handle(new Event());
		$this->assertSame([], $listener->asked);
	}//end testOtherEventsAreIgnored()

	/**
	 * The leaf declares that decidiq loads it through its own script, and a failing descriptor is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingLeafIsLoggedAndSkipped(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Decidiq could not register the test-leaf leaf: no descriptor',
			$this->callback(static fn (array $context): bool => $context['exception'] instanceof RuntimeException)
		);
		$listener = $this->listener(logger: $logger);
		$event    = new RegisterLeafProvidersEvent();

		$listener->handle($event);

		$this->assertSame([['loadStrategy' => LeafDescriptor::LOADS_VIA_OWN_SCRIPT]], $listener->asked);
		$this->assertSame([], $event->getLeaves());
	}//end testAFailingLeafIsLoggedAndSkipped()

	/**
	 * A listener whose descriptor records what it was asked and then fails.
	 *
	 * @param LoggerInterface $logger The logger
	 *
	 * @return object
	 */
	private function listener(LoggerInterface $logger): object {
		return new class($this->createMock(IL10N::class), $logger) extends AbstractRenderLeafListener {
			public const LEAF_ID = 'test-leaf';

			/**
			 * @var list<array<string, mixed>>
			 */
			public array $asked = [];

			/**
			 * @param array<string, mixed> $optional Optional descriptor arguments
			 */
			protected function descriptor(array $optional): LeafDescriptor {
				$this->asked[] = $optional;
				throw new RuntimeException('no descriptor');
			}
		};
	}//end listener()
}//end class
