<?php

declare(strict_types=1);

namespace F4\Tests;

use F4\{
    SessionRuntime,
    SessionRuntimeLevel,
};
use F4\Core\{
    RequestInterface,
    ResponseInterface,
    SessionHandlerInterface,
};
use F4\Pechkin\Bot;

use function
    ini_set,
    mkdir,
    sys_get_temp_dir,
    uniqid;

/**
 * Runs webhook deliveries the way F4 does on a route with the bot's session handler: the app
 * session is live, F4 selects the bot's handler for the route, then releases it afterwards.
 * Use with #[RunTestsInSeparateProcesses]: SessionRuntime and PHP's session are process-wide.
 */
trait BotRouteScopeTrait
{
    protected string $sessionSavePath;

    protected function useTemporarySessionStore(): void
    {
        $this->sessionSavePath = sys_get_temp_dir() . '/pechkin-session-test-' . uniqid();
        mkdir($this->sessionSavePath);
        ini_set('session.save_path', $this->sessionSavePath);
        ini_set('session.use_strict_mode', '1');
    }

    protected static function startAppSession(SessionHandlerInterface $handler): void
    {
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $handler);
    }

    /** What F4's RouteGroup does around a route with its own session handler */
    protected static function deliver(Bot $bot, RequestInterface $request): ResponseInterface
    {
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, $bot->getSessionHandler());
        try {
            return $bot->interceptWebhook($request);
        } finally {
            SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE, close: true);
        }
    }
}
