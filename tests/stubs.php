<?php

declare(strict_types=1);

namespace Symfony\Component\Mime {
    final class Address
    {
        public function __construct(
            private string $address,
            private string $name = ''
        ) {
        }

        public static function create(self|string $address): self
        {
            return $address instanceof self ? $address : new self($address);
        }

        public function getAddress(): string
        {
            return $this->address;
        }

        public function getName(): string
        {
            return $this->name;
        }

        public function toString(): string
        {
            return $this->name !== '' ? "{$this->name} <{$this->address}>" : $this->address;
        }
    }

    class RawMessage
    {
    }

    final class Email extends RawMessage
    {
        /** @var list<Address> */
        private array $from = [];
        /** @var list<Address> */
        private array $to = [];
        /** @var list<Address> */
        private array $cc = [];
        /** @var list<Address> */
        private array $bcc = [];
        /** @var list<Address> */
        private array $replyTo = [];
        private ?string $subject = null;
        private ?string $html = null;
        private ?string $text = null;
        /** @var list<\Symfony\Component\Mime\Part\DataPart> */
        private array $attachments = [];
        private \Symfony\Component\Mime\Header\Headers $headers;

        public function __construct()
        {
            $this->headers = new \Symfony\Component\Mime\Header\Headers();
        }

        public function from(Address|string ...$addresses): self
        {
            foreach ($addresses as $a) {
                $this->from[] = Address::create($a);
            }
            return $this;
        }

        public function to(Address|string ...$addresses): self
        {
            foreach ($addresses as $a) {
                $this->to[] = Address::create($a);
            }
            return $this;
        }

        public function cc(Address|string ...$addresses): self
        {
            foreach ($addresses as $a) {
                $this->cc[] = Address::create($a);
            }
            return $this;
        }

        public function bcc(Address|string ...$addresses): self
        {
            foreach ($addresses as $a) {
                $this->bcc[] = Address::create($a);
            }
            return $this;
        }

        public function replyTo(Address|string ...$addresses): self
        {
            foreach ($addresses as $a) {
                $this->replyTo[] = Address::create($a);
            }
            return $this;
        }

        public function subject(string $subject): self
        {
            $this->subject = $subject;
            return $this;
        }

        public function html(?string $body): self
        {
            $this->html = $body;
            return $this;
        }

        public function text(?string $body): self
        {
            $this->text = $body;
            return $this;
        }

        public function attachPart(\Symfony\Component\Mime\Part\DataPart $part): self
        {
            $this->attachments[] = $part;
            return $this;
        }

        /** @return list<Address> */
        public function getFrom(): array
        {
            return $this->from;
        }

        /** @return list<Address> */
        public function getTo(): array
        {
            return $this->to;
        }

        /** @return list<Address> */
        public function getCc(): array
        {
            return $this->cc;
        }

        /** @return list<Address> */
        public function getBcc(): array
        {
            return $this->bcc;
        }

        /** @return list<Address> */
        public function getReplyTo(): array
        {
            return $this->replyTo;
        }

        public function getSubject(): ?string
        {
            return $this->subject;
        }

        public function getHtmlBody(): ?string
        {
            return $this->html;
        }

        public function getTextBody(): ?string
        {
            return $this->text;
        }

        /** @return list<\Symfony\Component\Mime\Part\DataPart> */
        public function getAttachments(): array
        {
            return $this->attachments;
        }

        public function getHeaders(): \Symfony\Component\Mime\Header\Headers
        {
            return $this->headers;
        }
    }

    final class MessageConverter
    {
        public static function toEmail(RawMessage $message): Email
        {
            if ($message instanceof Email) {
                return $message;
            }
            throw new \RuntimeException('Unsupported message type');
        }
    }
}

namespace Symfony\Component\Mime\Header {
    final class TextHeader
    {
        public function __construct(
            private string $name,
            private string $value
        ) {
        }

        public function getName(): string
        {
            return $this->name;
        }

        public function getBodyAsString(): string
        {
            return $this->value;
        }
    }

