<?php

declare(strict_types=1);

/*
 * Standalone unit test suite for ngesend/ngesend-laravel.
 * Loads ngesend/ngesend-php directly from ../php/src when vendor/ is not installed,
 * and provides minimal Symfony Mailer/Mime + Illuminate stubs to verify NgesendTransport,
 * NgesendTransportFactory, NgesendServiceProvider, and Facade behavior deterministically.
 */

$vendorAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        if (str_starts_with($class, 'Ngesend\\Laravel\\')) {
            $rel = str_replace('\\', '/', substr($class, strlen('Ngesend\\Laravel\\')));
            $file = __DIR__ . '/../src/' . $rel . '.php';
            if (is_file($file)) {
                require_once $file;
            }
            return;
        }
        if (str_starts_with($class, 'Ngesend\\')) {
            $rel = str_replace('\\', '/', substr($class, strlen('Ngesend\\')));
            $file = __DIR__ . '/../../php/src/' . $rel . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}

if (!class_exists(\Symfony\Component\Mailer\Transport\AbstractTransport::class)) {
    require_once __DIR__ . '/stubs.php';
}

use Illuminate\Mail\MailManager;
use Ngesend\Laravel\Exceptions\ApiKeyIsMissing;
use Ngesend\Laravel\Facades\Ngesend as NgesendFacade;
use Ngesend\Laravel\NgesendServiceProvider;
use Ngesend\Laravel\Transport\NgesendTransport;
use Ngesend\Laravel\Transport\NgesendTransportFactory;
use Ngesend\Ngesend;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

$passed = 0;
$failed = 0;

/**
 * @param callable(): void $fn
 */
function runTest(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        fwrite(STDOUT, "  [PASS] {$name}\n");
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$name}: {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n");
    }
}

function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        $expStr = var_export($expected, true);
        $actStr = var_export($actual, true);
        throw new RuntimeException(($msg !== '' ? "{$msg}: " : '') . "Expected {$expStr}, got {$actStr}");
    }
}

function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

/**
 * @template T of Throwable
 * @param class-string<T> $exceptionClass
 * @param callable(): mixed $fn
 * @return T
 */
function assertThrows(string $exceptionClass, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return $e;
        }
        throw new RuntimeException(
            "Expected exception {$exceptionClass}, got " . $e::class . ': ' . $e->getMessage()
        );
    }
    throw new RuntimeException("Expected exception {$exceptionClass}, but none was thrown");
}

fwrite(STDOUT, "Running ngesend-laravel test suite...\n");

