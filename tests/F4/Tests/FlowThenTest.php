<?php

declare(strict_types=1);

namespace F4\Tests;

use F4\Pechkin\{
    Bot,
    Client,
    Context,
    Flow,
    On,
    When,
    DataType\Update,
};
use PHPUnit\Framework\TestCase;

/**
 * then() callbacks run exactly once, for a flow as for a handler:
 * AbstractRoutable::invoke() applies them, and Flow's own handler only dispatches.
 */
final class FlowThenTest extends TestCase
{
    private static function context(): Context
    {
        return new Context(
            client: new Client('123:test'),
            update: Update::fromArray([
                'update_id' => 1,
                'message' => [
                    'message_id' => 1,
                    'date' => 1765101600,
                    'chat' => ['id' => 42, 'type' => 'private'],
                    'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Ada'],
                    'text' => 'hi',
                ],
            ]),
        );
    }

    public function testFlowThenRunsOnceAndChainsResult(): void
    {
        $calls = 0;
        $bot = new Bot('123:test')->register(
            Flow::when(fn (): bool => true)
                ->register(
                    On::message(When::any(), fn (): string => 'handled'),
                )
                ->then(function (Context $context, mixed $result) use (&$calls): string {
                    $calls++;
                    return "{$result}+flow";
                }),
        );

        $this->assertSame('handled+flow', $bot->dispatch(self::context()));
        $this->assertSame(1, $calls);
    }

    public function testHandlerThenInsideFlowRunsOnce(): void
    {
        $handlerCalls = 0;
        $flowCalls = 0;
        $bot = new Bot('123:test')->register(
            Flow::when(fn (): bool => true)
                ->register(
                    On::message(When::any(), fn (): string => 'handled')
                        ->then(function (Context $context, mixed $result) use (&$handlerCalls): string {
                            $handlerCalls++;
                            return "{$result}+handler";
                        }),
                )
                ->then(function (Context $context, mixed $result) use (&$flowCalls): string {
                    $flowCalls++;
                    return "{$result}+flow";
                }),
        );

        $this->assertSame('handled+handler+flow', $bot->dispatch(self::context()));
        $this->assertSame(1, $handlerCalls);
        $this->assertSame(1, $flowCalls);
    }
}
