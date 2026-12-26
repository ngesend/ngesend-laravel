# ngesend/ngesend-laravel

Official Laravel Mailer transport and `Ngesend` Facade for the [ngesend](https://ngesend.dev) transactional email API.

- **Native Laravel `Mail` driver (`MAIL_MAILER=ngesend`):** use your existing Laravel `Mailable` classes, Notifications, Password Reset emails, Email Verification, and Queued Mailables without changing how your app sends mail.
- **`Ngesend` Facade & Dependency Injection:** call `Ngesend::emails()->send(...)`, `Ngesend::batch()->send(...)`, `Ngesend::domains()`, and `Ngesend\Webhooks::constructEvent(...)` anywhere in your app.
- **Broad Laravel compatibility:** supports **Laravel 10, 11, 12, and 13** on PHP `>=8.1`.

## Installation

```bash
composer require ngesend/ngesend-laravel
```

Laravel Package Auto-Discovery automatically registers `NgesendServiceProvider` and the `Ngesend` Facade.

## Configuration

1. Add your API key and mail driver to `.env`:

```dotenv
MAIL_MAILER=ngesend
MAIL_FROM_ADDRESS="no-reply@acme.dev"
MAIL_FROM_NAME="Acme"

NGESEND_API_KEY=ngs_live_your_api_key
NGESEND_WEBHOOK_SECRET=whsec_your_signing_secret
```

2. Add the `ngesend` mailer entry inside `config/mail.php` under `mailers`:

```php
'mailers' => [
    // ...
    'ngesend' => [
        'transport' => 'ngesend',
    ],
],
```

*(Optional)* Publish `config/ngesend.php` if you want to customize timeout or base URL:

```bash
php artisan vendor:publish --tag=ngesend-config
```

## Usage with Laravel `Mail` & `Mailable`

Once `MAIL_MAILER=ngesend` is set, standard Laravel `Mail::to(...)` calls automatically route through the ngesend HTTP API (including HTML, plain text, `cc`, `bcc`, `replyTo`, and file attachments):

```php
use App\Mail\OrderShipped;
use Illuminate\Support\Facades\Mail;

Mail::to($request->user())
    ->cc('warehouse@acme.dev')
    ->send(new OrderShipped($order));
```

### Passing `Idempotency-Key`, `scheduled_at`, or Stored `template_id` in a `Mailable`

You can attach ngesend-specific headers inside your `Mailable::headers()` method:

```php
use Illuminate\Mail\Mailables\Headers;

public function headers(): Headers
{
    return new Headers(
        text: [
            'X-Ngesend-Idempotency-Key' => 'order-shipped-' . $this->order->id,
            'X-Ngesend-Scheduled-At' => now()->addMinutes(5)->toIso8601String(),
        ],
    );
}
```

After sending, the queued ngesend email ID (`em_...`) is attached to the message ID and `X-Ngesend-Email-Id` header.

## Usage with the `Ngesend` Facade

For atomic batch sending, stored templates, domain verification, or API key management, use the `Ngesend` Facade directly:

```php
use Ngesend\Laravel\Facades\Ngesend;

$email = Ngesend::emails()->send([
    'from' => 'Acme <no-reply@acme.dev>',
    'to' => ['customer@example.com'],
    'subject' => '482910 is your verification code',
    'html' => '<p>Your code is <strong>482910</strong>.</p>',
], [
    'idempotencyKey' => 'otp-login-9f31c2',
]);
```

## Verifying Webhooks (`HMAC-SHA256`)

```php
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ngesend\Exceptions\WebhookSignatureException;
use Ngesend\Webhooks;

public function handleWebhook(Request $request): JsonResponse
{
    try {
        $event = Webhooks::constructEvent(
            $request->getContent(),
            $request->headers,
            (string) config('ngesend.webhook_secret')
        );
    } catch (WebhookSignatureException $e) {
        return response()->json(['error' => $e->getMessage()], 401);
    }

    if (in_array($event['type'], ['email.bounced', 'email.complained'], true)) {
        // Suppress $event['data']['to']
    }

    return response()->json(['received' => true]);
}
```

## Documentation & Pricing

- API Reference: [https://ngesend.dev/docs](https://ngesend.dev/docs)
- Core PHP SDK: [https://github.com/ngesend/ngesend-php](https://github.com/ngesend/ngesend-php)
- Pay-as-You-Send Quota Packs: [https://ngesend.dev/price](https://ngesend.dev/price)

## License

MIT
