<?php

declare(strict_types=1);

namespace F4\Tests;

use LogicException,
    RuntimeException,
    SessionHandlerInterface;
use F4\{
    SessionRuntime,
    SessionRuntimeLevel,
};
use F4\Core\{
    NullSessionHandler,
    Request,
    Response,
    Route,
    Router,
    SessionHandler,
    Exception\HttpException,
};
use F4\Pechkin\{
    Bot,
    Context,
    On,
    When,
};
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

use function session_id;

/**
 * The bot's session is an F4 route session, keyed by user or chat. It must persist with
 * session.use_strict_mode on, stay apart from the app's session, and work with a custom store
 * while the app's session is live.
 */
#[RunTestsInSeparateProcesses]
final class BotSessionTest extends TestCase
{
    use BotRouteScopeTrait;

    protected function setUp(): void
    {
        $this->useTemporarySessionStore();
    }

    private static function message(int $userId, ?array $chat = null): array
    {
        return [
            'update_id' => 1,
            'message' => [
                'message_id' => 1,
                'date' => 1765101600,
                'chat' => $chat ?? ['id' => $userId, 'type' => 'private'],
                'from' => ['id' => $userId, 'is_bot' => false, 'first_name' => 'Ada'],
                'text' => 'hi',
            ],
        ];
    }

    private static function request(array $update, string $path = '/bot.json'): Request
    {
        // Routes read parameters from the parsed body, as F4 has it for a JSON POST
        return Request::fromPsr(new ServerRequest('POST', $path)->withParsedBody($update))->setParameters($update);
    }

    /** A bot that counts the updates of each session in $_SESSION, and reports the count */
    private static function countingBot(?int &$count, ?SessionHandlerInterface $storage = null, bool $fail = false): Bot
    {
        return new Bot('123:test', sessionHandler: $storage)->register(
            On::message(When::any(), function (Context $context) use (&$count, $fail): void {
                $_SESSION['count'] = ($_SESSION['count'] ?? 0) + 1;
                $count = $_SESSION['count'];
                if ($fail) {
                    throw new RuntimeException('handler failed');
                }
            }),
        );
    }

    public function testSessionPersistsAcrossUpdatesWithStrictMode(): void
    {
        self::startAppSession(new SessionHandler());
        $count = null;
        $bot = self::countingBot($count);

        self::deliver($bot, self::request(self::message(42)));
        $this->assertSame(1, $count);

        self::deliver($bot, self::request(self::message(42)));
        $this->assertSame(2, $count, 'the second update must see what the first one stored');
    }

    public function testGroupMembersShareASessionAndPrivateChatsDoNot(): void
    {
        self::startAppSession(new SessionHandler());
        $count = null;
        $bot = self::countingBot($count);
        $group = ['id' => -100123, 'type' => 'supergroup', 'title' => 'Group'];

        self::deliver($bot, self::request(self::message(42, $group)));
        self::deliver($bot, self::request(self::message(43, $group)));
        $this->assertSame(2, $count, 'members of a group share the chat\'s session');

        self::deliver($bot, self::request(self::message(42)));
        $this->assertSame(1, $count, 'a private chat has a session of its own');
        self::deliver($bot, self::request(self::message(43)));
        $this->assertSame(1, $count, 'each user has a private session of their own');
    }

    public function testAppSessionKeepsItsIdAndDataAndTheyDoNotMix(): void
    {
        $app = new SessionHandler();
        self::startAppSession($app);
        $app->set('app', 'kept');
        $appSessionId = session_id();

        $seenByBot = null;
        $bot = new Bot('123:test')->register(
            On::message(When::any(), function () use (&$seenByBot): void {
                $seenByBot = $_SESSION;
                $_SESSION['bot'] = 'own';
            }),
        );
        self::deliver($bot, self::request(self::message(42)));

        $this->assertSame([], $seenByBot, 'the bot must not see the app\'s data');
        $this->assertSame($appSessionId, session_id(), 'the app session is reopened under its own id');
        $this->assertSame('kept', $app->get('app'));
        $this->assertNull($app->get('bot'), 'the bot writes to its own session, not the app\'s');
    }

    public function testCustomStoreWorksWhileTheAppSessionIsLive(): void
    {
        self::startAppSession(new SessionHandler());
        $storage = new MemorySessionStorage();
        $count = null;
        // Pechkin 0.3 called session_set_save_handler() here, which failed with a live session
        $bot = self::countingBot($count, $storage);

        self::deliver($bot, self::request(self::message(42)));
        self::deliver($bot, self::request(self::message(42)));

        $this->assertSame(2, $count);
        $this->assertArrayHasKey('user-42', $storage->records);
        $this->assertStringContainsString('count|i:2;', $storage->records['user-42']);
        $this->assertFileDoesNotExist($this->sessionSavePath . '/sess_user-42', 'the native store must not get the bot\'s data');
    }

    public function testWorksWithAppSessionsDisabled(): void
    {
        self::startAppSession(new NullSessionHandler());
        $count = null;
        $bot = self::countingBot($count);

        self::deliver($bot, self::request(self::message(42)));
        self::deliver($bot, self::request(self::message(42)));
        $this->assertSame(2, $count);
    }

    public function testSessionIsSavedWhenAHandlerFails(): void
    {
        self::startAppSession(new SessionHandler());
        $count = null;
        $bot = self::countingBot($count, fail: true);

        $this->assertSame(204, self::deliver($bot, self::request(self::message(42)))->getStatusCode());
        $this->assertSame(204, self::deliver($bot, self::request(self::message(42)))->getStatusCode());
        $this->assertSame(2, $count);
    }

    public function testUnmountedHandlerIsReported(): void
    {
        self::startAppSession(new SessionHandler());
        $count = null;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('setSessionHandler($bot->getSessionHandler())');
        self::countingBot($count)->interceptWebhook(self::request(self::message(42)));
    }

    public function testUpdateWithoutKeyStartsNoSession(): void
    {
        self::startAppSession(new SessionHandler());
        $count = null;
        $bot = self::countingBot($count);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, $bot->getSessionHandler());

        try {
            $bot->interceptWebhook(self::request(['update_id' => 1]));
            $this->fail('an update without a user or chat must be refused');
        } catch (HttpException $exception) {
            $this->assertSame(500, $exception->getCode());
        }
        $this->assertFalse($bot->getSessionHandler()->started);
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
    }

    public function testSessionIsNotUsableBeforeTheUpdateIsRead(): void
    {
        self::startAppSession(new SessionHandler());
        $count = null;
        $bot = self::countingBot($count);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, $bot->getSessionHandler());

        $this->expectException(LogicException::class);
        $bot->getSessionHandler()->get('count');
    }

    public function testThroughTheRouter(): void
    {
        $app = new SessionHandler();
        self::startAppSession($app);
        $app->set('app', 'kept');
        $count = null;
        $bot = self::countingBot($count);
        $router = new Router();
        $router->addRoute(
            // No extension: F4 Core would set the response format from it, the bare Router does not
            Route::post('/bot', static fn () => true)
                ->setSessionHandler($bot->getSessionHandler())
                ->before($bot->interceptWebhook(...)),
        );

        foreach ([1, 2] as $expected) {
            $request = self::request(self::message(42), '/bot');
            $response = new Response();
            $router->invokeMatchingRoutes($request, $response);
            $this->assertSame($expected, $count);
            $this->assertSame(204, $response->getStatusCode());
        }
        $this->assertSame('kept', $app->get('app'));
        $this->assertNull($app->get('count'));
    }
}