runTest('NgesendTransport converts Symfony Email, attachments, custom headers, and records X-Ngesend-Email-Id', static function (): void {
    $captured = [];
    $client = Ngesend::client('ngs_live_laravel_test', [
        'transport' => static function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured = compact('method', 'url', 'headers', 'body');
            return [
                202,
                ['content-type' => 'application/json'],
                '{"id":"em_laravel_01","status":"QUEUED","environment":"LIVE","created_at":"2026-12-26T05:00:00Z"}',
            ];
        },
    ]);

    $transport = new NgesendTransport($client);
    assertSame('ngesend', (string) $transport);

    $rawPdf = "%PDF-1.4\n\xE2\xE3\xCF\xD3 invoice binary";
    $email = (new Email())
        ->from(new Address('hello@acme.dev', 'Acme App'))
        ->to(new Address('user@example.com', 'Jane'))
        ->cc('team@acme.dev')
        ->bcc('audit@acme.dev')
        ->replyTo('support@acme.dev')
        ->subject('Welcome to Acme')
        ->html('<h1>Hello Jane</h1>')
        ->text('Hello Jane')
        ->attachPart(new DataPart($rawPdf, 'invoice.pdf', 'application/pdf'))
        ->attachPart((new DataPart('inline-img-bytes', 'logo.png', 'image/png'))->asInline());

    $email->getHeaders()->addTextHeader(NgesendTransport::IDEMPOTENCY_HEADER, 'laravel-welcome-99');
    $email->getHeaders()->addTextHeader(NgesendTransport::SCHEDULED_AT_HEADER, '2026-12-28T10:00:00Z');
    $email->getHeaders()->addTextHeader(NgesendTransport::TEMPLATE_ID_HEADER, 'tpl_laravel_1');
    $email->getHeaders()->addTextHeader(NgesendTransport::VARIABLES_HEADER, '{"plan":"Pro"}');

    $sent = $transport->send($email);

    assertSame('POST', $captured['method']);
    assertSame('https://api.ngesend.dev/v1/emails', $captured['url']);
    assertSame('laravel-welcome-99', $captured['headers']['Idempotency-Key']);

    $payload = json_decode((string) $captured['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSame('Acme App <hello@acme.dev>', $payload['from']);
    assertSame(['Jane <user@example.com>'], $payload['to']);
    assertSame(['team@acme.dev'], $payload['cc']);
    assertSame(['audit@acme.dev'], $payload['bcc']);
    assertSame(['support@acme.dev'], $payload['reply_to']);
    assertSame('Welcome to Acme', $payload['subject']);
    assertSame('<h1>Hello Jane</h1>', $payload['html']);
    assertSame('Hello Jane', $payload['text']);
    assertSame('2026-12-28T10:00:00Z', $payload['scheduled_at']);
    assertSame('tpl_laravel_1', $payload['template_id']);
    assertSame(['plan' => 'Pro'], $payload['variables']);

    // Inline image is skipped, regular attachment is base64-encoded
    assertSame(1, count($payload['attachments']));
    assertSame('invoice.pdf', $payload['attachments'][0]['filename']);
    assertSame(base64_encode($rawPdf), $payload['attachments'][0]['content']);
    assertSame('application/pdf', $payload['attachments'][0]['content_type']);

    // Response ID propagated back to SentMessage & X-Ngesend-Email-Id header
    assertSame('em_laravel_01', $sent->getMessageId());
    assertSame('em_laravel_01', $email->getHeaders()->get(NgesendTransport::EMAIL_ID_RESPONSE_HEADER)->getBodyAsString());
    assertTrue(!$email->getHeaders()->has(NgesendTransport::IDEMPOTENCY_HEADER), 'Control headers must be stripped after extraction');
});

runTest('NgesendTransport preserves envelope-only Bcc recipients when Bcc header is stripped', static function (): void {
    $capturedBody = null;
    $client = Ngesend::client('ngs_live_bcc', [
        'transport' => static function (string $m, string $u, array $h, ?string $body) use (&$capturedBody): array {
            $capturedBody = $body;
            return [202, [], '{"id":"em_bcc"}'];
        },
    ]);

    $transport = new NgesendTransport($client);
    $email = (new Email())
        ->from('noreply@acme.dev')
        ->to('visible@example.com')
        ->subject('Bcc test')
        ->text('Body');

    $envelope = new Envelope(
        new Address('noreply@acme.dev'),
        [new Address('visible@example.com'), new Address('hidden@example.com')]
    );

    $transport->send($email, $envelope);
    $decoded = json_decode((string) $capturedBody, true, 512, JSON_THROW_ON_ERROR);
    assertSame(['visible@example.com'], $decoded['to']);
    assertSame(['hidden@example.com'], $decoded['bcc']);
});

runTest('NgesendTransport wraps API errors in Symfony TransportException', static function (): void {
    $client = Ngesend::client('ngs_live_fail', [
        'transport' => static fn (): array => [401, [], '{"message":"Invalid API key"}'],
    ]);

    $transport = new NgesendTransport($client);
    $email = (new Email())
        ->from('noreply@acme.dev')
        ->to('user@example.com')
        ->subject('Test')
        ->text('Hi');

    $exc = assertThrows(TransportException::class, static fn () => $transport->send($email));
    assertTrue(str_contains($exc->getMessage(), 'Invalid API key'));
});

runTest('NgesendServiceProvider binds Ngesend singleton, Facade, and extends MailManager with ngesend driver', static function (): void {
    $app = new \Tests\StubApplication([
        'ngesend.api_key' => 'ngs_live_from_config',
        'ngesend.base_url' => 'https://api.ngesend.dev',
        'ngesend.timeout' => 25.0,
    ]);

    NgesendFacade::setFacadeApplication($app);
    $mailManager = new MailManager($app);
    $app->instance('mail.manager', $mailManager);

    $provider = new NgesendServiceProvider($app);
    $provider->register();
    $provider->boot();

    $resolved = $app->make(Ngesend::class);
    assertTrue($resolved instanceof Ngesend);
    assertSame($resolved, $app->make('ngesend'));
    assertSame($resolved->emails, NgesendFacade::emails());

    $driver = $mailManager->createDriver('ngesend', ['transport' => 'ngesend']);
    assertTrue($driver instanceof NgesendTransport);

    // Per-mailer API key override via NgesendTransportFactory
    $factory = new NgesendTransportFactory($resolved);
    $customTransport = $factory->make(['key' => 'ngs_live_override_mailer']);
    assertTrue($customTransport instanceof NgesendTransport);
});

runTest('NgesendServiceProvider throws ApiKeyIsMissing when no API key is configured', static function (): void {
    $app = new \Tests\StubApplication([
        'ngesend.api_key' => '',
    ]);

    $provider = new NgesendServiceProvider($app);
    $provider->register();

    assertThrows(ApiKeyIsMissing::class, static fn () => $app->make(Ngesend::class));
});

runTest('NgesendTransport rejects invalid JSON in X-Ngesend-Variables header', static function (): void {
    $client = Ngesend::client('ngs_live_vars', [
        'transport' => static fn (): array => [202, [], '{"id":"em_vars"}'],
    ]);

    $transport = new NgesendTransport($client);
    $email = (new Email())
        ->from('noreply@acme.dev')
        ->to('user@example.com')
        ->subject('Vars')
        ->text('Body');
    $email->getHeaders()->addTextHeader(NgesendTransport::VARIABLES_HEADER, '{invalid-json');

    $exc = assertThrows(TransportException::class, static fn () => $transport->send($email));
    assertTrue(str_contains($exc->getMessage(), 'Invalid JSON'));
});

runTest('NgesendTransportFactory honors base_url override when only defaultApiKey is provided', static function (): void {
    $defaultClient = Ngesend::client('ngs_default_key');
    $factory = new NgesendTransportFactory($defaultClient, 'ngs_default_key');

    // Valid override succeeds and returns a distinct transport using the overridden URL
    $custom = $factory->make(['base_url' => 'https://proxy.example.test', 'timeout' => 10]);
    assertTrue($custom instanceof NgesendTransport);

    // Invalid base_url proves the override is NOT silently ignored when key is omitted
    assertThrows(InvalidArgumentException::class, static fn () => $factory->make([
        'base_url' => 'https://user:pass@proxy.example.test',
    ]));
});

fwrite(STDOUT, "\nResult: {$passed} passed, {$failed} failed.\n");
exit($failed > 0 ? 1 : 0);