    final class Headers
    {
        /** @var array<string, TextHeader> */
        private array $items = [];

        public function addTextHeader(string $name, string $value): self
        {
            $this->items[strtolower($name)] = new TextHeader($name, $value);
            return $this;
        }

        public function has(string $name): bool
        {
            return isset($this->items[strtolower($name)]);
        }

        public function get(string $name): ?TextHeader
        {
            return $this->items[strtolower($name)] ?? null;
        }

        public function remove(string $name): void
        {
            unset($this->items[strtolower($name)]);
        }
    }
}

namespace Symfony\Component\Mime\Part {
    final class DataPart
    {
        private string $disposition = 'attachment';
        private string $mediaType = 'application';
        private string $mediaSubtype = 'octet-stream';

        public function __construct(
            private string $body,
            private ?string $filename = null,
            ?string $contentType = null
        ) {
            if (is_string($contentType) && str_contains($contentType, '/')) {
                [$this->mediaType, $this->mediaSubtype] = explode('/', $contentType, 2);
            }
        }

        public function asInline(): self
        {
            $this->disposition = 'inline';
            return $this;
        }

        public function getDisposition(): string
        {
            return $this->disposition;
        }

        public function getFilename(): ?string
        {
            return $this->filename;
        }

        public function getName(): ?string
        {
            return $this->filename;
        }

        public function getMediaType(): string
        {
            return $this->mediaType;
        }

        public function getMediaSubtype(): string
        {
            return $this->mediaSubtype;
        }

        public function getBody(): string
        {
            return $this->body;
        }
    }
}

namespace Symfony\Component\Mailer {
    use Symfony\Component\Mime\Address;
    use Symfony\Component\Mime\Email;
    use Symfony\Component\Mime\RawMessage;

    final class Envelope
    {
        /**
         * @param list<Address> $recipients
         */
        public function __construct(
            private Address $sender,
            private array $recipients
        ) {
        }

        public static function create(RawMessage $message): self
        {
            if ($message instanceof Email) {
                $sender = $message->getFrom()[0] ?? new Address('noreply@localhost');
                $recipients = array_merge($message->getTo(), $message->getCc(), $message->getBcc());
                return new self($sender, $recipients);
            }
            throw new \RuntimeException('Cannot create envelope');
        }

        public function getSender(): Address
        {
            return $this->sender;
        }

        /** @return list<Address> */
        public function getRecipients(): array
        {
            return $this->recipients;
        }
    }

    final class SentMessage
    {
        private string $messageId = '';

        public function __construct(
            private RawMessage $original,
            private Envelope $envelope
        ) {
        }

        public function getOriginalMessage(): RawMessage
        {
            return $this->original;
        }

        public function getEnvelope(): Envelope
        {
            return $this->envelope;
        }

        public function setMessageId(string $id): void
        {
            $this->messageId = $id;
        }

        public function getMessageId(): string
        {
            return $this->messageId;
        }
    }
}

namespace Symfony\Component\Mailer\Exception {
    class TransportException extends \RuntimeException
    {
    }
}

namespace Symfony\Component\Mailer\Transport {
    use Symfony\Component\Mailer\Envelope;
    use Symfony\Component\Mailer\SentMessage;
    use Symfony\Component\Mime\RawMessage;

    abstract class AbstractTransport implements \Stringable
    {
        public function __construct()
        {
        }

        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            $sentMessage = new SentMessage($message, $envelope ?? Envelope::create($message));
            $this->doSend($sentMessage);
            return $sentMessage;
        }

        abstract protected function doSend(SentMessage $message): void;
    }
}

namespace Illuminate\Contracts\Container {
    interface Container
    {
        public function make(string $abstract): mixed;
    }
}

namespace Illuminate\Support {
    abstract class ServiceProvider
    {
        public function __construct(protected mixed $app)
        {
        }

        protected function mergeConfigFrom(string $path, string $key): void
        {
            if (is_file($path) && method_exists($this->app, 'mergeConfig')) {
                $data = require $path;
                if (is_array($data)) {
                    $this->app->mergeConfig($key, $data);
                }
            }
        }

