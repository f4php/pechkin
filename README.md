# Pechkin

Pechkin is a PHP library for Telegram bots in [F4](https://f4php.org/) apps. A bot is a list of handlers, each a closure; its webhook is an F4 route; and every Bot API method and type is typed, under its own name.

**Documentation, recipes and API reference: [pechkin.f4php.org](https://pechkin.f4php.org/)**

## Installation

Pechkin requires PHP 8.5.13 or later and f4php/freamework ver 0.3.2 or later.

```sh
composer require f4php/pechkin
```

## Example

Declare what the bot answers, and mount it on a route of your app, in a module:

```php
namespace App;

use Throwable;
use F4\Config;
use F4\ModuleInterface;
use F4\Core\{
    CoreApiInterface,
    Route,
};
use F4\Pechkin\{
    Bot,
    Context,
    On,
    When,
};

class BotModule implements ModuleInterface
{
    public function __construct(CoreApiInterface &$f4)
    {
        $bot = new Bot(
            token: Config::BOT_TOKEN,
            secretToken: Config::BOT_WEBHOOK_SECRET,
        )
            ->register(
                On::command('/start', function (Context $context): void {
                    $context->message()->reply('Hello!');
                }),
                On::callbackQuery(When::startsWith('vote:'), function (Context $context): void {
                    $context->callback()->answer('Thanks for voting!');
                }),
            )
            ->onException(Throwable::class, static function (Throwable $e): void {
                error_log($e->getMessage());
            });

        $f4->addRoute(
            Route::post('/bot.json', static fn () => true)
                ->setSessionHandler($bot->getSessionHandler()) // the bot's own session, keyed by user or chat
                ->before($bot->interceptWebhook(...)),
        );
    }
}
```

Register the webhook with Telegram once per environment, for example from a script:

```php
new Bot(token: Config::BOT_TOKEN, secretToken: Config::BOT_WEBHOOK_SECRET)
    ->registerWebhook(url: 'https://example.org/bot.json');
```

Call any Bot API method from anywhere, with or without a bot:

```php
use F4\Pechkin\Client;

new Client(Config::BOT_TOKEN)->sendMessage(chat_id: $userID, text: 'Your order has shipped.');
```

The [recipes](https://pechkin.f4php.org/#recipes) cover webhooks, sessions, mentions, group and private chats, deep links, inline buttons, sending from an admin panel, and error handling. For coding agents, [llms.txt](https://pechkin.f4php.org/llms.txt) lists them as Markdown.

## Development

```sh
composer test   # unit tests
composer stan   # static analysis
```

Integration tests call the real Bot API and need a bot token; see the `test:integration:*` scripts in `composer.json`.

## License

MIT, see [LICENSE.md](LICENSE.md).
