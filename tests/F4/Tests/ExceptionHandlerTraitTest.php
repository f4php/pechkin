<?php

declare(strict_types=1);

namespace F4\Tests;

use Closure;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use F4\Pechkin\{
    Bot,
    Flow,
    On,
};
use PHPUnit\Framework\TestCase;

final class ExceptionHandlerTraitTest extends TestCase
{
    public function testGetExceptionHandlersReturnsAllByClassInRegistrationOrder(): void
    {
        $on = On::default(static fn () => null)
            ->onException(RuntimeException::class, static fn () => null)
            ->onException(LogicException::class, static fn () => null);

        $handlers = $on->getExceptionHandlers();

        $this->assertSame([RuntimeException::class, LogicException::class], array_keys($handlers));
        $this->assertContainsOnlyInstancesOf(Closure::class, $handlers);
    }

    public function testGetExceptionHandlerReturnsTheHandlerForExactlyThatClass(): void
    {
        $on = On::default(static fn () => null)
            ->onException(RuntimeException::class, static fn (): string => 'runtime');

        $this->assertSame('runtime', $on->getExceptionHandler(RuntimeException::class)());
    }

    public function testGetExceptionHandlerReturnsNullForAnotherClass(): void
    {
        $on = On::default(static fn () => null)
            ->onException(RuntimeException::class, static fn () => null);

        // A subclass is not looked up through its parent: the lookup is by exact class
        $this->assertNull($on->getExceptionHandler(InvalidArgumentException::class));
        $this->assertNull($on->getExceptionHandler(LogicException::class));
    }

    public function testBotAndFlowExposeBothGetters(): void
    {
        $bot = new Bot('123:test')->onException(RuntimeException::class, static fn () => null);
        $flow = Flow::when(static fn (): bool => true)->onException(RuntimeException::class, static fn () => null);

        foreach ([$bot, $flow] as $routable) {
            $this->assertNotNull($routable->getExceptionHandler(RuntimeException::class));
            $this->assertCount(1, $routable->getExceptionHandlers());
        }
    }
}
