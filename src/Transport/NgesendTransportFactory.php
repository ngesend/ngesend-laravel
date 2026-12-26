<?php

declare(strict_types=1);

namespace Ngesend\Laravel\Transport;

use Ngesend\Ngesend;

final class NgesendTransportFactory
{
    public function __construct(
        private readonly Ngesend $ngesend,
        private readonly ?string $defaultApiKey = null,
    ) {
    }

    /**
     * Creates a `NgesendTransport`, allowing per-mailer API key, base_url, or timeout overrides
     * inside `config/mail.php` (`mailers.ngesend.*`).
     *
     * @param array<string, mixed> $config
     */
    public function make(array $config = []): NgesendTransport
    {
        $overrideKey = $config['api_key'] ?? $config['key'] ?? null;
        $overrideBaseUrl = $config['base_url'] ?? $config['url'] ?? null;
        $overrideTimeout = $config['timeout'] ?? null;

        $hasKeyOverride = is_string($overrideKey) && trim($overrideKey) !== '';
        $hasBaseUrlOverride = is_string($overrideBaseUrl) && trim($overrideBaseUrl) !== '';
        $hasTimeoutOverride = is_numeric($overrideTimeout) && (float) $overrideTimeout > 0;

        if ($hasKeyOverride || $hasBaseUrlOverride || $hasTimeoutOverride) {
            $options = [];
            if ($hasBaseUrlOverride) {
                $options['baseUrl'] = trim($overrideBaseUrl);
            }
            if ($hasTimeoutOverride) {
                $options['timeout'] = (float) $overrideTimeout;
            }

            $keyToUse = $hasKeyOverride
                ? trim($overrideKey)
                : ($this->defaultApiKey !== null && trim($this->defaultApiKey) !== '' ? trim($this->defaultApiKey) : null);

            if ($keyToUse !== null) {
                return new NgesendTransport(Ngesend::client($keyToUse, $options));
            }
        }

        return new NgesendTransport($this->ngesend);
    }
}