        /** @param array<string, string> $paths */
        protected function publishes(array $paths, ?string $groups = null): void
        {
        }
    }
}

namespace Illuminate\Support\Facades {
    abstract class Facade
    {
        protected static mixed $app = null;

        public static function setFacadeApplication(mixed $app): void
        {
            self::$app = $app;
        }

        abstract protected static function getFacadeAccessor(): string;

        /** @param array<int, mixed> $args */
        public static function __callStatic(string $method, array $args): mixed
        {
            $instance = self::$app->make(static::getFacadeAccessor());
            return $instance->{$method}(...$args);
        }
    }

    final class Mail
    {
    }
}

namespace Illuminate\Mail {
    final class MailManager
    {
        /** @var array<string, callable> */
        private array $customCreators = [];

        public function __construct(private mixed $app)
        {
        }

        public function extend(string $driver, callable $callback): self
        {
            $this->customCreators[$driver] = $callback;
            return $this;
        }

        /** @param array<string, mixed> $config */
        public function createDriver(string $driver, array $config = []): mixed
        {
            return ($this->customCreators[$driver])($config);
        }
    }
}

namespace {
    if (!function_exists('env')) {
        function env(string $key, mixed $default = null): mixed
        {
            $val = getenv($key);
            return $val !== false ? $val : $default;
        }
    }
}

namespace Tests {
    use Illuminate\Contracts\Container\Container;

    final class StubConfig
    {
        /** @param array<string, mixed> $items */
        public function __construct(private array $items = [])
        {
        }

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->items[$key] ?? $default;
        }

        /** @param array<string, mixed> $values */
        public function merge(string $prefix, array $values): void
        {
            foreach ($values as $k => $v) {
                $full = "{$prefix}.{$k}";
                if (!array_key_exists($full, $this->items)) {
                    $this->items[$full] = $v;
                }
            }
        }
    }

    final class StubApplication implements Container
    {
        /** @var array<string, callable> */
        private array $singletons = [];
        /** @var array<string, mixed> */
        private array $instances = [];
        /** @var array<string, string> */
        private array $aliases = [];
        /** @var array<string, list<callable>> */
        private array $afterResolvingCallbacks = [];
        private StubConfig $config;

        /** @param array<string, mixed> $initialConfig */
        public function __construct(array $initialConfig = [])
        {
            $this->config = new StubConfig($initialConfig);
            $this->instances['config'] = $this->config;
        }

        /** @param array<string, mixed> $data */
        public function mergeConfig(string $key, array $data): void
        {
            $this->config->merge($key, $data);
        }

        public function singleton(string $abstract, callable $concrete): void
        {
            $this->singletons[$abstract] = $concrete;
        }

        public function instance(string $abstract, mixed $instance): void
        {
            $this->instances[$abstract] = $instance;
        }

        public function alias(string $abstract, string $alias): void
        {
            $this->aliases[$alias] = $abstract;
        }

        public function resolved(string $abstract): bool
        {
            $target = $this->aliases[$abstract] ?? $abstract;
            return array_key_exists($target, $this->instances);
        }

        public function afterResolving(string $abstract, callable $callback): void
        {
            $this->afterResolvingCallbacks[$abstract][] = $callback;
        }

        public function runningInConsole(): bool
        {
            return true;
        }

        public function configPath(string $path = ''): string
        {
            return '/tmp/' . ltrim($path, '/');
        }

        public function make(string $abstract): mixed
        {
            $target = $this->aliases[$abstract] ?? $abstract;
            if (array_key_exists($target, $this->instances)) {
                return $this->instances[$target];
            }
            if (isset($this->singletons[$target])) {
                $built = ($this->singletons[$target])($this);
                $this->instances[$target] = $built;
                foreach ($this->afterResolvingCallbacks[$target] ?? [] as $cb) {
                    $cb($built, $this);
                }
                return $built;
            }
            throw new \RuntimeException("Unbound service: {$abstract}");
        }
    }
}
