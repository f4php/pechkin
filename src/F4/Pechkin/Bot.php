<?php

declare(strict_types=1);

namespace F4\Pechkin;

use Closure,
    LogicException,
    RuntimeException,
    SessionHandlerInterface,
    Throwable;
use F4\Core\{
    RequestInterface,
    Response,
    ResponseInterface,
    Exception\HttpException,
};
use F4\Pechkin\{
    BotInterface,
    BotSessionHandler,
    Client,
    Context,
    RouterTrait,
    DataType\InputFile,
    DataType\Update,
};

class Bot implements BotInterface
{
    use ExceptionHandlerTrait;
    use RouterTrait;
    protected Client $client;
    protected Closure $sessionKeyResolver;
    protected BotSessionHandler $sessionHandler;

    /**
     * @param ?SessionHandlerInterface $sessionHandler where the bot's sessions are stored; PHP's
     *        native store (php.ini) when null. Session lifetime is the store's: php.ini's
     *        session.gc_maxlifetime for the native one, or the store's own gc().
     */
    public function __construct(
        string $token,
        protected ?string $secretToken = null,
        ?Closure $sessionKeyResolver = null,
        ?SessionHandlerInterface $sessionHandler = null,
    )
    {
        $this->client = new Client($token);
        $this->sessionHandler = new BotSessionHandler(storage: $sessionHandler);
        $this->sessionKeyResolver = $sessionKeyResolver ?? $this->resolveSessionKey(...);
    }
    public function deleteWebhook(): bool
    {
        return $this->client->deleteWebhook();
    }
    public function getUpdates(): ResponseInterface
    {
        throw new RuntimeException('Not implemented yet');
    }
    /**
     * The handler of the bot's session, to mount on the webhook route:
     * Route::post(...)->setSessionHandler($bot->getSessionHandler())->before($bot->interceptWebhook(...))
     */
    public function getSessionHandler(): BotSessionHandler
    {
        return $this->sessionHandler;
    }
    public function getWebhookConfig(): array
    {
        return $this->client->getWebhookInfo()->toArray();
    }
    public function interceptWebhook(RequestInterface $request): ResponseInterface
    {
        if($this->secretToken !== null) {
            if($request->getPsrRequest()->getHeaderLine('X-Telegram-Bot-Api-Secret-Token') !== $this->secretToken) {
                throw new HttpException('Unauthorized', 403);
            }
        }
        if (!$this->sessionHandler->isSelected()) {
            throw new LogicException('The bot\'s session handler is not mounted on this route. Add ->setSessionHandler($bot->getSessionHandler()) to the webhook route');
        }
        $update = Update::fromArray($request->getParameters());
        if(!$key = ($this->sessionKeyResolver)($update)) {
            throw new HttpException('Failed to initialize session', 500);
        }
        if (!$this->sessionHandler->startFor($key)) {
            throw new RuntimeException('Failed to start the bot\'s session');
        }
        $context = new Context(
            client:  $this->client,
            update:  $update,
        );
        try {
            $this->dispatch($context);
        } catch (Throwable $e) {
            try {
                $this->processException($e, $context);
            } catch (Throwable) {
                // Deliberately not passed on: Telegram would only retry the update, and
                // stop delivering for a while if it keeps failing. Log in onException().
            }
        }
        // F4 saves the session when the route's scope ends
        return new Response()
            ->withStatus(204);
    }
    public function registerWebhook(
        string $url,
        ?string $certificatePath = null,
        ?string $address = null,
        ?int $maxConnections = null,
        ?array $allowedUpdates = null,
        ?bool $dropPendingUpdates = null,
    ): bool
    {
        $certificate = match($certificatePath !== null) {
            true => new InputFile(
                'certificate.pem',
                file_get_contents(realpath($certificatePath)),
            ),
            default => null,
        };
        return $this->client->setWebhook(
            url: $url,
            certificate: $certificate,
            ip_address: $address,
            max_connections: $maxConnections,
            allowed_updates: $allowedUpdates,
            drop_pending_updates: $dropPendingUpdates,
            secret_token: $this->secretToken,
        );
    }
    protected function resolveSessionKey(Update $update): ?string
    {
        // Resolve the chat, if any
        $chat = $update->message?->chat
            ?? $update->edited_message?->chat
            ?? $update->channel_post?->chat
            ?? $update->edited_channel_post?->chat
            ?? $update->business_message?->chat
            ?? $update->edited_business_message?->chat
            ?? $update->callback_query?->message?->chat
            ?? $update->widget_query?->chat
            ?? $update->my_chat_member?->chat
            ?? $update->chat_member?->chat
            ?? $update->chat_join_request?->chat
            ?? $update->chat_boost?->chat
            ?? $update->removed_chat_boost?->chat
            ?? $update->message_reaction?->chat
            ?? $update->message_reaction_count?->chat;

        // Non-private chat → key on the chat so all members share the session
        if ($chat !== null && $chat->type !== 'private') {
            return "chat-{$chat->id}";
        }

        // Private chat or no chat context → key on the user
        $userId = $update->message?->from?->id
            ?? $update->edited_message?->from?->id
            ?? $update->channel_post?->from?->id
            ?? $update->edited_channel_post?->from?->id
            ?? $update->business_message?->from?->id
            ?? $update->edited_business_message?->from?->id
            ?? $update->business_connection?->user?->id
            ?? $update->callback_query?->from?->id
            ?? $update->inline_query?->from?->id
            ?? $update->chosen_inline_result?->from?->id
            ?? $update->widget_query?->from?->id
            ?? $update->shared_widget_query?->from?->id
            ?? $update->shipping_query?->from?->id
            ?? $update->pre_checkout_query?->from?->id
            ?? $update->my_chat_member?->from?->id
            ?? $update->chat_member?->from?->id
            ?? $update->chat_join_request?->from?->id
            ?? $update->message_reaction?->user?->id
            ?? $update->poll_answer?->user?->id
            ?? null;

        return $userId !== null ? "user-{$userId}" : null;

    }
}
