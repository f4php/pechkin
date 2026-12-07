<?php

declare(strict_types=1);

namespace F4\Tests;

use RuntimeException;
use Throwable;
use F4\Core\Request;
use F4\Core\SessionHandler;
use F4\Core\Exception\HttpException;
use F4\Pechkin\{
    Bot,
    Context,
    On,
    When,
};
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;


/**
 * interceptWebhook() answers 204 whatever a handler does: an error Telegram can't act on
 * would only make it retry the update, and back off deliveries if it keeps failing.
 */
#[RunTestsInSeparateProcesses]
final class BotWebhookErrorTest extends TestCase
{
    use BotRouteScopeTrait;

    private const string SECRET = 'test-secret';

    protected function setUp(): void
    {
        $this->useTemporarySessionStore();
        self::startAppSession(new SessionHandler());
    }

    private static function request(string $secret = self::SECRET): Request
    {
        return Request::fromPsr(new ServerRequest('POST', '/bot.json', [
            'X-Telegram-Bot-Api-Secret-Token' => $secret,
        ]))->setParameters([
            'update_id' => 1,
            'message' => [
                'message_id' => 1,
                'date' => 1765101600,
                'chat' => ['id' => 42, 'type' => 'private'],
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Ada'],
                'text' => 'hi',
            ],
        ]);
    }

    private static function failingBot(): Bot
    {
        return new Bot('123:test', secretToken: self::SECRET)->register(
            On::message(When::any(), function (): never {
                throw new RuntimeException('handler failed');
            }),
        );
    }

    public function testUnhandledExceptionStillAnswers204(): void
    {
        $response = self::deliver(self::failingBot(), self::request());
        $this->assertSame(204, $response->getStatusCode());
    }

    public function testHandledExceptionReachesBotHandlerAndAnswers204(): void
    {
        $handled = null;
        $bot = self::failingBot()->onException(RuntimeException::class, function (Throwable $e, Context $context) use (&$handled): void {
            $handled = $e->getMessage();
        });

        $response = self::deliver($bot, self::request());

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('handler failed', $handled);
    }

    public function testExceptionThrownByExceptionHandlerStillAnswers204(): void
    {
        $bot = self::failingBot()->onException(RuntimeException::class, function (): never {
            throw new RuntimeException('exception handler failed');
        });

        $response = self::deliver($bot, self::request());
        $this->assertSame(204, $response->getStatusCode());
    }

    public function testWrongSecretStillThrows403(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(403);
        self::deliver(self::failingBot(), self::request('wrong'));
    }
}
